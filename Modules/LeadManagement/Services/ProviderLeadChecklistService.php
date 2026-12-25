<?php

namespace Modules\LeadManagement\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadProviderChecklist;
use Modules\LeadManagement\Entities\ProviderChecklistItem;
use Modules\ProviderManagement\Entities\Provider;

class ProviderLeadChecklistService
{
    public function __construct(
        private readonly ProviderLeadPanelMatchService $panelMatch
    ) {}

    public function orderedActiveItems(): Collection
    {
        return ProviderChecklistItem::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int, array{provider_checklist_item_id:int|string, is_done:mixed, provider_id?:string|null}>  $submittedItems
     * @return array<string, array{label:string, old:string, new:string}>
     */
    public function apply(Lead $lead, array $submittedItems): array
    {
        $items = $this->orderedActiveItems();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => translate('No_checklist_items_configured'),
            ]);
        }

        $submittedById = [];
        foreach ($submittedItems as $row) {
            $itemId = (int) ($row['provider_checklist_item_id'] ?? 0);
            if ($itemId < 1) {
                continue;
            }
            $submittedById[$itemId] = $row;
        }

        $existing = LeadProviderChecklist::query()
            ->where('lead_id', $lead->id)
            ->get()
            ->keyBy('provider_checklist_item_id');

        $desired = [];
        $seenPending = false;
        foreach ($items as $item) {
            $itemId = (int) $item->id;
            $current = $existing->get($itemId);
            $row = $submittedById[$itemId] ?? null;
            $isDone = $row !== null
                ? filter_var($row['is_done'] ?? false, FILTER_VALIDATE_BOOLEAN)
                : (bool) ($current?->is_done);
            $providerId = $row !== null
                ? (trim((string) ($row['provider_id'] ?? '')) ?: null)
                : ($current?->provider_id ?: null);

            if (! $isDone) {
                $seenPending = true;
                $providerId = null;
            } elseif ($seenPending) {
                throw ValidationException::withMessages([
                    'items' => translate('Complete_previous_checklist_items_first'),
                ]);
            }

            if ($isDone && $item->requires_provider) {
                $providerId = $this->assertRegisteredProvider($lead);
            } else {
                $providerId = null;
            }

            $desired[$itemId] = [
                'item' => $item,
                'is_done' => $isDone,
                'provider_id' => $providerId,
                'was_done' => (bool) ($current?->is_done),
                'was_provider_id' => $current?->provider_id ?: null,
            ];
        }

        $changes = [];
        DB::transaction(function () use ($lead, $desired, &$changes) {
            foreach ($desired as $itemId => $state) {
                /** @var ProviderChecklistItem $item */
                $item = $state['item'];
                LeadProviderChecklist::updateOrCreate(
                    [
                        'lead_id' => $lead->id,
                        'provider_checklist_item_id' => $itemId,
                    ],
                    [
                        'is_done' => $state['is_done'],
                        'provider_id' => $state['provider_id'],
                    ]
                );

                if ($state['was_done'] === $state['is_done'] && $state['was_provider_id'] === $state['provider_id']) {
                    continue;
                }

                $changes['provider_checklist_'.$itemId] = [
                    'label' => $item->name,
                    'old' => $this->statusLabel($state['was_done'], $state['was_provider_id']),
                    'new' => $this->statusLabel($state['is_done'], $state['provider_id']),
                ];
            }
        });

        return $changes;
    }

    /**
     * @return array{id: string, name: string, url: string, phone: string}|null
     */
    public function matchedProviderForLead(Lead $lead): ?array
    {
        $match = $this->panelMatch->matchForLead($lead);
        if ($match === null) {
            return null;
        }

        $provider = Provider::query()
            ->ofStatus(1)
            ->ofApproval(1)
            ->find($match['id']);

        if (! $provider || ! $this->providerMatchesLeadPhone($provider, $lead)) {
            return null;
        }

        $phone = trim((string) ($provider->contact_person_phone ?: $provider->company_phone ?: $lead->phone_number));

        return [
            'id' => (string) $provider->id,
            'name' => $match['name'],
            'url' => $match['url'],
            'phone' => $phone,
        ];
    }

    public function providerMatchesLeadPhone(Provider $provider, Lead $lead): bool
    {
        $leadPhone = $this->panelMatch->normalizePhone($lead->phone_number);
        if ($leadPhone === null) {
            return false;
        }

        $provider->loadMissing('owner:id,phone');
        foreach ([
            $provider->company_phone ?? '',
            $provider->contact_person_phone ?? '',
            $provider->owner?->phone ?? '',
        ] as $phone) {
            if ($this->panelMatch->normalizePhone($phone) === $leadPhone) {
                return true;
            }
        }

        return false;
    }

    private function assertRegisteredProvider(Lead $lead): string
    {
        $match = $this->matchedProviderForLead($lead);
        if ($match === null) {
            throw ValidationException::withMessages([
                'provider_id' => translate('No_matching_provider_found_for_this_lead'),
            ]);
        }

        return $match['id'];
    }

    private function statusLabel(bool $isDone, ?string $providerId): string
    {
        if (! $isDone) {
            return translate('Pending');
        }

        if ($providerId) {
            $provider = Provider::withTrashed()->find($providerId);
            $name = trim((string) ($provider?->company_name ?: $provider?->contact_person_name ?: ''));
            if ($name !== '') {
                return translate('Done').' — '.$name;
            }
        }

        return translate('Done');
    }
}
