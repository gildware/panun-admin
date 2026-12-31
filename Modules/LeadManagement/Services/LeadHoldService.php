<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadHoldReason;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Entities\ProviderHoldReason;
use Modules\LeadManagement\Entities\LeadProgress;
use Modules\LeadManagement\Support\LeadProgressCatalog as C;

class LeadHoldService
{
    public function __construct(private readonly LeadEvidenceService $evidence) {}

    /**
     * @return list<string>
     */
    public function customerErrors(Lead $lead, array $input): array
    {
        $errors = [];
        $minRemark = (int) config('leadmanagement.progress.min_remark_chars', 20);
        $reasonId = (int) ($input['hold_reason_id'] ?? 0);
        $optionId = (int) ($input['hold_reason_option_id'] ?? 0);
        $remarks = $input['hold_remarks'] ?? null;
        $reason = $reasonId ? LeadHoldReason::query()->find($reasonId) : null;
        $option = $optionId ? LeadReasonFollowupOption::query()->where('reason_type', 'hold_reason')->whereKey($optionId)->value('name') : null;

        if (! $reason) {
            $errors[] = 'Choose why this lead is being put on hold.';
        }
        if ($reason && $this->reasonNeedsOption('hold_reason', (int) $reason->id) && ! $option) {
            $errors[] = 'Choose which of these happened.';
        }
        if ($remarkError = C::remarkError(is_string($remarks) ? $remarks : null, $minRemark)) {
            $errors[] = $remarkError;
        }

        $followupAt = $this->parseTime($input['hold_followup_at'] ?? null);
        if (! $followupAt) {
            $errors[] = 'Set when we should follow up.';
        } elseif ($followupAt->lte(now())) {
            $errors[] = 'The follow-up time must be in the future.';
        }

        $needs = C::holdNeeds($reason?->code, $option);
        $answers = $this->answers($input['hold_answers'] ?? []);
        $facts = $this->evidence->facts($lead);

        if (empty($facts['proof'])) {
            $errors[] = 'No proof of customer contact. Add a recorded call, official inbox chat, AI voice call, or add an other contact.';
        }
        if (! empty($needs['connected_required']) && empty($facts['connected_customer'])) {
            $errors[] = 'The customer was never connected. Put on hold is only for customers we spoke with. Mark this lead Non-Responsive instead.';
        }
        if (! empty($needs['attempts']) && empty($facts['connected_customer'])) {
            $errors[] = 'The customer was never connected. Mark this lead Non-Responsive instead of putting it on hold.';
        }

        if (! empty($needs['said']) && C::holdAnswer($answers, 'said') === '') {
            $errors[] = $this->saidError($reason?->code, false);
        }
        if (! empty($needs['who_deciding']) && C::holdAnswer($answers, 'who_deciding') === '') {
            $errors[] = C::optionIs($option, C::HOLD_OPTION_QUOTES)
                ? 'Enter who else the customer is comparing.'
                : 'Enter who is deciding with the customer.';
        }
        if (! empty($needs['waiting_on']) && C::holdAnswer($answers, 'waiting_on') === '') {
            $errors[] = 'Write what the customer is waiting on.';
        }
        $progress = LeadProgress::query()->where('lead_id', $lead->id)->first();
        if (! empty($needs['price']) && ! app(LeadProgressService::class)->progressQuoteNotNeeded($progress)) {
            if (C::holdAnswer($answers, 'quoted_price') === '') {
                $errors[] = 'Enter how much we offered.';
            }
            if (C::holdAnswer($answers, 'customer_budget') === '' && C::holdAnswer($answers, 'budget_unknown') !== '1') {
                $errors[] = 'Enter how much the customer said they can pay, or mark that they only said it was out of budget.';
            }
        }
        if (! empty($needs['provider']) && C::holdAnswer($answers, 'provider_name') === '') {
            $errors[] = 'Enter which provider we are waiting on.';
        }
        if (! empty($needs['provider_said']) && C::holdAnswer($answers, 'provider_said') === '') {
            $errors[] = 'Write what the provider said.';
        }
        if (! empty($needs['provider_reply_at']) && C::holdAnswer($answers, 'provider_reply_at') === '') {
            $errors[] = 'Enter when the provider said they would respond.';
        }
        if (! empty($needs['blocker']) && C::holdAnswer($answers, 'blocker') === '') {
            $errors[] = 'Write what is blocking the job.';
        }
        if (! empty($needs['ready_at']) && C::holdAnswer($answers, 'ready_at') === '') {
            $errors[] = 'Enter when the job will be ready.';
        }
        if (! empty($needs['payment'])) {
            if (C::holdAnswer($answers, 'payment_type') === '') {
                $errors[] = 'Record which payment we are waiting for.';
            }
            if (C::holdAnswer($answers, 'payment_amount') === '') {
                $errors[] = 'Enter how much we asked the customer to pay.';
            }
        }
        if (! empty($needs['pay_at']) && C::holdAnswer($answers, 'pay_at') === '') {
            $errors[] = 'Enter when the customer said they would pay.';
        }
        if (! empty($needs['away_until']) && C::holdAnswer($answers, 'away_until') === '') {
            $errors[] = 'Enter when the customer will be back.';
        }
        if (! empty($needs['last_spoke']) && C::holdAnswer($answers, 'last_spoke_at') === '') {
            $errors[] = 'Enter when we last spoke with the customer.';
        }

        return array_values(array_unique($errors));
    }

    /**
     * @return list<string>
     */
    public function providerErrors(array $input): array
    {
        $errors = [];
        $minRemark = (int) config('leadmanagement.progress.min_remark_chars', 20);
        $reasonId = (int) ($input['provider_hold_reason_id'] ?? 0);
        $optionId = (int) ($input['provider_hold_reason_option_id'] ?? 0);
        $remarks = $input['provider_hold_remarks'] ?? null;
        $reason = $reasonId ? ProviderHoldReason::query()->find($reasonId) : null;
        $option = $optionId ? LeadReasonFollowupOption::query()->where('reason_type', 'provider_hold_reason')->whereKey($optionId)->value('name') : null;

        if (! $reason) {
            $errors[] = 'Choose why this lead is being put on hold.';
        }
        if ($reason && $this->reasonNeedsOption('provider_hold_reason', (int) $reason->id) && ! $option) {
            $errors[] = 'Choose which of these happened.';
        }
        if ($remarkError = C::remarkError(is_string($remarks) ? $remarks : null, $minRemark)) {
            $errors[] = $remarkError;
        }

        $followupAt = $this->parseTime($input['hold_followup_at'] ?? null);
        if (! $followupAt) {
            $errors[] = 'Set when we should follow up.';
        } elseif ($followupAt->lte(now())) {
            $errors[] = 'The follow-up time must be in the future.';
        }

        $needs = C::providerHoldNeeds($reason?->code, $option);
        $answers = $this->answers($input['hold_answers'] ?? []);
        if (! empty($needs['said']) && C::holdAnswer($answers, 'said') === '') {
            $errors[] = $this->saidError($reason?->code, true);
        }
        if (! empty($needs['busy_until']) && C::holdAnswer($answers, 'busy_until') === '') {
            $errors[] = 'Enter when the provider will be free.';
        }
        if (! empty($needs['docs_needed']) && C::holdAnswer($answers, 'docs_needed') === '') {
            $errors[] = 'Write which documents or checks we are waiting for.';
        }
        if (! empty($needs['last_spoke']) && C::holdAnswer($answers, 'last_spoke_at') === '') {
            $errors[] = 'Enter when we last spoke with the provider.';
        }
        if (! empty($needs['callback_at']) && C::holdAnswer($answers, 'callback_at') === '') {
            $errors[] = 'Enter when the provider asked us to call, or when they said they would call back.';
        }

        return array_values(array_unique($errors));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function applyCustomerHold(Lead $lead, array $data, array $input): array
    {
        $data['hold_reason_id'] = (int) ($input['hold_reason_id'] ?? 0) ?: null;
        $data['hold_reason_option_id'] = (int) ($input['hold_reason_option_id'] ?? 0) ?: null;
        $data['hold_remarks'] = trim((string) ($input['hold_remarks'] ?? '')) ?: null;
        $data['hold_answers'] = $this->answers($input['hold_answers'] ?? []);
        $followupAt = $this->parseTime($input['hold_followup_at'] ?? null);
        $data['hold_followup_at'] = $followupAt?->toDateTimeString();
        $this->saveFollowup($lead, $followupAt, $this->followupReason($data['hold_reason_id'], false, $data['hold_remarks']));

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function applyProviderHold(Lead $lead, array $data, array $input): array
    {
        $data['provider_hold_reason_id'] = (int) ($input['provider_hold_reason_id'] ?? 0) ?: null;
        $data['provider_hold_reason_option_id'] = (int) ($input['provider_hold_reason_option_id'] ?? 0) ?: null;
        $data['provider_hold_remarks'] = trim((string) ($input['provider_hold_remarks'] ?? '')) ?: null;
        $data['hold_answers'] = $this->answers($input['hold_answers'] ?? []);
        $followupAt = $this->parseTime($input['hold_followup_at'] ?? null);
        $data['hold_followup_at'] = $followupAt?->toDateTimeString();
        $this->saveFollowup($lead, $followupAt, $this->followupReason($data['provider_hold_reason_id'], true, $data['provider_hold_remarks']));

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function clearCustomerHold(array $data): array
    {
        unset(
            $data['hold_reason_id'],
            $data['hold_reason_option_id'],
            $data['hold_remarks'],
            $data['hold_answers'],
            $data['hold_followup_at']
        );

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function clearProviderHold(array $data): array
    {
        unset(
            $data['provider_hold_reason_id'],
            $data['provider_hold_reason_option_id'],
            $data['provider_hold_remarks'],
            $data['hold_answers'],
            $data['hold_followup_at']
        );

        return $data;
    }

    /**
     * @return array{key: string, label: string, text: string}|null
     */
    public function recordedReason(Lead $lead, bool $provider = false): ?array
    {
        $history = \Modules\LeadManagement\Entities\LeadTypeHistory::currentFor((int) $lead->id, $provider ? Lead::TYPE_PROVIDER : Lead::TYPE_CUSTOMER);
        $data = $history && is_array($history->data) ? $history->data : [];
        $reasonId = (int) ($provider ? ($data['provider_hold_reason_id'] ?? 0) : ($data['hold_reason_id'] ?? 0));
        if ($reasonId <= 0) {
            return null;
        }
        $reason = $provider ? ProviderHoldReason::query()->find($reasonId) : LeadHoldReason::query()->find($reasonId);
        $optionId = (int) ($provider ? ($data['provider_hold_reason_option_id'] ?? 0) : ($data['hold_reason_option_id'] ?? 0));
        $option = $optionId ? LeadReasonFollowupOption::query()->whereKey($optionId)->value('name') : null;
        $remarks = trim((string) ($provider ? ($data['provider_hold_remarks'] ?? '') : ($data['hold_remarks'] ?? '')));
        $label = trim(($reason?->name ?? 'Hold').($option ? ' — '.$option : ''));

        return [
            'key' => 'hold:'.$reasonId.':'.$optionId,
            'label' => $label,
            'text' => $remarks !== '' ? $remarks : $label,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function answers(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($value)) {
            return [];
        }
        $clean = [];
        foreach ($value as $key => $item) {
            if (! is_string($key) || ! is_scalar($item)) {
                continue;
            }
            $text = trim((string) $item);
            if ($text === '') {
                continue;
            }
            $clean[$key] = mb_substr($text, 0, 255);
        }

        return $clean;
    }

    public function parseTime(mixed $value): ?Carbon
    {
        $raw = is_scalar($value) ? trim((string) $value) : '';
        if ($raw === '') {
            return null;
        }
        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function reasonNeedsOption(string $reasonType, int $reasonId): bool
    {
        return LeadReasonFollowupOption::query()
            ->where('reason_type', $reasonType)
            ->where('reason_id', $reasonId)
            ->where('is_active', true)
            ->exists();
    }

    private function saidError(?string $code, bool $provider): string
    {
        if ($provider) {
            return match ($code) {
                'provider_busy' => 'Write what the provider said about being busy.',
                'waiting_docs' => 'Write what is still missing.',
                'not_reached' => 'Write what happened when we tried to reach the provider.',
                'waiting_callback' => 'Write what the provider said about calling back.',
                default => 'Write what the provider said.',
            };
        }

        return match ($code) {
            'waiting_decision' => 'Write what the customer said about deciding.',
            'waiting_provider' => 'Write what we are waiting for from the provider.',
            'job_not_ready' => 'Write what the customer said about the job not being ready.',
            'waiting_payment' => 'Write what the customer said about paying.',
            'not_reached' => 'Write what happened when we tried to reach the customer.',
            default => 'Write what the customer said.',
        };
    }

    private function followupReason(?int $reasonId, bool $provider, ?string $remarks): string
    {
        $reason = $reasonId
            ? ($provider ? ProviderHoldReason::query()->find($reasonId) : LeadHoldReason::query()->find($reasonId))
            : null;
        $name = trim((string) ($reason?->name ?? 'Put on hold'));
        $note = trim((string) $remarks);

        return $note !== '' ? $name.' — '.$note : $name;
    }

    private function saveFollowup(Lead $lead, ?Carbon $followupAt, string $reason): void
    {
        if (! $followupAt) {
            return;
        }
        $lead->next_followup_at = $followupAt;
        $lead->next_followup_reason = mb_substr($reason, 0, 1000);
        $lead->save();
    }
}
