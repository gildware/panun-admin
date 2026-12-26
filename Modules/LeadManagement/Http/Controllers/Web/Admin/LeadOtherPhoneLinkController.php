<?php

namespace Modules\LeadManagement\Http\Controllers\Web\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\LeadOtherPhoneLinkService;
use Modules\LeadManagement\Services\PartyPhoneDirectory;
use Modules\ProviderManagement\Entities\Provider;
use Modules\UserManagement\Entities\User;

class LeadOtherPhoneLinkController extends Controller
{
    public function __construct(
        private readonly LeadOtherPhoneLinkService $linker,
        private readonly PartyPhoneDirectory $phones,
    ) {}

    public function searchPeople(Request $request): JsonResponse
    {
        $type = (string) $request->query('owner_type', PartyAlternatePhone::OWNER_CUSTOMER);
        $term = trim((string) $request->query('q', ''));
        $excludeLeadId = (int) $request->query('exclude_lead_id', 0);

        // Allow single-digit lead IDs; require 2+ chars for name/phone search.
        if ($term === '' || (mb_strlen($term) < 2 && ! ctype_digit($term))) {
            return response()->json(['people' => []]);
        }

        $digits = PartyPhoneDirectory::normalizeDigits($term) ?? '';
        $leadIdTerm = ctype_digit($term) ? (int) $term : 0;

        if ($type === PartyAlternatePhone::OWNER_PROVIDER) {
            $otherPhoneProviderIds = [];
            if ($digits !== '') {
                $otherPhoneProviderIds = PartyAlternatePhone::query()
                    ->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER)
                    ->where('phone_digits', 'like', '%'.$digits.'%')
                    ->pluck('owner_id')
                    ->all();
            }
            $providers = Provider::query()
                ->where(function ($query) use ($term, $digits, $otherPhoneProviderIds) {
                    $query->where('company_name', 'like', '%'.$term.'%')
                        ->orWhere('contact_person_name', 'like', '%'.$term.'%')
                        ->orWhere('company_phone', 'like', '%'.$term.'%')
                        ->orWhere('contact_person_phone', 'like', '%'.$term.'%');
                    if ($digits !== '') {
                        $query->orWhere('company_phone', 'like', '%'.$digits)
                            ->orWhere('contact_person_phone', 'like', '%'.$digits);
                    }
                    if ($otherPhoneProviderIds !== []) {
                        $query->orWhereIn('id', $otherPhoneProviderIds);
                    }
                })
                ->orderByDesc('updated_at')
                ->limit(8)
                ->get(['id', 'company_name', 'contact_person_name', 'company_phone', 'contact_person_phone']);

            $people = $providers->map(function (Provider $provider) {
                $name = trim((string) ($provider->company_name ?: $provider->contact_person_name)) ?: (string) $provider->id;
                $phone = $provider->company_phone ?: $provider->contact_person_phone;

                return [
                    'id' => (string) $provider->id,
                    'owner_type' => PartyAlternatePhone::OWNER_PROVIDER,
                    'label' => $name,
                    'phone' => $phone,
                    'tag' => 'provider',
                    'tag_label' => translate('Provider'),
                    'meta' => '',
                ];
            });

            $leadPeople = $this->searchOpenLeads(
                term: $term,
                digits: $digits,
                leadIdTerm: $leadIdTerm,
                excludeLeadId: $excludeLeadId,
                leadTypes: [Lead::TYPE_PROVIDER],
                ownerType: PartyAlternatePhone::OWNER_PROVIDER_LEAD,
                limit: 8,
            );

            return response()->json([
                'people' => $people->concat($leadPeople)->values(),
            ]);
        }

        $customers = User::query()
            ->whereIn('user_type', CUSTOMER_USER_TYPES)
            ->where(function ($query) use ($term, $digits) {
                $query->where('first_name', 'like', '%'.$term.'%')
                    ->orWhere('last_name', 'like', '%'.$term.'%')
                    ->orWhere('phone', 'like', '%'.$term.'%')
                    ->orWhere(DB::raw("CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,''))"), 'like', '%'.$term.'%');
                if ($digits !== '') {
                    $query->orWhere('phone', 'like', '%'.$digits);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(12)
            ->get(['id', 'first_name', 'last_name', 'phone']);

        $customerPeople = $customers->map(function (User $user) {
            $name = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));

            return [
                'id' => (string) $user->id,
                'owner_type' => PartyAlternatePhone::OWNER_CUSTOMER,
                'label' => $name !== '' ? $name : (string) $user->phone,
                'phone' => $user->phone,
                'tag' => 'customer',
                'tag_label' => translate('Customer'),
                'meta' => '',
            ];
        });

        $leadPeople = $this->searchOpenLeads(
            term: $term,
            digits: $digits,
            leadIdTerm: $leadIdTerm,
            excludeLeadId: $excludeLeadId,
            leadTypes: [Lead::TYPE_CUSTOMER, Lead::TYPE_UNKNOWN, Lead::TYPE_FUTURE_CUSTOMER],
            ownerType: PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
            limit: 8,
        );

        return response()->json([
            'people' => $customerPeople->concat($leadPeople)->values(),
        ]);
    }

    /**
     * @param  list<string>  $leadTypes
     * @return Collection<int, array<string, mixed>>
     */
    private function searchOpenLeads(
        string $term,
        string $digits,
        int $leadIdTerm,
        int $excludeLeadId,
        array $leadTypes,
        string $ownerType,
        int $limit = 8,
    ): Collection {
        $leadQuery = Lead::query()
            ->whereIn('lead_type', $leadTypes)
            ->where(function ($query) use ($term, $digits, $leadIdTerm) {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('phone_number', 'like', '%'.$term.'%');
                if ($digits !== '') {
                    $query->orWhere('phone_number', 'like', '%'.$digits);
                }
                if ($leadIdTerm > 0) {
                    $query->orWhere('id', $leadIdTerm);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(40);

        if ($excludeLeadId > 0) {
            $leadQuery->where('id', '!=', $excludeLeadId);
        }

        $openStatus = app(LeadOpenStatusService::class);

        return $leadQuery->get(['id', 'name', 'phone_number', 'lead_type'])
            ->filter(function (Lead $lead) use ($openStatus, $leadIdTerm) {
                // Exact lead ID always selectable so staff can connect by #id.
                if ($leadIdTerm > 0 && (int) $lead->id === $leadIdTerm) {
                    return true;
                }

                return $openStatus->isLeadOpen($lead);
            })
            ->take($limit)
            ->map(function (Lead $lead) use ($ownerType) {
                $name = trim((string) ($lead->name ?? '')) ?: ('Lead #'.$lead->id);
                $typeKey = strtolower((string) ($lead->lead_type ?: Lead::TYPE_UNKNOWN));
                $typeLabel = Lead::leadTypes()[$typeKey] ?? ucfirst($typeKey);

                return [
                    'id' => (string) $lead->id,
                    'owner_type' => $ownerType,
                    'label' => $name,
                    'phone' => $lead->phone_number,
                    'tag' => 'lead',
                    'tag_label' => translate('Lead'),
                    'lead_type' => $typeKey,
                    'lead_type_label' => translate($typeLabel) ?: $typeLabel,
                    'meta' => '#'.$lead->id,
                ];
            })
            ->values();
    }

    public function options(Request $request, int $id): JsonResponse
    {
        $ownerType = (string) $request->query('owner_type', '');
        $ownerId = (string) $request->query('owner_id', '');
        if (! in_array($ownerType, [
            PartyAlternatePhone::OWNER_CUSTOMER,
            PartyAlternatePhone::OWNER_PROVIDER,
            PartyAlternatePhone::OWNER_PROVIDER_LEAD,
            PartyAlternatePhone::OWNER_CUSTOMER_LEAD,
        ], true)
            || $ownerId === ''
        ) {
            return response()->json(['open_leads' => [], 'bookings' => []]);
        }

        $openLeads = $this->linker->openLeadsForOwner($ownerType, $ownerId);
        $bookings = $this->linker->bookingsForOwner($ownerType, $ownerId);

        return response()->json([
            'open_leads' => $openLeads->map(fn (Lead $lead) => [
                'id' => (int) $lead->id,
                'label' => '#'.$lead->id.' — '.($lead->name ?: translate('Lead')),
                'phone' => $lead->phone_number,
                'type' => $lead->lead_type,
            ])->values(),
            'bookings' => $bookings->map(function (Booking $booking) {
                $status = (string) $booking->booking_status;
                $closed = in_array($status, Booking::CLOSED_STATUSES_FOR_INBOUND_LEAD_MATCH, true);

                return [
                    'id' => (string) $booking->id,
                    'label' => '#'.($booking->readable_id ?: $booking->id).' — '.$status,
                    'status' => $status,
                    'is_open' => ! $closed,
                ];
            })->values(),
        ]);
    }

    public function store(Request $request, int $id): RedirectResponse|\Illuminate\Http\Response
    {
        $lead = Lead::query()->findOrFail($id);
        if ($lead->trashed()) {
            toastr()->error(translate('Cannot_link_other_phone_on_deleted_lead') ?: 'Cannot link other phone on a deleted lead');

            return redirect()->route('admin.lead.show', $id);
        }

        $validated = $request->validate([
            'owner_type' => ['required', 'in:customer,provider,provider_lead,customer_lead'],
            'owner_id' => ['required', 'string'],
            'action' => ['required', 'in:keep_lead,merge_lead,attach_booking'],
            'target_lead_id' => ['nullable', 'integer'],
            'booking_id' => ['nullable', 'string'],
        ]);

        try {
            $result = $this->linker->link($lead, $validated);
        } catch (\InvalidArgumentException $e) {
            toastr()->error($e->getMessage());

            return redirect()->back()->withInput();
        } catch (\Throwable $e) {
            report($e);
            toastr()->error(translate('Something_went_wrong') ?: 'Something went wrong');

            return redirect()->back()->withInput();
        }

        toastr()->success($result['message']);

        if ($request->boolean('in_modal')) {
            return response()->view('leadmanagement::admin.leads.partials._close-preview-modal', [
                'message' => $result['message'],
            ]);
        }

        if (! empty($result['redirect_lead_id'])) {
            return redirect()->route('admin.lead.show', $result['redirect_lead_id']);
        }

        return redirect()->route('admin.lead.deleted');
    }

    /**
     * Move remaining history from a lead whose phone is already linked into the
     * linked lead, then archive the source (fixes incomplete merges).
     */
    public function finishMerge(Request $request, int $id): RedirectResponse|\Illuminate\Http\Response
    {
        // Allow finishing an incomplete merge even when the source is already soft-deleted.
        $lead = Lead::withTrashed()->findOrFail($id);

        try {
            $result = $this->linker->finishMergeIntoLinkedLead($lead);
        } catch (\InvalidArgumentException $e) {
            toastr()->error($e->getMessage());

            return redirect()->back();
        } catch (\Throwable $e) {
            report($e);
            toastr()->error(translate('Something_went_wrong') ?: 'Something went wrong');

            return redirect()->back();
        }

        toastr()->success($result['message']);

        if ($request->boolean('in_modal')) {
            return response()->view('leadmanagement::admin.leads.partials._close-preview-modal', [
                'message' => $result['message'],
            ]);
        }

        return redirect()->route('admin.lead.show', $result['redirect_lead_id']);
    }

    /**
     * Remove a wrong other-phone link (does not undo a prior data merge).
     */
    public function unlink(Request $request, int $id): RedirectResponse|\Illuminate\Http\Response
    {
        $lead = Lead::withTrashed()->findOrFail($id);

        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ]);

        try {
            $result = $this->linker->unlink($lead, (string) $validated['phone']);
        } catch (\InvalidArgumentException $e) {
            toastr()->error($e->getMessage());

            return redirect()->back();
        } catch (\Throwable $e) {
            report($e);
            toastr()->error(translate('Something_went_wrong') ?: 'Something went wrong');

            return redirect()->back();
        }

        toastr()->success($result['message']);

        if ($request->boolean('in_modal')) {
            return response()->view('leadmanagement::admin.leads.partials._close-preview-modal', [
                'message' => $result['message'],
            ]);
        }

        return redirect()->route('admin.lead.show', $result['redirect_lead_id']);
    }

    public function checkPhone(Request $request): JsonResponse
    {
        $digits = PartyPhoneDirectory::normalizeDigits((string) $request->query('phone', ''));
        if ($digits === null) {
            return response()->json(['owner' => null]);
        }

        $owner = $this->phones->findOwner($digits);

        return response()->json(['owner' => $owner]);
    }
}
