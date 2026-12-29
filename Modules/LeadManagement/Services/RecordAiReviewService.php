<?php

namespace Modules\LeadManagement\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingComment;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\BookingModule\Services\BookingFollowupRecordingTranscriptionService;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Entities\RecordAiReview;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;

class RecordAiReviewService
{
    public function __construct(
        private readonly LeadAiInsightService $ai,
        private readonly LeadEvidenceService $evidence,
        private readonly LeadProgressService $progress,
    ) {}

    public function enabled(): bool
    {
        return $this->ai->enabled();
    }

    public function ready(): bool
    {
        return Schema::hasTable('record_ai_reviews');
    }

    public function find(string $type, string|int $id): ?RecordAiReview
    {
        if (! $this->ready()) {
            return null;
        }

        return RecordAiReview::query()
            ->where('entity_type', $type)
            ->where('entity_id', (string) $id)
            ->first();
    }

    public function reviewLead(Lead $lead): RecordAiReview
    {
        $this->assertReady();
        $this->transcribeLead($lead);

        $progress = $this->progress->ensure($lead);
        $timeline = $this->leadTimeline($lead, $progress);
        $context = json_encode(array_filter([
            'lead_id' => $lead->id,
            'type' => $lead->lead_type,
            'name' => $lead->name,
            'phone' => $lead->phone_number,
            'remarks' => $lead->remarks,
            'next_followup' => $lead->next_followup_reason,
            'step' => $progress ? C::stepLabel($progress->step === C::CLOSED ? $progress->closed_from_step : $progress->step) : null,
            'outcome' => $progress?->outcome,
        ], fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE);

        $review = $this->save('lead', (string) $lead->id, 'lead', (string) $context, $timeline);

        if ($progress) {
            $progress->ai_summary = mb_substr((string) $review->summary, 0, 1500);
            $progress->ai_updated_at = now();
            $progress->ai_checked_at = now();
            $progress->save();

            if ($progress->step === C::CLOSED && $lead->lead_type === Lead::TYPE_CUSTOMER) {
                try {
                    $this->ai->review($lead, $progress);
                } catch (\Throwable $e) {
                    Log::warning('Closed lead audit failed after AI review', ['lead_id' => $lead->id, 'error' => $e->getMessage()]);
                }
            }
        }

        return $review;
    }

    public function reviewBooking(Booking $booking): RecordAiReview
    {
        $this->assertReady();
        $this->transcribeBooking($booking);

        $booking->loadMissing(['customer', 'provider', 'service_address']);
        $customer = $booking->customer
            ? trim(($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? ''))
            : ($booking->service_address->contact_person_name ?? '');
        $timeline = $this->bookingTimeline($booking);
        $context = json_encode(array_filter([
            'booking_id' => $booking->readable_id ?: $booking->id,
            'status' => $booking->booking_status,
            'customer' => $customer,
            'provider' => $booking->provider?->company_name,
            'schedule' => $booking->service_schedule,
            'amount' => $booking->total_booking_amount,
            'details' => $booking->service_description,
            'lead_id' => $booking->lead_id,
        ], fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE);

        return $this->save('booking', (string) $booking->id, 'booking', (string) $context, $timeline);
    }

    public function leadTimeline(Lead $lead, ?LeadProgress $progress = null): string
    {
        $lines = [];
        foreach ($this->evidence->timeline($lead, $progress, true) as $item) {
            $body = trim((string) ($item['body'] ?? ''));
            $lines[] = '['.$item['ref'].'] '.$item['at']->format('d M H:i').' '.$item['title'].($body !== '' ? ': '.mb_substr($body, 0, 12000) : '');
        }

        $linked = LeadFollowup::query()->where('lead_id', $lead->id)->whereNotNull('id')->pluck('id');
        foreach (SuperfoneCall::query()->where('lead_id', $lead->id)->orderBy('started_at')->get() as $call) {
            if ($call->lead_followup_id && $linked->contains($call->lead_followup_id)) {
                continue;
            }
            $body = trim((string) ($call->summary_text ?: ''));
            $when = $call->started_at ?? $call->created_at;
            $lines[] = '[S'.$call->id.'] '.($when ? $when->format('d M H:i') : '').' Superfone call'.($body !== '' ? ': '.mb_substr($body, 0, 4000) : '');
        }

        $text = implode("\n", $lines);

        return mb_strlen($text) > 60000 ? mb_substr($text, -60000) : $text;
    }

    public function bookingTimeline(Booking $booking): string
    {
        $lines = [];
        $created = $booking->created_at;
        $lines[] = '[B'.$booking->id.'] '.($created ? $created->format('d M H:i') : '').' Booking created'
            .($booking->service_description ? ': '.trim((string) $booking->service_description) : '');

        if ($booking->lead_id) {
            $lead = Lead::query()->find($booking->lead_id);
            if ($lead) {
                $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
                $leadText = $this->leadTimeline($lead, $progress);
                if ($leadText !== '') {
                    $lines[] = "Linked lead #{$lead->id}:\n".$leadText;
                }
            }
        }

        foreach (BookingFollowup::query()->where('booking_id', $booking->id)->orderBy('followup_at')->orderBy('id')->get() as $followup) {
            $party = $followup->calledPartyDisplay();
            $body = trim(implode("\n", array_filter([
                $followup->recording_transcript,
                $followup->recording_summary,
                $followup->remarks,
            ])));
            $when = $followup->followup_at ?? $followup->date ?? $followup->created_at;
            $lines[] = '[F'.$followup->id.'] '.($when ? $when->format('d M H:i') : '').' Follow-up'.($party && $party !== '—' ? ' · '.$party : '').($body !== '' ? ': '.mb_substr($body, 0, 12000) : '');
        }

        foreach (SuperfoneCall::query()->where('booking_id', $booking->id)->orderBy('started_at')->get() as $call) {
            $body = trim((string) ($call->summary_text ?: ''));
            $when = $call->started_at ?? $call->created_at;
            $lines[] = '[S'.$call->id.'] '.($when ? $when->format('d M H:i') : '').' Superfone call'.($body !== '' ? ': '.mb_substr($body, 0, 4000) : '');
        }

        foreach (BookingComment::query()->where('booking_id', $booking->id)->orderBy('id')->get() as $comment) {
            $lines[] = '[C'.$comment->id.'] '.($comment->created_at?->format('d M H:i') ?? '').' Comment: '.trim((string) $comment->body);
        }

        $text = implode("\n", $lines);

        return mb_strlen($text) > 60000 ? mb_substr($text, -60000) : $text;
    }

    private function save(string $type, string $id, string $kind, string $context, string $timeline): RecordAiReview
    {
        $out = $this->ai->json(<<<PROMPT
You review {$kind} records for Panun Kaergar, a home services marketplace in Kashmir.
Read every recording transcript, call note, chat, follow-up and comment.
Return JSON with:
"summary": 3-5 plain English sentences on what the person needed, what happened on the calls, the current status, and what is still pending.
"pending": up to 3 short pending items.
"risks": up to 3 short phrases about things that could go wrong.
Use only facts in the record. Do not invent prices or outcomes.
PROMPT, [['text' => ucfirst($kind).": $context\n\nTimeline:\n".($timeline !== '' ? $timeline : 'No conversation notes yet.')]], 2000);

        $summary = is_string($out['summary'] ?? null) ? trim($out['summary']) : '';
        if ($summary === '') {
            throw new \RuntimeException('AI could not write a summary for this record.');
        }

        return RecordAiReview::query()->updateOrCreate(
            ['entity_type' => $type, 'entity_id' => $id],
            [
                'summary' => mb_substr($summary, 0, 2500),
                'details' => [
                    'pending' => $this->strings($out['pending'] ?? []),
                    'risks' => $this->strings($out['risks'] ?? []),
                ],
                'fingerprint' => hash('sha256', $context.$timeline),
                'reviewed_at' => now(),
            ]
        );
    }

    private function transcribeLead(Lead $lead): void
    {
        if ($lead->hasInitialCallRecording() && ! $lead->hasInitialCallTranscript()) {
            $this->safeTranscribe(fn () => app(LeadInitialCallRecordingTranscriptionService::class)->transcribeAndSummarize($lead), ['lead_id' => $lead->id]);
        }

        foreach (LeadFollowup::query()->where('lead_id', $lead->id)->whereNotNull('recording_path')->where('recording_path', '!=', '')->orderBy('id')->get() as $followup) {
            if ($followup->hasTranscript()) {
                continue;
            }
            $this->safeTranscribe(fn () => app(LeadFollowupRecordingTranscriptionService::class)->transcribeAndSummarize($followup), ['followup_id' => $followup->id]);
        }
    }

    private function transcribeBooking(Booking $booking): void
    {
        foreach (BookingFollowup::query()->where('booking_id', $booking->id)->whereNotNull('recording_path')->where('recording_path', '!=', '')->orderBy('id')->get() as $followup) {
            if ($followup->hasTranscript()) {
                continue;
            }
            $this->safeTranscribe(fn () => app(BookingFollowupRecordingTranscriptionService::class)->transcribeAndSummarize($followup), ['followup_id' => $followup->id]);
        }

        if ($booking->lead_id && ($lead = Lead::query()->find($booking->lead_id))) {
            $this->transcribeLead($lead);
        }
    }

    private function safeTranscribe(callable $fn, array $context): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning('AI review transcription skipped', $context + ['error' => $e->getMessage()]);
        }
    }

    private function assertReady(): void
    {
        if (! $this->enabled()) {
            throw new \RuntimeException('AI is not configured.');
        }
        if (! $this->ready()) {
            throw new \RuntimeException('AI review storage is not ready. Run migrations first.');
        }
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return array_slice(array_values(array_map(
            fn ($v) => mb_substr(trim($v), 0, 160),
            array_filter((array) $value, fn ($v) => is_string($v) && trim($v) !== '')
        )), 0, 3);
    }
}
