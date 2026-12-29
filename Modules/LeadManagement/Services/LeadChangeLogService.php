<?php

namespace Modules\LeadManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\CustomerLeadTag;
use Modules\LeadManagement\Entities\District;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadCancellationReason;
use Modules\LeadManagement\Entities\LeadHoldReason;
use Modules\LeadManagement\Entities\ProviderHoldReason;
use Modules\LeadManagement\Entities\LeadChangeLog;
use Modules\LeadManagement\Entities\LeadFutureCustomerReason;
use Modules\LeadManagement\Entities\LeadFutureCustomerReasonOption;
use Modules\LeadManagement\Entities\LeadFutureProviderReason;
use Modules\LeadManagement\Entities\LeadInvalidReason;
use Modules\LeadManagement\Entities\LeadReasonFollowupOption;
use Modules\LeadManagement\Entities\ProviderCancellationReason;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\ServiceManagement\Entities\Service;
use Modules\ZoneManagement\Entities\Zone;
use Modules\ProviderManagement\Entities\Provider;

class LeadChangeLogService
{
    public function record(int $leadId, array $changes, ?string $changedBy = null): void
    {
        if ($changes === []) {
            return;
        }

        LeadChangeLog::create([
            'lead_id' => $leadId,
            'changed_by' => $changedBy ?? Auth::id(),
            'changes' => $changes,
        ]);
    }

    /**
     * Follow-up was taken. From = when it was due, to = when it was taken.
     */
    public function recordFollowupTaken(
        int $leadId,
        Carbon|string|null $dueAt,
        Carbon|string|null $takenAt,
        ?string $remarks = null,
        ?string $changedBy = null
    ): void {
        $this->record($leadId, [
            'followup_taken' => $this->followupEventChange(
                'Follow_up_taken',
                $this->formatFollowupWhen($dueAt),
                $this->formatFollowupWhen($takenAt),
                $remarks
            ),
        ], $changedBy);
    }

    /**
     * Follow-up was moved. From = previous time, to = new time.
     */
    public function recordFollowupRescheduled(
        int $leadId,
        Carbon|string|null $fromAt,
        Carbon|string|null $toAt,
        ?string $reason = null,
        ?string $changedBy = null
    ): void {
        $this->record($leadId, [
            'followup_rescheduled' => $this->followupEventChange(
                'Follow_up_rescheduled',
                $this->formatFollowupWhen($fromAt),
                $this->formatFollowupWhen($toAt),
                $reason
            ),
        ], $changedBy);
    }

    /**
     * Write one missed event for this due time. Later actions for the same due do not add another.
     */
    public function recordFollowupMissed(int $leadId, Carbon|string $dueAt, ?string $changedBy = null): bool
    {
        $due = $dueAt instanceof Carbon ? $dueAt : Carbon::parse($dueAt);
        $dueKey = $due->format('Y-m-d H:i:s');

        if ($this->followupMissedAlreadyLogged($leadId, $dueKey)) {
            return false;
        }

        $this->record($leadId, [
            'followup_missed' => [
                'label' => 'Follow_up_missed',
                'old' => $this->formatFollowupWhen($due),
                'new' => translate('Missed_Follow_up'),
                'due_at' => $dueKey,
            ],
        ], $changedBy);

        return true;
    }

    /**
     * Missed only when the follow-up was still open after its due time.
     */
    public function recordFollowupMissedIfPast(
        int $leadId,
        Carbon|string|null $dueAt,
        Carbon|string|null $actedAt = null,
        ?string $changedBy = null
    ): bool {
        if ($dueAt === null || $dueAt === '') {
            return false;
        }

        $due = $dueAt instanceof Carbon ? $dueAt : Carbon::parse($dueAt);
        $acted = $actedAt instanceof Carbon
            ? $actedAt
            : ($actedAt ? Carbon::parse($actedAt) : Carbon::now());

        if ($acted->lte($due)) {
            return false;
        }

        return $this->recordFollowupMissed($leadId, $due, $changedBy);
    }

    public function followupMissedAlreadyLogged(int $leadId, string $dueKey): bool
    {
        return LeadChangeLog::query()
            ->where('lead_id', $leadId)
            ->where('changes->followup_missed->due_at', $dueKey)
            ->exists();
    }

    /**
     * Drop the take (and matching miss) written when a Superfone call was linked.
     * Used on unlink so Change History does not keep a take after the follow-up is gone.
     */
    public function removeFollowupTakenEvents(
        int $leadId,
        Carbon|string|null $dueAt,
        Carbon|string|null $takenAt
    ): int {
        $removed = LeadChangeLog::query()
            ->where('lead_id', $leadId)
            ->where('changes->followup_taken->old', $this->formatFollowupWhen($dueAt))
            ->where('changes->followup_taken->new', $this->formatFollowupWhen($takenAt))
            ->delete();

        if ($dueAt === null || $dueAt === '' || $takenAt === null || $takenAt === '') {
            return $removed;
        }

        $due = $dueAt instanceof Carbon ? $dueAt : Carbon::parse($dueAt);
        $taken = $takenAt instanceof Carbon ? $takenAt : Carbon::parse($takenAt);
        if ($taken->lte($due)) {
            return $removed;
        }

        $removed += LeadChangeLog::query()
            ->where('lead_id', $leadId)
            ->where('changes->followup_missed->due_at', $due->format('Y-m-d H:i:s'))
            ->delete();

        return $removed;
    }

    /**
     * @return array{label: string, old: string, new: string, reason?: string}
     */
    private function followupEventChange(string $label, string $from, string $to, ?string $detail = null): array
    {
        $change = [
            'label' => $label,
            'old' => $from,
            'new' => $to,
        ];

        $detail = trim((string) $detail);
        if ($detail !== '') {
            $change['reason'] = $detail;
        }

        return $change;
    }

    private function formatFollowupWhen(Carbon|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $at = $value instanceof Carbon ? $value : Carbon::parse($value);

        return $at->format('d F Y h:i a');
    }

    /**
     * @return array<string, array{label: string, old: string, new: string}>
     */
    public function buildTypeHistoryDiff(string $leadType, array $oldData, array $newData): array
    {
        $diff = [];

        foreach ($this->typeHistoryFieldLabels($leadType) as $key => $labelKey) {
            if ($key === 'zone_ids' && $leadType === Lead::TYPE_PROVIDER) {
                $oldNorm = $this->normalizeProviderZoneIds($oldData);
                $newNorm = $this->normalizeProviderZoneIds($newData);
                if ($oldNorm === $newNorm) {
                    continue;
                }
                $diff[$key] = [
                    'label' => $labelKey,
                    'old' => $this->providerZonesDisplay($oldData),
                    'new' => $this->providerZonesDisplay($newData),
                ];
                continue;
            }

            $old = $oldData[$key] ?? null;
            $new = $newData[$key] ?? null;

            if ($this->normalizeTypeHistoryValue($leadType, $key, $old) === $this->normalizeTypeHistoryValue($leadType, $key, $new)) {
                continue;
            }

            $diff[$key] = [
                'label' => $labelKey,
                'old' => $this->typeHistoryDisplayValue($leadType, $key, $old),
                'new' => $this->typeHistoryDisplayValue($leadType, $key, $new),
            ];
        }

        return $diff;
    }

    /**
     * @param  array<int|string>  $oldTagIds
     * @param  array<int|string>  $newTagIds
     * @return array<string, array{label: string, old: string, new: string}>
     */
    public function buildCustomerTagsDiff(array $oldTagIds, array $newTagIds): array
    {
        $oldNorm = $this->normalizeIdList($oldTagIds);
        $newNorm = $this->normalizeIdList($newTagIds);

        if ($oldNorm === $newNorm) {
            return [];
        }

        return [
            'customer_lead_tags' => [
                'label' => 'Tags',
                'old' => $this->customerTagsDisplay($oldTagIds),
                'new' => $this->customerTagsDisplay($newTagIds),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function typeHistoryFieldLabels(string $leadType): array
    {
        return match ($leadType) {
            Lead::TYPE_CUSTOMER => [
                'zone_id' => 'Zone',
                'area_id' => 'Area',
                'service_category' => 'Category',
                'service_subcategory' => 'Sub_Category',
                'service_name' => 'Service',
                'variant_key' => 'Select_Service_Variant',
                'service_description' => 'Service_Additional_Details_(Optional)',
                'estimated_service_at' => 'Estimated_Date_Time_of_Service',
                'estimated_service_value' => 'Estimated_Service_Value',
                'lead_temperature' => 'Lead_Temperature',
                'customer_lead_status_id' => 'Customer_Lead_Status',
                'temporary_provider_id' => 'Temporary_Provider',
                'cancellation_reason_id' => 'Customer_cancellation_reasons',
                'cancellation_reason_option_id' => 'Follow_up',
                'cancellation_remarks' => 'Cancellation_Remarks',
                'hold_reason_id' => 'Hold_reason',
                'hold_reason_option_id' => 'Follow_up',
                'hold_remarks' => 'Hold_remarks',
                'hold_followup_at' => 'Follow_up',
            ],
            Lead::TYPE_PROVIDER => [
                'district_id' => 'District',
                'full_address' => 'Full_Address',
                'service_areas' => 'Service_Areas',
                'zone_ids' => 'Zone',
                'area_id' => 'Area',
                'provider_service_category' => 'Service_Category',
                'provider_service_subcategory' => 'Sub_Category',
                'provider_service_details' => 'Service_Details',
                'lead_temperature' => 'Lead_Temperature',
                'provider_lead_status_id' => 'Provider_Lead_Status',
                'provider_cancellation_reason_id' => 'Provider_cancellation_reasons',
                'provider_cancellation_reason_option_id' => 'Follow_up',
                'provider_cancellation_remarks' => 'Cancellation_Remarks',
                'provider_cancellation_service' => 'Service',
                'provider_hold_reason_id' => 'Hold_reason',
                'provider_hold_reason_option_id' => 'Follow_up',
                'provider_hold_remarks' => 'Hold_remarks',
                'hold_followup_at' => 'Follow_up',
            ],
            Lead::TYPE_INVALID => [
                'invalid_reason_id' => 'Reason',
                'invalid_reason_option_id' => 'Follow_up',
                'area_id' => 'Area',
                'invalid_remarks' => 'Remarks',
            ],
            Lead::TYPE_FUTURE_CUSTOMER => [
                'future_customer_reason_id' => 'Reason',
                'future_customer_reason_option_id' => 'Follow_up',
                'area_id' => 'Area',
                'future_customer_remarks' => 'Remarks',
            ],
            Lead::TYPE_FUTURE_PROVIDER => [
                'future_provider_reason_id' => 'Reason',
                'future_provider_reason_option_id' => 'Follow_up',
                'area_id' => 'Area',
                'future_provider_remarks' => 'Remarks',
            ],
            default => [],
        };
    }

    /**
     * @param  array<int|string>  $ids
     */
    protected function normalizeIdList(array $ids): string
    {
        $normalized = array_values(array_unique(array_filter(array_map(static fn ($id) => (string) $id, $ids))));

        sort($normalized);

        return implode(',', $normalized);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function normalizeProviderZoneIds(array $data): string
    {
        $ids = [];
        if (! empty($data['zone_ids']) && is_array($data['zone_ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('strval', $data['zone_ids']))));
        } elseif (! empty($data['zone_id'])) {
            $ids = [(string) $data['zone_id']];
        }

        sort($ids);

        return implode(',', $ids);
    }

    protected function normalizeTypeHistoryValue(string $leadType, string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($key === 'estimated_service_at') {
            try {
                return Carbon::parse($value)->format('Y-m-d H:i');
            } catch (\Throwable $e) {
                return (string) $value;
            }
        }

        if (is_array($value)) {
            return $this->normalizeIdList($value);
        }

        return (string) $value;
    }

    protected function typeHistoryDisplayValue(string $leadType, string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($key) {
            'zone_id' => Zone::withoutGlobalScopes()->find($value)?->name ?? (string) $value,
            'area_id' => CustomerLeadArea::find($value)?->name ?? (string) $value,
            'service_category', 'service_subcategory', 'provider_service_category', 'provider_service_subcategory' => Category::withoutGlobalScopes()->find($value)?->name ?? (string) $value,
            'service_name' => Service::withoutGlobalScopes()->find($value)?->name ?? (string) $value,
            'lead_temperature' => Lead::leadTemperatureLabel(is_string($value) ? $value : null),
            'customer_lead_status_id' => CustomerLeadStatus::find($value)?->name ?? (string) $value,
            'provider_lead_status_id' => ProviderLeadStatus::find($value)?->name ?? (string) $value,
            'cancellation_reason_id' => LeadCancellationReason::find($value)?->name ?? (string) $value,
            'provider_cancellation_reason_id' => ProviderCancellationReason::find($value)?->name ?? (string) $value,
            'hold_reason_id' => LeadHoldReason::find($value)?->name ?? (string) $value,
            'provider_hold_reason_id' => ProviderHoldReason::find($value)?->name ?? (string) $value,
            'invalid_reason_id' => LeadInvalidReason::find($value)?->name ?? (string) $value,
            'future_customer_reason_id' => LeadFutureCustomerReason::find($value)?->name ?? (string) $value,
            'future_customer_reason_option_id' => LeadFutureCustomerReasonOption::find($value)?->name ?? (string) $value,
            'future_provider_reason_id' => LeadFutureProviderReason::find($value)?->name ?? (string) $value,
            'invalid_reason_option_id', 'future_provider_reason_option_id', 'cancellation_reason_option_id', 'provider_cancellation_reason_option_id', 'hold_reason_option_id', 'provider_hold_reason_option_id' => LeadReasonFollowupOption::find($value)?->name ?? (string) $value,
            'district_id' => District::find($value)?->name ?? (string) $value,
            'temporary_provider_id' => Provider::find($value)?->company_name ?? (string) $value,
            'estimated_service_at', 'hold_followup_at' => $this->formatDateTime($value),
            'estimated_service_value' => is_numeric($value) ? with_currency_symbol((float) $value) : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function providerZonesDisplay(array $data): string
    {
        $ids = [];
        if (! empty($data['zone_ids']) && is_array($data['zone_ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('strval', $data['zone_ids']))));
        } elseif (! empty($data['zone_id'])) {
            $ids = [(string) $data['zone_id']];
        }

        if ($ids === []) {
            return '—';
        }

        $labels = [];
        foreach ($ids as $id) {
            $name = Zone::withoutGlobalScopes()->find($id)?->name;
            if ($name) {
                $labels[] = $name;
            }
        }

        return $labels !== [] ? implode(', ', $labels) : '—';
    }

    /**
     * @param  array<int|string>  $tagIds
     */
    protected function customerTagsDisplay(array $tagIds): string
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($id) => (int) $id, $tagIds))));
        if ($ids === []) {
            return '—';
        }

        $names = CustomerLeadTag::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();

        return $names !== [] ? implode(', ', $names) : '—';
    }

    protected function formatDateTime(mixed $value): string
    {
        try {
            return Carbon::parse($value)->format('d F Y h:i a');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }
}
