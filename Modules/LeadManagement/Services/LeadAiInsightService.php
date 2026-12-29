<?php

namespace Modules\LeadManagement\Services;

use App\Support\StoragePathPrefix;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadAiReview;
use Modules\LeadManagement\Entities\LeadCancellationReason;
use Modules\LeadManagement\Entities\LeadContactProof;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;

class LeadAiInsightService
{
    public function __construct(
        private readonly LeadEvidenceService $evidence,
        private readonly LeadProgressService $progress,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('leadmanagement.progress.ai_enabled', true)
            && trim((string) config('services.gemini.api_key')) !== '';
    }

    public function transcribePending(int $limit = 5): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $since = now()->subDays((int) config('leadmanagement.progress.ai_lookback_days', 3));
        $minSeconds = (int) config('leadmanagement.progress.min_call_seconds', 10);
        $done = 0;

        $rows = LeadFollowup::query()
            ->whereNotNull('recording_path')->where('recording_path', '!=', '')
            ->where(fn ($q) => $q->whereNull('recording_transcript')->orWhere('recording_transcript', ''))
            ->where('transcribe_attempts', '<', 3)
            ->where('created_at', '>=', $since)
            ->where(fn ($q) => $q->whereNull('call_duration_seconds')->orWhere('call_duration_seconds', '>=', $minSeconds))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('leads')->whereColumn('leads.id', 'lead_followups.lead_id')->where('leads.lead_type', Lead::TYPE_CUSTOMER)->whereNull('leads.deleted_at'))
            ->orderByDesc('id')->limit($limit)->get();

        foreach ($rows as $f) {
            DB::table('lead_followups')->where('id', $f->id)->increment('transcribe_attempts');
            try {
                app(LeadFollowupRecordingTranscriptionService::class)->transcribeAndSummarize($f);
                $done++;
            } catch (\Throwable $e) {
                Log::warning('Auto transcription failed', ['followup_id' => $f->id, 'error' => $e->getMessage()]);
            }
        }

        $initial = Lead::query()->where('lead_type', Lead::TYPE_CUSTOMER)
            ->whereNotNull('initial_call_recording_path')->where('initial_call_recording_path', '!=', '')
            ->whereNull('initial_call_recording_transcribed_at')
            ->where('created_at', '>=', $since)->limit(2)->get();
        foreach ($initial as $lead) {
            try {
                app(LeadInitialCallRecordingTranscriptionService::class)->transcribeAndSummarize($lead);
                $done++;
            } catch (\Throwable $e) {
                DB::table('leads')->where('id', $lead->id)->update(['initial_call_recording_transcribed_at' => now()]);
                Log::warning('Auto transcription of initial call failed', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
            }
        }

        foreach (LeadContactProof::query()->whereNull('extracted_text')->where('extract_attempts', '<', 3)->limit(3)->get() as $proof) {
            $proof->increment('extract_attempts');
            try {
                $bytes = Storage::disk($proof->disk)->get(StoragePathPrefix::apply('lead-proofs/'.$proof->path));
                if ($proof->mime === 'text/plain') {
                    $text = (string) $bytes;
                } else {
                    $out = $this->json('Extract the full conversation or text from this file. Label speakers where possible. Return JSON {"text": "..."}.',
                        [['inline_data' => ['mime_type' => $proof->mime, 'data' => base64_encode((string) $bytes)]]], 8000);
                    $text = is_string($out['text'] ?? null) ? $out['text'] : '';
                }
                $proof->update(['extracted_text' => mb_substr(trim($text), 0, 20000)]);
                $done++;
            } catch (\Throwable $e) {
                Log::warning('Proof extraction failed', ['proof_id' => $proof->id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    private function transcript(array $timeline): string
    {
        $lines = [];
        foreach ($timeline as $t) {
            $lines[] = '['.$t['ref'].'] '.$t['at']->format('d M H:i').' '.$t['title'].($t['body'] !== '' ? ': '.mb_substr($t['body'], 0, 12000) : '');
        }
        $text = implode("\n", $lines);

        return mb_strlen($text) > 60000 ? mb_substr($text, -60000) : $text;
    }

    private function context(Lead $lead, LeadProgress $p): string
    {
        $d = $this->progress->customerData($lead);
        $category = ! empty($d['service_category']) ? \Modules\CategoryManagement\Entities\Category::withoutGlobalScopes()->whereKey($d['service_category'])->value('name') : null;
        $zone = ! empty($d['zone_id']) ? \Modules\ZoneManagement\Entities\Zone::withoutGlobalScopes()->whereKey($d['zone_id'])->value('name') : null;

        return json_encode(array_filter([
            'lead_id' => $lead->id,
            'customer' => $lead->name,
            'category' => $category,
            'zone' => $zone,
            'details' => $d['service_description'] ?? null,
            'initial_remarks' => $lead->remarks,
            'current_step' => C::stepLabel($p->step === C::CLOSED ? $p->closed_from_step : $p->step),
            'next_step' => $lead->next_followup_reason,
            'urgency' => $p->urgency,
            'discussion' => $p->discussion_mode,
            'quoted_price' => $p->quoted_price,
            'customer_budget' => $p->customer_budget,
            'advance' => $p->advance_status,
        ], fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE);
    }

    public function refreshSummary(Lead $lead, LeadProgress $p, bool $force = false): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $timeline = $this->evidence->timeline($lead, $p, true);
        $text = $this->transcript($timeline);
        $ctx = $this->context($lead, $p);
        $hash = hash('sha256', $ctx.$text);
        $p->ai_checked_at = now();
        if (! $force && $hash === $p->ai_fingerprint) {
            $p->saveQuietly();

            return false;
        }
        if (count($timeline) <= 2 && trim((string) $lead->remarks) === '' && ! $lead->initial_call_recording_transcript) {
            $p->ai_fingerprint = $hash;
            $p->saveQuietly();

            return false;
        }

        $steps = implode(', ', array_keys(C::openSteps()));
        $actions = implode(', ', array_keys(C::NEXT_ACTIONS));
        $out = $this->json(<<<PROMPT
You track customer leads for Panun Kaergar, a home services marketplace in Kashmir.
Read the lead timeline and return JSON with:
"summary": 2-3 plain English sentences on what the customer needs, what has happened and what is pending.
"step": one of [$steps] that best matches the evidence.
"next_action": one of [$actions].
"waiting_on": one of [staff, customer, provider].
"quoted_price": number in INR or null.
"customer_budget": number in INR or null.
"urgency": one of [same_day, next_day, this_week, flexible] or null.
"objections": up to 3 short customer objections.
"promises": up to 3 short promises made by staff, the customer or a provider.
"risks": up to 3 short phrases (max 5 words each) about things that could lose this lead.
Use only facts in the timeline. Do not invent prices.
PROMPT, [['text' => "Lead: $ctx\n\nTimeline:\n$text"]], 2000);

        $summary = is_string($out['summary'] ?? null) ? trim($out['summary']) : '';
        if ($summary === '') {
            $p->saveQuietly();

            return false;
        }
        $p->ai_summary = mb_substr($summary, 0, 1500);
        $p->ai_facts = [
            'step' => $this->pick(C::openSteps(), $out['step'] ?? null),
            'next_action' => $this->pick(C::NEXT_ACTIONS, $out['next_action'] ?? null),
            'waiting_on' => $this->pick(C::WAITING_ON, $out['waiting_on'] ?? null),
            'quoted_price' => is_numeric($out['quoted_price'] ?? null) && $out['quoted_price'] > 0 ? (float) $out['quoted_price'] : null,
            'customer_budget' => is_numeric($out['customer_budget'] ?? null) && $out['customer_budget'] > 0 ? (float) $out['customer_budget'] : null,
            'urgency' => $this->pick(C::URGENCY, $out['urgency'] ?? null),
            'risks' => $this->strings($out['risks'] ?? []),
            'objections' => $this->strings($out['objections'] ?? []),
            'promises' => $this->strings($out['promises'] ?? []),
        ];
        $p->ai_fingerprint = $hash;
        $p->ai_updated_at = now();
        $p->save();

        return true;
    }

    public function refreshDue(int $limit = 8): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $n = 0;
        $rows = LeadProgress::query()->where('step', '!=', C::CLOSED)
            ->where(fn ($q) => $q->whereNull('ai_checked_at')->orWhere('ai_checked_at', '<', now()->subMinutes(10)))
            ->orderBy('ai_checked_at')->limit($limit * 4)->get();
        $failures = 0;
        foreach ($rows as $p) {
            $lead = Lead::query()->find($p->lead_id);
            if (! $lead || $lead->lead_type !== Lead::TYPE_CUSTOMER) {
                $p->forceFill(['ai_checked_at' => now()])->saveQuietly();

                continue;
            }
            try {
                if ($this->refreshSummary($lead, $p)) {
                    $n++;
                }
            } catch (\Throwable $e) {
                $p->forceFill(['ai_checked_at' => now()])->saveQuietly();
                Log::warning('Lead summary failed', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
                $failures++;
            }
            if ($n >= $limit || $failures >= 2) {
                break;
            }
        }

        return $n;
    }

    public function reviewDue(int $limit = 5): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $rows = LeadProgress::query()->where('step', C::CLOSED)
            ->whereIn('outcome', ['cancelled', 'non_responsive', 'booked'])
            ->where('closed_at', '<=', now()->subMinutes(15))
            ->where('closed_at', '>=', now()->subDays((int) config('leadmanagement.progress.ai_review_days', 90)))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('lead_ai_reviews')->whereColumn('lead_ai_reviews.lead_id', 'lead_progress.lead_id'))
            ->orderBy('closed_at')->limit($limit)->get();
        $n = 0;
        foreach ($rows as $p) {
            $lead = Lead::query()->find($p->lead_id);
            if (! $lead) {
                continue;
            }
            $pending = LeadFollowup::query()->where('lead_id', $lead->id)->whereNotNull('recording_path')->where('recording_path', '!=', '')
                ->where(fn ($q) => $q->whereNull('call_duration_seconds')->orWhere('call_duration_seconds', '>=', (int) config('leadmanagement.progress.min_call_seconds', 10)))
                ->where(fn ($q) => $q->whereNull('recording_transcript')->orWhere('recording_transcript', ''))
                ->where('transcribe_attempts', '<', 3)
                ->where('created_at', '>=', now()->subDays((int) config('leadmanagement.progress.ai_lookback_days', 3)))->exists();
            if ($pending && $p->closed_at->gt(now()->subHours(2))) {
                continue;
            }
            try {
                $this->review($lead, $p);
                $n++;
            } catch (\Throwable $e) {
                Log::warning('Lead review failed', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
                break;
            }
        }

        return $n;
    }

    public function review(Lead $lead, LeadProgress $p): LeadAiReview
    {
        $timeline = $this->evidence->timeline($lead, $p, true);
        $facts = $this->evidence->facts($lead, $p);
        $data = $this->progress->customerData($lead);
        $reason = $p->cancel_reason_id ? LeadCancellationReason::query()->find($p->cancel_reason_id) : null;
        $option = $p->cancel_option_id ? LeadReasonFollowupOption::query()->whereKey($p->cancel_option_id)->value('name') : null;
        $recorded = $reason ? $reason->name.($option ? ' · '.$option : '') : C::label(C::OUTCOMES, $p->outcome);
        $remarks = $p->outcome === 'non_responsive' ? $lead->non_responsive_remarks : ($data['cancellation_remarks'] ?? '');

        $causes = array_merge(array_keys(C::REASONS), array_keys(C::RETIRED_REASONS), ['never_connected', 'postponed', 'booked', 'unclear']);
        $causeList = implode(', ', $causes);
        $ctx = $this->context($lead, $p);
        $text = $this->transcript($timeline);

        $out = $this->json(<<<PROMPT
You audit closed customer leads for Panun Kaergar, a home services marketplace in Kashmir.
Decide what really happened from the timeline. Return JSON with:
"cause": one of [$causeList]. Use "booked" for booked leads and "unclear" if evidence is insufficient.
"explanation": 2-4 plain English sentences describing what happened.
"could_have_saved": one sentence on what could have saved the lead, or empty string.
"evidence": up to 4 objects {"ref": timeline reference like F12, "quote": short supporting excerpt}.
"confidence": high, medium or low.
"handling_issues": up to 3 short phrases about staff mistakes such as slow replies or missed follow-ups.
Judge from the conversations, not from the reason staff recorded.
PROMPT, [['text' => "Lead: $ctx\nOutcome: {$p->outcome}\nStaff recorded: $recorded\nStaff remarks: $remarks\nCustomer attempts: {$facts['customer_attempts']}\nProviders tried: {$facts['providers_tried']}\n\nTimeline:\n$text"]], 3000);

        $cause = is_string($out['cause'] ?? null) && in_array($out['cause'], $causes, true) ? $out['cause'] : 'unclear';
        $confidence = in_array($out['confidence'] ?? null, ['high', 'medium', 'low'], true) ? $out['confidence'] : 'low';
        $refs = array_column($timeline, null, 'ref');
        $evidence = [];
        foreach (array_slice((array) ($out['evidence'] ?? []), 0, 4) as $e) {
            $ref = is_array($e) && is_string($e['ref'] ?? null) ? trim($e['ref'], '[] ') : '';
            if (isset($refs[$ref])) {
                $evidence[] = ['ref' => $ref, 'title' => $refs[$ref]['title'], 'quote' => mb_substr(is_string($e['quote'] ?? null) ? $e['quote'] : '', 0, 300), 'url' => $refs[$ref]['url'] ? parse_url($refs[$ref]['url'], PHP_URL_PATH) : null];
            }
        }

        $expected = match ($p->outcome) {
            'booked' => ['booked'],
            'non_responsive' => ['never_connected', 'went_silent'],
            default => [$reason?->code],
        };
        $known = $p->outcome !== 'cancelled' || isset(C::REASONS[$reason?->code ?? '']) || isset(C::RETIRED_REASONS[$reason?->code ?? '']);
        $mismatch = $known && $cause !== 'unclear' && ! in_array($cause, $expected, true);

        $flags = $this->strings($out['handling_issues'] ?? []);
        $hay = mb_strtolower($text);
        $phone = preg_replace('/\D+/', '', (string) $lead->phone_number) ?? '';
        if (strlen($phone) < 10) {
            $flags[] = 'Customer phone is missing or incomplete';
        } elseif (($facts['superfone_calls'] ?? 0) > 0 || $this->evidence->messages($lead, $p->closed_at)->isNotEmpty()) {
            $digitsInText = preg_replace('/\D+/', '', $text) ?? '';
            if (! str_contains($digitsInText, substr($phone, -10))) {
                $flags[] = 'Customer phone does not appear in the recorded conversation evidence';
            }
        }
        $quoteInt = $p->quoted_price ? (string) (int) $p->quoted_price : '';
        if ($quoteInt !== '' && ! str_contains($hay, $quoteInt) && ! str_contains($text, number_format((float) $p->quoted_price)) && ! str_contains($text, number_format((float) $p->quoted_price, 0, '.', ','))) {
            $flags[] = 'Quoted price not found in the conversation evidence';
        }
        $dataCheck = $this->progress->customerData($lead);
        foreach (['zone' => $dataCheck['zone_id'] ?? null, 'category' => $dataCheck['service_category'] ?? null] as $label => $id) {
            if (! $id) {
                $flags[] = ucfirst($label).' missing on the lead';
            }
        }
        $received = $lead->date_time_of_lead_received ?? $lead->created_at;
        $sla = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        if ($facts['first_contact_at'] && $received && $facts['first_contact_at']->gt($received) && $facts['first_contact_at']->diffInMinutes(Carbon::parse($received), true) > $sla) {
            $flags[] = 'First contact took '.C::duration((int) $facts['first_contact_at']->diffInSeconds(Carbon::parse($received), true));
        }
        if ($p->outcome === 'cancelled' && C::needsPrice($reason?->code, $option) && ! $p->quoted_by) {
            $flags[] = 'Who quoted was not recorded';
        }
        if ($mismatch) {
            array_unshift($flags, 'Reason does not match evidence');
        }
        if ($p->outcome !== 'booked' && ($cause === 'unclear' || $confidence === 'low')) {
            $flags[] = 'Not enough evidence';
        }
        $flags = array_values(array_unique($flags));

        $review = LeadAiReview::query()->updateOrCreate(['lead_id' => $lead->id], [
            'outcome' => $p->outcome,
            'recorded_reason' => mb_substr($recorded, 0, 250),
            'cause' => $cause,
            'explanation' => mb_substr(is_string($out['explanation'] ?? null) ? $out['explanation'] : '', 0, 2000),
            'could_have_saved' => mb_substr(is_string($out['could_have_saved'] ?? null) ? $out['could_have_saved'] : '', 0, 1000),
            'evidence' => $evidence,
            'flags' => $flags,
            'confidence' => $confidence,
            'mismatch' => $mismatch,
            'status' => $flags !== [] ? 'flagged' : 'clear',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ]);
        if ($mismatch) {
            $this->progress->notifyManagers('Lead review needs attention', 'Lead #'.$lead->id.': recorded as '.$recorded.', evidence points to '.self::causeLabel($cause).'.', route('admin.lead.progress.reviews'), 'review-'.$review->id);
        }

        return $review;
    }

    private function strings(mixed $value): array
    {
        return array_slice(array_values(array_map(fn ($v) => mb_substr(trim($v), 0, 160), array_filter((array) $value, fn ($v) => is_string($v) && trim($v) !== ''))), 0, 3);
    }

    private function pick(array $map, mixed $value): ?string
    {
        return is_string($value) && isset($map[$value]) ? $value : null;
    }

    public static function causeLabel(?string $cause): string
    {
        return C::REASONS[$cause]['name'] ?? C::RETIRED_REASONS[$cause]['name'] ?? match ($cause) {
            'never_connected' => 'Never connected',
            'postponed' => 'Postponed',
            'booked' => 'Booked',
            default => 'Unclear',
        };
    }

    public function json(string $system, array $parts, int $maxTokens = 2000): array
    {
        $key = trim((string) config('services.gemini.api_key'));
        $models = array_unique(array_filter([
            preg_replace('#^models/#', '', (string) config('services.gemini.model', 'gemini-2.5-flash')),
            'gemini-2.5-flash',
            'gemini-2.5-flash-lite',
        ]));
        $last = 'No response from Gemini';
        foreach ($models as $model) {
            $config = ['temperature' => 0.1, 'maxOutputTokens' => $maxTokens, 'responseMimeType' => 'application/json'];
            if (str_starts_with($model, 'gemini-2.5-flash')) {
                $config['thinkingConfig'] = ['thinkingBudget' => 0];
            }
            $res = Http::timeout(120)->withHeaders(['x-goog-api-key' => $key])->acceptJson()
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => $config,
                ]);
            if ($res->failed()) {
                $last = 'Gemini HTTP '.$res->status();

                continue;
            }
            $text = '';
            foreach ((array) $res->json('candidates.0.content.parts', []) as $part) {
                $text .= (string) ($part['text'] ?? '');
            }
            $decoded = json_decode(trim($text), true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $last = 'Gemini returned invalid JSON';
        }

        throw new \RuntimeException($last);
    }
}
