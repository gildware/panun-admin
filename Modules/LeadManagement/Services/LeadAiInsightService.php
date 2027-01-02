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
            ->where(function ($q) {
                $q->whereNotExists(fn ($inner) => $inner->select(DB::raw(1))->from('lead_ai_reviews')->whereColumn('lead_ai_reviews.lead_id', 'lead_progress.lead_id'))
                    ->orWhereExists(function ($inner) {
                        $inner->select(DB::raw(1))->from('lead_ai_reviews')
                            ->whereColumn('lead_ai_reviews.lead_id', 'lead_progress.lead_id')
                            ->where('lead_ai_reviews.status', 'flagged')
                            ->where('lead_ai_reviews.updated_at', '<', now()->startOfDay())
                            ->where(function ($flags) {
                                $flags->where('lead_ai_reviews.flags', 'like', '%Customer phone does not appear%')
                                    ->orWhere('lead_ai_reviews.flags', 'like', '%delayed initial response%')
                                    ->orWhere('lead_ai_reviews.flags', 'like', '%vague preliminary pricing%');
                            });
                    });
            })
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
        app(LeadCreateJobFillService::class)->repairPlaceholderDetails($lead);
        $lead->refresh();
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

        $firstContact = $facts['first_contact_at'] ?? null;
        $received = $lead->date_time_of_lead_received ?? $lead->created_at;
        $firstContactNote = 'unknown';
        if ($firstContact && $received) {
            $firstContactNote = C::duration((int) $firstContact->diffInSeconds(Carbon::parse($received), true)).' after the lead arrived';
        }
        $out = $this->json(<<<PROMPT
You audit closed customer leads for Panun Kaergar, a home services marketplace in Kashmir.
Decide what really happened from the timeline. Return JSON with:
"cause": one of [$causeList]. Use "booked" for booked leads and "unclear" if evidence is insufficient.
"explanation": 2-4 plain English sentences describing what happened.
"could_have_saved": one sentence on what could have saved the lead, or empty string.
"evidence": up to 4 objects {"ref": timeline reference like F12, "quote": short supporting excerpt that actually appears in that timeline line}.
"confidence": high, medium or low.
"handling_issues": up to 3 objects {"issue": short staff mistake, "ref": timeline reference, "quote": excerpt that proves it}. Leave this empty if the timeline does not prove a mistake.
Rules:
- Judge from conversations, call logs, and saved lead fields. Do not invent prices, delays, or missing contact.
- A Superfone/call log or WhatsApp thread for this lead is conversation evidence even if nobody spoke the phone digits.
- If the customer said the problem fixed itself, was already done, or they no longer need the job, cause is unserviceable, not went_local.
- went_local only if they hired a local worker or another company.
- Do not say the first response was delayed unless first contact took more than 15 minutes.
- Do not say pricing was vague if a clear rupee amount was quoted.
- If job details or remarks are WhatsApp placeholders such as "[Image received]" or "WhatsApp API did not deliver content", treat those fields as garbage, not as the customer's request.
PROMPT, [['text' => "Lead: $ctx\nOutcome: {$p->outcome}\nStaff recorded: $recorded\nStaff remarks: $remarks\nCustomer phone: {$lead->phone_number}\nConnected calls: {$facts['connected_calls']}\nSuperfone calls: {$facts['superfone_calls']}\nFirst contact: $firstContactNote\nCustomer attempts: {$facts['customer_attempts']}\nProviders tried: {$facts['providers_tried']}\nQuoted price saved: ".($p->quoted_price ?: 'none')."\n\nTimeline:\n$text"]], 3000);

        $cause = is_string($out['cause'] ?? null) && in_array($out['cause'], $causes, true) ? $out['cause'] : 'unclear';
        $confidence = in_array($out['confidence'] ?? null, ['high', 'medium', 'low'], true) ? $out['confidence'] : 'low';
        $refs = array_column($timeline, null, 'ref');
        $evidence = [];
        foreach (array_slice((array) ($out['evidence'] ?? []), 0, 4) as $e) {
            $ref = is_array($e) && is_string($e['ref'] ?? null) ? trim($e['ref'], '[] ') : '';
            $quote = is_array($e) && is_string($e['quote'] ?? null) ? trim($e['quote']) : '';
            if (! isset($refs[$ref]) || ! $this->quoteSupported($quote, (string) ($refs[$ref]['body'] ?? ''), (string) ($refs[$ref]['title'] ?? ''))) {
                continue;
            }
            $evidence[] = ['ref' => $ref, 'title' => $refs[$ref]['title'], 'quote' => mb_substr($quote, 0, 300), 'url' => $refs[$ref]['url'] ? parse_url($refs[$ref]['url'], PHP_URL_PATH) : null];
        }

        $explanation = is_string($out['explanation'] ?? null) ? trim($out['explanation']) : '';
        $cause = $this->reconcileCause($cause, $reason?->code, $explanation, $text, $remarks);

        $expected = match ($p->outcome) {
            'booked' => ['booked'],
            'non_responsive' => ['never_connected', 'went_silent'],
            default => [$reason?->code],
        };
        $known = $p->outcome !== 'cancelled' || isset(C::REASONS[$reason?->code ?? '']) || isset(C::RETIRED_REASONS[$reason?->code ?? '']);
        $mismatch = $known && $cause !== 'unclear' && ! in_array($cause, $expected, true);

        $flags = $this->verifiedHandlingIssues($out['handling_issues'] ?? [], $refs, $facts, $lead, $p, $text);
        $hay = mb_strtolower($text);
        $phone = preg_replace('/\D+/', '', (string) $lead->phone_number) ?? '';
        if (strlen($phone) < 10) {
            $flags[] = 'Customer phone is missing or incomplete';
        } elseif (! $this->phoneProven($lead, $facts, $text, $p)) {
            $flags[] = 'Customer phone does not appear in the recorded conversation evidence';
        }
        $quoteInt = $p->quoted_price ? (string) (int) $p->quoted_price : '';
        if ($quoteInt !== '' && ! str_contains($hay, $quoteInt) && ! str_contains($text, number_format((float) $p->quoted_price)) && ! str_contains($text, number_format((float) $p->quoted_price, 0, '.', ','))) {
            $flags[] = 'Quoted price not found in the conversation evidence';
        }
        $spokenQuote = $this->spokenQuote($text);
        if ($quoteInt === '' && $spokenQuote !== null) {
            $flags[] = 'Quoted price ₹'.$spokenQuote.' was discussed but not saved on the lead';
        }
        $dataCheck = $this->progress->customerData($lead);
        foreach (['zone' => $dataCheck['zone_id'] ?? null, 'category' => $dataCheck['service_category'] ?? null] as $label => $id) {
            if (! $id) {
                $flags[] = ucfirst($label).' missing on the lead';
            }
        }
        $jobFill = app(LeadCreateJobFillService::class);
        if ($jobFill->isPlaceholderText($dataCheck['service_description'] ?? null) && trim((string) ($dataCheck['service_description'] ?? '')) !== '') {
            $flags[] = 'Service details contain WhatsApp placeholders instead of the job';
        }
        if ($jobFill->isPlaceholderText($lead->remarks) && trim((string) $lead->remarks) !== '') {
            $flags[] = 'Lead remarks contain WhatsApp placeholders instead of the request';
        }
        if ($p->outcome === 'cancelled' && $this->remarksLookUnfinished((string) $remarks)) {
            $flags[] = 'Cancellation remarks do not explain why the lead was cancelled';
        }
        $received = $lead->date_time_of_lead_received ?? $lead->created_at;
        $sla = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        $firstContactLate = $facts['first_contact_at'] && $received && $facts['first_contact_at']->gt($received) && $facts['first_contact_at']->diffInMinutes(Carbon::parse($received), true) > $sla;
        if ($firstContactLate) {
            $flags[] = 'First contact took '.C::duration((int) $facts['first_contact_at']->diffInSeconds(Carbon::parse($received), true));
        }
        if ($p->outcome === 'cancelled' && C::needsPrice($reason?->code, $option) && ! $p->quoted_by) {
            $flags[] = 'Who quoted was not recorded';
        }
        if ($mismatch) {
            array_unshift($flags, 'Reason does not match evidence');
        }
        if ($p->outcome !== 'booked' && ($cause === 'unclear' || ($confidence === 'low' && $evidence === []))) {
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

    /**
     * @param  array<string, array{ref: string, title: string, body: string}>  $refs
     * @param  array<string, mixed>  $facts
     * @return list<string>
     */
    public function verifiedHandlingIssues(mixed $issues, array $refs, array $facts, Lead $lead, LeadProgress $p, string $timeline): array
    {
        $kept = [];
        $received = $lead->date_time_of_lead_received ?? $lead->created_at;
        $sla = (int) config('leadmanagement.progress.first_contact_sla_minutes', 15);
        $firstLate = ! empty($facts['first_contact_at']) && $received
            && $facts['first_contact_at']->gt($received)
            && $facts['first_contact_at']->diffInMinutes(Carbon::parse($received), true) > $sla;
        $clearQuote = $this->spokenQuote($timeline) !== null || ! empty($p->quoted_price);

        foreach (array_slice((array) $issues, 0, 6) as $issue) {
            $label = '';
            $ref = '';
            $quote = '';
            if (is_string($issue)) {
                $label = trim($issue);
            } elseif (is_array($issue)) {
                $label = trim((string) ($issue['issue'] ?? $issue['text'] ?? ''));
                $ref = trim((string) ($issue['ref'] ?? ''), '[] ');
                $quote = trim((string) ($issue['quote'] ?? ''));
            }
            if ($label === '') {
                continue;
            }
            $lower = mb_strtolower($label);
            if (! $firstLate && preg_match('/delay|slow|late|initial response|first response|first contact/', $lower)) {
                continue;
            }
            if ($clearQuote && preg_match('/vague|preliminary pric|unclear pric|no (clear )?quote/', $lower)) {
                continue;
            }
            if ($ref !== '' && isset($refs[$ref]) && $this->quoteSupported($quote !== '' ? $quote : $label, (string) ($refs[$ref]['body'] ?? ''), (string) ($refs[$ref]['title'] ?? ''))) {
                $kept[] = mb_substr($label, 0, 160);
                continue;
            }
            if ($quote !== '' && $this->quoteSupported($quote, $timeline, '')) {
                $kept[] = mb_substr($label, 0, 160);
            }
        }

        return array_slice(array_values(array_unique($kept)), 0, 3);
    }

    public function phoneProven(Lead $lead, array $facts, string $timeline, ?LeadProgress $progress = null): bool
    {
        $phone = preg_replace('/\D+/', '', (string) $lead->phone_number) ?? '';
        if (strlen($phone) < 10) {
            return false;
        }
        $tail = substr($phone, -10);
        if (($facts['superfone_calls'] ?? 0) > 0 || ($facts['connected_calls'] ?? 0) > 0) {
            return true;
        }
        if ($this->evidence->messages($lead, $progress?->closed_at)->isNotEmpty()) {
            return true;
        }
        $digitsInText = preg_replace('/\D+/', '', $timeline) ?? '';

        return str_contains($digitsInText, $tail);
    }

    public function reconcileCause(string $cause, ?string $recorded, string $explanation, string $timeline, string $remarks = ''): string
    {
        $hay = mb_strtolower($explanation."\n".$timeline."\n".$remarks);
        $selfResolved = (bool) preg_match('/no longer need|already (done|fixed|solved)|solved after|fixed itself|opened (itself|automatically)|unblocked|khul gayi|problem was solved|got frozen|did not require|kuch nahi chahiye|don.?t want any|dont want any/', $hay);
        $hiredElse = (bool) preg_match('/someone else|local worker|another company|went local|cheaper local|already hired|found someone/', $hay);
        $priceDrop = (bool) preg_match('/too (expensive|high|costly)|price.{0,20}(high|expensive)|4000|₹\s*\d|not worth|aane ki zaroorat nahi/', $hay);

        if ($selfResolved && ! $hiredElse) {
            return 'unserviceable';
        }
        if ($recorded === 'price' && $priceDrop && in_array($cause, ['unclear', 'price', 'went_local'], true)) {
            return 'price';
        }
        if ($recorded && $this->explanationSupportsReason($recorded, $explanation) && $cause !== $recorded) {
            return $recorded;
        }

        return $cause;
    }

    public function spokenQuote(string $text): ?int
    {
        if (preg_match('/(?:₹|rs\.?|inr|rupees?)\s*([0-9][0-9,]{2,7})/iu', $text, $m)
            || preg_match('/\b([0-9]{3,6})\s*(?:lagenge|lagega|rupees?|rs)\b/iu', $text, $m)
            || preg_match('/(?:cost|quote|quoted|lagenge|lagega).{0,24}\b([0-9]{3,6})\b/iu', $text, $m)) {
            $amount = (int) str_replace(',', '', $m[1]);

            return $amount >= 100 ? $amount : null;
        }

        return null;
    }

    private function explanationSupportsReason(string $recorded, string $explanation): bool
    {
        $hay = mb_strtolower($explanation);
        if ($hay === '') {
            return false;
        }

        return match ($recorded) {
            'unserviceable' => (bool) preg_match('/no longer|already|solved|fixed|unblocked|opened|self/', $hay),
            'price' => (bool) preg_match('/price|expensive|cost|quote|₹|too high/', $hay),
            'not_offered' => (bool) preg_match('/do not provide|does not provide|not offer|don.?t provide/', $hay),
            'went_local' => (bool) preg_match('/someone else|local|another company|competitor/', $hay),
            'went_silent' => (bool) preg_match('/silent|stopped (answering|responding)|no response/', $hay),
            default => false,
        };
    }

    private function quoteSupported(string $quote, string $body, string $title): bool
    {
        $quote = trim($quote);
        if ($quote === '') {
            return false;
        }
        $hay = mb_strtolower($body."\n".$title);
        $needle = mb_strtolower($quote);
        if (str_contains($hay, $needle)) {
            return true;
        }
        $compactHay = preg_replace('/\s+/', ' ', $hay) ?? $hay;
        $compactNeedle = preg_replace('/\s+/', ' ', $needle) ?? $needle;
        if (str_contains($compactHay, $compactNeedle)) {
            return true;
        }
        $words = array_values(array_filter(preg_split('/\W+/u', $compactNeedle) ?: [], fn ($w) => mb_strlen($w) >= 4));
        if ($words === []) {
            return false;
        }
        $hits = 0;
        foreach (array_slice($words, 0, 8) as $word) {
            if (str_contains($compactHay, $word)) {
                $hits++;
            }
        }

        return $hits >= min(3, count($words));
    }

    private function remarksLookUnfinished(string $remarks): bool
    {
        $remarks = trim($remarks);
        if ($remarks === '') {
            return false;
        }

        return (bool) preg_match('/calling the customer now|will (call|check|confirm)|get back to|waiting for (the )?quote/i', $remarks);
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
