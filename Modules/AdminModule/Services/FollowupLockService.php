<?php

namespace Modules\AdminModule\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\BookingModule\Entities\Booking;
use Modules\BookingModule\Entities\BookingFollowup;
use Modules\CategoryManagement\Entities\Category;
use Modules\LeadManagement\Entities\CustomerLeadArea;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\LeadManagement\Services\ManualCallLogWrapupService;
use Modules\LeadManagement\Support\LeadCreatedByDisplay;
use Modules\ServiceManagement\Entities\Service;
use Modules\UserManagement\Entities\User;
use Modules\ZoneManagement\Entities\Zone;

class FollowupLockService
{
    public const LOCK_SNOOZE_MINUTES = 5;

    public const LOCK_SNOOZE_LIMIT = 1;

    public function __construct(
        private readonly LeadOpenStatusService $leadOpenStatus,
        private readonly CallWrapupService $wrapup,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function pendingLockFor(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        if ($this->wrapup->tablesReady() && $this->wrapup->pendingLockFor($user)) {
            return null;
        }

        if (app(CallbackLockService::class)->pendingLockFor($user)) {
            return null;
        }

        if (! $this->tablesReady()) {
            return null;
        }

        $item = $this->oldestOverdueFor($user);
        if (! $item) {
            return null;
        }

        if ($this->lockSnoozeIsHiddenFor($user, $item['key'])) {
            return null;
        }

        return $item;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function tablesReady(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('leads')
            && \Illuminate\Support\Facades\Schema::hasColumn('leads', 'next_followup_at');
    }

    public function oldestOverdueFor(User $user): ?array
    {
        if (! $this->tablesReady()) {
            return null;
        }

        $now = Carbon::now();
        $candidates = [];

        $leadQuery = Lead::query()
            ->with('source')
            ->where(function ($owner) use ($user) {
                $owner->where('handled_by', (string) $user->id);
                if ($this->userOwnsUnassignedQueue($user)) {
                    $owner->orWhere(function ($unassigned) {
                        $unassigned->whereNull('handled_by')
                            ->orWhere('handled_by', '')
                            ->orWhere('handled_by', '0')
                            ->orWhere('handled_by', Lead::HANDLED_BY_AI);
                    });
                }
            })
            ->where(function ($due) use ($now) {
                $due->whereNull('next_followup_at')
                    ->orWhere('next_followup_at', '<', $now);
            });
        $this->leadOpenStatus->restrictQueryToOpenLeads($leadQuery);

        foreach ($leadQuery->orderByRaw('CASE WHEN next_followup_at IS NULL THEN 0 ELSE 1 END')->orderBy('next_followup_at')->limit(20)->get() as $lead) {
            $due = $lead->next_followup_at instanceof Carbon
                ? $lead->next_followup_at
                : ($lead->next_followup_at ? Carbon::parse($lead->next_followup_at) : $now->copy());
            $party = $lead->lead_type === Lead::TYPE_PROVIDER ? 'provider' : 'customer';
            $candidates[] = array_merge([
                'key' => 'lead:'.$lead->id,
                'kind' => 'lead',
                'id' => (string) $lead->id,
                'followup_id' => null,
                'party' => $party,
                'title' => trim((string) ($lead->name ?: $lead->phone_number ?: ('Lead #'.$lead->id))),
                'ref' => 'L-'.$lead->id,
                'due_at' => $due,
                'reason' => $this->leadLastFollowupReason($lead),
                'record_url' => route('admin.lead.show', ['id' => $lead->id, 'in_modal' => 1]),
                'record_tab_url' => route('admin.lead.show', $lead->id),
                'take_url' => route('admin.lead.followups.store', $lead->id),
                'call_log_url' => route('admin.followup-lock.call-log'),
                'requires_next' => true,
            ], $this->callLogPartyPayload(
                $party,
                trim((string) ($lead->name ?: '')),
                trim((string) ($lead->phone_number ?: '')),
                null
            ), $this->contactPayload(
                $party,
                trim((string) ($lead->name ?: '')),
                trim((string) ($lead->phone_number ?: '')),
                $this->leadHasCallSince($lead, $due)
            ));
        }

        $bookingFollowups = \Illuminate\Support\Facades\Schema::hasTable('booking_followups')
            ? BookingFollowup::query()
            ->where('status', 'scheduled')
            ->where('date', '<', $now)
            ->whereHas('booking', function ($query) use ($user) {
                $query->eligibleForScheduledFollowups()
                    ->where(function ($owner) use ($user) {
                        $owner->where('assignee_id', (string) $user->id);
                        if ($this->userOwnsUnassignedQueue($user)) {
                            $owner->orWhere(function ($unassigned) {
                                $unassigned->whereNull('assignee_id')
                                    ->orWhere('assignee_id', '')
                                    ->orWhere('assignee_id', '0');
                            });
                        }
                    });
            })
            ->with(['booking.customer', 'booking.provider', 'booking.service_address', 'booking.assignee', 'booking.category', 'booking.subCategory', 'booking.zone', 'booking.area'])
            ->orderBy('date')
            ->limit(20)
            ->get()
            : collect();

        foreach ($bookingFollowups as $followup) {
            $booking = $followup->booking;
            if (! $booking) {
                continue;
            }
            $due = $followup->date instanceof Carbon ? $followup->date : Carbon::parse($followup->date);
            $party = (string) ($followup->for ?: 'customer');
            $contact = $this->bookingContact($booking, $party);
            $candidates[] = array_merge([
                'key' => 'booking:'.$followup->id,
                'kind' => 'booking',
                'id' => (string) $booking->id,
                'followup_id' => (int) $followup->id,
                'party' => $party,
                'title' => (string) ($booking->readable_id ?: $booking->id),
                'ref' => 'B-'.($booking->readable_id ?: $booking->id),
                'due_at' => $due,
                'reason' => $this->bookingLastFollowupReason($followup),
                'record_url' => route('admin.booking.details', [$booking->id, 'in_modal' => 1]),
                'record_tab_url' => route('admin.booking.details', [$booking->id]),
                'take_url' => route('admin.booking.followup.store', $booking->id),
                'call_log_url' => route('admin.followup-lock.call-log'),
                'requires_next' => $booking->requiresMandatoryNextFollowup(),
            ], $this->callLogPartyPayload(
                $party,
                $contact['name'],
                $contact['phone'],
                $party === 'provider' ? (string) ($booking->provider_id ?: '') : null
            ), $this->contactPayload(
                $party,
                $contact['name'],
                $contact['phone'],
                $this->bookingHasCallSince($booking, $party, $due)
            ));
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (array $a, array $b) {
            return $a['due_at']->timestamp <=> $b['due_at']->timestamp;
        });

        return $this->withRecordDetails($candidates[0]);
    }

    public function requestAllowedDuringLock(Request $request, array $item): bool
    {
        if ($request->routeIs(
            'admin.auth.logout',
            'admin.ai.improvise-text',
            'admin.dashboard.phone-lookup',
            'admin.dashboard.phone-suggest',
            'admin.followup-lock.pending',
            'admin.followup-lock.modal',
            'admin.followup-lock.snooze',
            'admin.followup-lock.resume',
            'admin.followup-lock.call-log',
            'admin.calls.wrap-up',
            'admin.calls.wrap-up.show',
            'admin.calls.wrap-up.store',
            'admin.calls.wrap-up.pending',
            'admin.calls.wrap-up.modal',
            'admin.calls.wrap-up.followup-state',
            'admin.calls.wrap-up.snooze',
            'admin.calls.wrap-up.resume',
            'admin.callback-lock.pending',
            'admin.callback-lock.modal',
            'admin.callback-lock.snooze',
            'admin.callback-lock.resume',
            'admin.staff-presence.heartbeat',
        )) {
            return true;
        }

        if (($item['kind'] ?? '') === 'lead') {
            $leadId = (int) ($item['id'] ?? 0);
            if ($leadId > 0 && $request->routeIs('admin.lead.*')) {
                $routeLead = $request->route('lead') ?? $request->route('id') ?? $request->route('leadId');
                if ($routeLead === null) {
                    return $request->routeIs('admin.lead.followups.store');
                }
                $routeLeadId = is_object($routeLead) ? (int) ($routeLead->id ?? 0) : (int) $routeLead;

                return $routeLeadId === $leadId;
            }
        }

        if (($item['kind'] ?? '') === 'booking') {
            $bookingId = (string) ($item['id'] ?? '');
            if ($bookingId === '') {
                return false;
            }
            if ($request->routeIs(
                'admin.booking.followup.store',
                'admin.booking.call-logs.store',
                'admin.booking.call-logs.update',
                'admin.booking.call-logs.whatsapp-draft',
                'admin.booking.call-logs.whatsapp-templates'
            )) {
                $routeBooking = $request->route('id') ?? $request->route('booking');
                if ($routeBooking === null) {
                    return $request->routeIs('admin.booking.call-logs.whatsapp-templates');
                }
                $routeBookingId = is_object($routeBooking) ? (string) ($routeBooking->id ?? '') : (string) $routeBooking;

                return $routeBookingId === $bookingId;
            }

            return app(CallWrapupService::class)->bookingCloseAllowed($request, $bookingId);
        }

        return false;
    }

    public function snoozeLockFor(User $user, string $key): int
    {
        $record = $this->lockSnoozeRecord($user, $key);
        if ($record['count'] >= self::LOCK_SNOOZE_LIMIT) {
            return 0;
        }

        Cache::put($this->lockSnoozeKey($user, $key), [
            'until' => now()->addMinutes(self::LOCK_SNOOZE_MINUTES)->getTimestamp(),
            'count' => $record['count'] + 1,
            'open' => false,
        ], now()->addHours(12));

        return self::LOCK_SNOOZE_MINUTES * 60;
    }

    public function openLockSnoozeFor(User $user, string $key): void
    {
        $record = $this->lockSnoozeRecord($user, $key);
        Cache::put($this->lockSnoozeKey($user, $key), [
            'until' => $record['until'],
            'count' => $record['count'],
            'open' => true,
        ], now()->addHours(12));
    }

    public function lockSnoozeRemainingFor(User $user, string $key): int
    {
        $record = $this->lockSnoozeRecord($user, $key);
        if ($record['until'] <= now()->getTimestamp()) {
            return 0;
        }

        return $record['until'] - now()->getTimestamp();
    }

    public function lockSnoozeCountFor(User $user, string $key): int
    {
        return $this->lockSnoozeRecord($user, $key)['count'];
    }

    public function canSnoozeLockFor(User $user, string $key): bool
    {
        return $this->lockSnoozeCountFor($user, $key) < self::LOCK_SNOOZE_LIMIT;
    }

    /**
     * @return array{until: int, remaining: int, count: int, key: string}|null
     */
    public function lockSnoozeStateFor(User $user): ?array
    {
        $item = $this->oldestOverdueFor($user);
        if (! $item) {
            return null;
        }
        $remaining = $this->lockSnoozeRemainingFor($user, $item['key']);
        if ($remaining <= 0 || ! $this->lockSnoozeIsHiddenFor($user, $item['key'])) {
            return null;
        }

        return [
            'key' => $item['key'],
            'until' => now()->getTimestamp() + $remaining,
            'remaining' => $remaining,
            'count' => $this->lockSnoozeCountFor($user, $item['key']),
            'title' => $item['title'],
        ];
    }

    private function lockSnoozeIsHiddenFor(User $user, string $key): bool
    {
        $record = $this->lockSnoozeRecord($user, $key);

        return $record['until'] > now()->getTimestamp() && ! $record['open'];
    }

    /**
     * @return array{until: int, count: int, open: bool}
     */
    private function lockSnoozeRecord(User $user, string $key): array
    {
        $raw = Cache::get($this->lockSnoozeKey($user, $key));
        if (! is_array($raw)) {
            return ['until' => 0, 'count' => 0, 'open' => false];
        }

        return [
            'until' => (int) ($raw['until'] ?? 0),
            'count' => max(0, (int) ($raw['count'] ?? 0)),
            'open' => (bool) ($raw['open'] ?? false),
        ];
    }

    private function lockSnoozeKey(User $user, string $key): string
    {
        return 'followup.lock-snooze.'.(string) $user->id.'.'.$key;
    }

    private function userOwnsUnassignedQueue(User $user): bool
    {
        if ((string) ($user->user_type ?? '') === 'super-admin') {
            return true;
        }

        return function_exists('is_team_lead') && is_team_lead($user);
    }

    /**
     * @return array{name: string, phone: string}
     */
    public function bookingContact(Booking $booking, string $party): array
    {
        if ($party === 'provider') {
            $provider = $booking->provider;
            $name = trim((string) ($provider?->company_name ?: $provider?->contact_person_name ?: translate('Provider')));
            $phone = trim((string) ($provider?->contact_person_phone ?: $provider?->company_phone ?: ''));

            return ['name' => $name !== '' ? $name : translate('Provider'), 'phone' => $phone];
        }

        $name = trim((string) ($booking->customer?->first_name.' '.$booking->customer?->last_name));
        $phone = function_exists('booking_display_customer_phone')
            ? trim((string) booking_display_customer_phone($booking, $booking->service_address))
            : trim((string) ($booking->customer?->phone ?: ''));

        return ['name' => $name !== '' ? $name : translate('Customer'), 'phone' => $phone];
    }

    public function leadLastFollowupReason(Lead $lead): string
    {
        $reason = trim((string) ($lead->next_followup_reason ?: ''));
        if ($reason !== '') {
            return $reason;
        }

        $last = LeadFollowup::query()
            ->where('lead_id', $lead->id)
            ->orderByDesc('followup_at')
            ->orderByDesc('id')
            ->first();

        return trim((string) ($last?->next_followup_reason ?: $last?->remarks ?: ''));
    }

    public function bookingLastFollowupReason(BookingFollowup $followup): string
    {
        $reason = trim((string) ($followup->reason ?: $followup->remarks ?: ''));
        if ($reason !== '') {
            return $reason;
        }

        $last = BookingFollowup::query()
            ->where('booking_id', $followup->booking_id)
            ->where('for', $followup->for ?: 'customer')
            ->where('id', '!=', $followup->id)
            ->orderByDesc('followup_at')
            ->orderByDesc('id')
            ->first();

        return trim((string) ($last?->reason ?: $last?->remarks ?: ''));
    }

    public function leadHasCallSince(Lead $lead, Carbon $due): bool
    {
        $party = $lead->lead_type === Lead::TYPE_PROVIDER ? 'provider' : 'customer';

        if (\Illuminate\Support\Facades\Schema::hasTable('superfone_calls')) {
            $called = SuperfoneCall::query()
                ->where('lead_id', $lead->id)
                ->where(function ($query) use ($due) {
                    $query->where('ended_at', '>=', $due)
                        ->orWhere('started_at', '>=', $due);
                })
                ->where(function ($query) use ($party) {
                    if ($party === 'provider') {
                        $query->where('called_party_type', LeadFollowup::CALLED_PARTY_PROVIDER)
                            ->orWhereNotNull('provider_id');
                    } else {
                        $query->where(function ($inner) {
                            $inner->whereNull('called_party_type')
                                ->orWhere('called_party_type', LeadFollowup::CALLED_PARTY_CUSTOMER);
                        })->whereNull('provider_id');
                    }
                })
                ->exists();
            if ($called) {
                return true;
            }
        }

        return LeadFollowup::query()
            ->where('lead_id', $lead->id)
            ->where('contact_channel', LeadFollowup::CHANNEL_CALL)
            ->where('followup_status', LeadFollowup::STATUS_TAKEN)
            ->where('followup_at', '>=', $due)
            ->where(function ($query) use ($party) {
                if ($party === 'provider') {
                    $query->where('called_party_type', LeadFollowup::CALLED_PARTY_PROVIDER);
                } else {
                    $query->where(function ($inner) {
                        $inner->whereNull('called_party_type')
                            ->orWhere('called_party_type', LeadFollowup::CALLED_PARTY_CUSTOMER);
                    });
                }
            })
            ->exists();
    }

    public function bookingHasCallSince(Booking $booking, string $party, Carbon $due): bool
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('superfone_calls')) {
            $called = SuperfoneCall::query()
                ->where('booking_id', $booking->id)
                ->where(function ($query) use ($due) {
                    $query->where('ended_at', '>=', $due)
                        ->orWhere('started_at', '>=', $due);
                })
                ->where(function ($query) use ($party) {
                    if ($party === 'provider') {
                        $query->where('called_party_type', BookingFollowup::CALLED_PARTY_PROVIDER)
                            ->orWhereNotNull('provider_id');
                    } else {
                        $query->where(function ($inner) {
                            $inner->whereNull('called_party_type')
                                ->orWhere('called_party_type', BookingFollowup::CALLED_PARTY_CUSTOMER);
                        })->whereNull('provider_id');
                    }
                })
                ->exists();
            if ($called) {
                return true;
            }
        }

        return BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('for', $party)
            ->where('contact_channel', BookingFollowup::CHANNEL_CALL)
            ->where('status', 'completed')
            ->where('followup_at', '>=', $due)
            ->exists();
    }

    public function takenContactError(string $channel, bool $hasCall, bool $hasProof): ?string
    {
        if ($channel === '') {
            return translate('Choose_call_or_whatsapp');
        }
        if ($channel === 'whatsapp' && ! $hasProof) {
            return translate('WhatsApp_follow_up_needs_proof');
        }
        if ($channel !== 'whatsapp' && ! $hasCall) {
            return translate('Call_the_contact_before_marking_taken');
        }

        return null;
    }

    /**
     * @return array<string, string>|string
     */
    public function storeWhatsappProof($file, string $folder): array|string
    {
        if (! $file) {
            return translate('WhatsApp_follow_up_needs_proof');
        }

        $mime = (string) $file->getMimeType();
        $allowed = str_starts_with($mime, 'image/') || $mime === 'application/pdf';
        if (! $allowed) {
            return translate('Upload_whatsapp_screenshot_proof');
        }

        $extension = $file->getClientOriginalExtension() ?: (str_starts_with($mime, 'image/') ? 'jpg' : 'pdf');
        $storedName = file_uploader($folder, $extension, $file);
        if ($storedName === 'def.png') {
            return translate('WhatsApp_follow_up_needs_proof');
        }

        return [
            'recording_path' => $storedName,
            'recording_disk' => getDisk(),
            'recording_mime' => $mime,
            'recording_original_name' => $file->getClientOriginalName(),
        ];
    }

    public function defaultCalledFromNumber(?User $user = null): string
    {
        $presets = ManualCallLogWrapupService::calledFromNumberPresets($user ?? auth()->user());

        return trim((string) ($presets[0]['number'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function callLogDefaults(array $item, ?User $user = null): array
    {
        $partyType = (string) ($item['called_party_type'] ?? 'customer');
        $defaults = [
            'call_medium' => ManualCallLogWrapupService::SOURCE_DIRECT,
            'call_direction' => ManualCallLogWrapupService::DIRECTION_OUTBOUND,
            'call_format' => ManualCallLogWrapupService::FORMAT_SINGLE,
            'called_from_number' => $this->defaultCalledFromNumber($user),
            'called_at' => now()->format('Y-m-d H:i:s'),
            'called_party_type' => $partyType,
            'whatsapp_mode' => 'skip',
            'whatsapp_skip_category' => 'Other',
            'whatsapp_skip_details' => 'Logged from overdue follow-up',
            'followup_lock' => '1',
            'call_log_form' => '1',
        ];

        if ($partyType === 'provider' && trim((string) ($item['called_provider_id'] ?? '')) !== '') {
            $defaults['called_provider_id'] = (string) $item['called_provider_id'];
        }
        if ($partyType === 'other') {
            $defaults['called_name'] = (string) ($item['called_name'] ?? $item['contact_name'] ?? $item['title'] ?? 'Contact');
            $defaults['called_number'] = (string) ($item['called_number'] ?? $item['contact_phone'] ?? '');
        }

        return $defaults;
    }

    /**
     * @return array<string, string>
     */
    private function callLogPartyPayload(string $party, string $name, string $phone, ?string $providerId): array
    {
        if ($party === 'provider' && trim((string) $providerId) !== '') {
            return [
                'called_party_type' => 'provider',
                'called_provider_id' => (string) $providerId,
                'called_name' => $name,
                'called_number' => $phone,
                'called_from_number' => $this->defaultCalledFromNumber(),
            ];
        }

        if ($party === 'provider') {
            return [
                'called_party_type' => 'other',
                'called_provider_id' => '',
                'called_name' => $name !== '' ? $name : translate('Provider'),
                'called_number' => $phone,
                'called_from_number' => $this->defaultCalledFromNumber(),
            ];
        }

        return [
            'called_party_type' => 'customer',
            'called_provider_id' => '',
            'called_name' => $name,
            'called_number' => $phone,
            'called_from_number' => $this->defaultCalledFromNumber(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactPayload(string $party, string $name, string $phone, bool $hasCall): array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        return [
            'party_label' => $party === 'provider' ? translate('Provider') : translate('Customer'),
            'contact_name' => $name,
            'contact_phone' => $phone,
            'tel_href' => $phone !== '' ? 'tel:'.preg_replace('/\s+/', '', $phone) : '',
            'whatsapp_href' => $digits !== '' ? 'https://wa.me/'.$digits : '',
            'has_call_since_due' => $hasCall,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function withRecordDetails(array $item): array
    {
        if (($item['kind'] ?? '') === 'booking') {
            $booking = Booking::query()
                ->with(['assignee', 'category', 'subCategory', 'zone', 'area', 'customer', 'provider', 'service_address'])
                ->find($item['id'] ?? null);

            return array_merge($item, $booking ? $this->bookingDetailsPayload($booking) : $this->emptyDetailsPayload());
        }

        $lead = Lead::query()->with('source')->find($item['id'] ?? null);

        return array_merge($item, $lead ? $this->leadDetailsPayload($lead) : $this->emptyDetailsPayload());
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDetailsPayload(): array
    {
        return [
            'assigned_to_name' => translate('Unassigned'),
            'created_by_name' => '—',
            'created_by_origin' => '',
            'record_status' => '—',
            'record_type' => '—',
            'temperature' => '',
            'source_name' => '—',
            'service_label' => '—',
            'location_label' => '—',
            'received_label' => '—',
            'detail_rows' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadDetailsPayload(Lead $lead): array
    {
        $history = LeadTypeHistory::currentFor((int) $lead->id, (string) $lead->lead_type);
        $data = is_array($history?->data) ? $history->data : [];
        $typeLabel = Lead::leadTypes()[$lead->lead_type] ?? (string) $lead->lead_type;
        $status = $this->leadStatusLabel($lead, $data);
        $temperature = in_array($lead->lead_type, [Lead::TYPE_CUSTOMER, Lead::TYPE_PROVIDER], true)
            ? Lead::leadTemperatureShortLabel($lead->lead_temperature ?: Lead::TEMPERATURE_WARM)
            : '';
        $service = $this->leadServiceLabel($lead, $data);
        $location = $this->leadLocationLabel($lead, $data);
        $created = LeadCreatedByDisplay::forLead($lead);
        $createdName = trim((string) ($created['name'] ?? '')) ?: '—';
        $createdOrigin = trim((string) ($created['origin_label'] ?? ''));
        $received = $lead->date_time_of_lead_received
            ? $lead->date_time_of_lead_received->format('d M Y, h:i A')
            : '—';
        $source = trim((string) ($lead->source?->name ?? '')) ?: '—';
        $assigned = $this->userDisplayName(Lead::assigneeIsHuman($lead->handled_by) ? (string) $lead->handled_by : null);

        $rows = [
            ['label' => translate('Source'), 'value' => $source],
            ['label' => translate('Service'), 'value' => $service],
            ['label' => translate('Location'), 'value' => $location],
            ['label' => translate('Created_By'), 'value' => $createdOrigin !== '' ? $createdName.' · '.$createdOrigin : $createdName],
            ['label' => translate('Recieved_On'), 'value' => $received],
        ];
        $this->pushDetailRow($rows, translate('Details'), $this->leadNotesLabel($lead, $data));
        $this->pushDetailRow($rows, translate('Estimated_Date_Time_of_Service'), $this->leadEstimatedLabel($data));

        return [
            'assigned_to_name' => $assigned,
            'created_by_name' => $createdName,
            'created_by_origin' => $createdOrigin,
            'record_status' => $status,
            'record_type' => $typeLabel,
            'temperature' => $temperature,
            'source_name' => $source,
            'service_label' => $service,
            'location_label' => $location,
            'received_label' => $received,
            'detail_rows' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingDetailsPayload(Booking $booking): array
    {
        $assigned = $booking->assignee
            ? (trim(($booking->assignee->first_name ?? '').' '.($booking->assignee->last_name ?? '')) ?: (string) ($booking->assignee->email ?: translate('Unassigned')))
            : translate('Unassigned');
        $status = ucwords(str_replace('_', ' ', (string) ($booking->booking_status ?: '—')));
        $category = trim((string) ($booking->category?->name ?? ''));
        $subCategory = trim((string) ($booking->subCategory?->name ?? ''));
        $service = trim($category.($category !== '' && $subCategory !== '' ? ' · ' : '').$subCategory) ?: '—';
        $zone = trim((string) ($booking->zone?->name ?? ''));
        $area = trim((string) ($booking->area?->name ?? ''));
        $address = trim((string) ($booking->service_address?->address ?? ''));
        $location = trim($zone.($zone !== '' && $area !== '' ? ' · ' : '').$area);
        if ($location === '') {
            $location = $address !== '' ? $address : '—';
        }
        $customer = trim((string) (($booking->customer->first_name ?? '').' '.($booking->customer->last_name ?? ''))) ?: '—';
        $provider = trim((string) ($booking->provider?->company_name ?? '')) ?: '—';
        $received = $booking->created_at ? $booking->created_at->format('d M Y, h:i A') : '—';
        $schedule = $booking->service_schedule ? Carbon::parse($booking->service_schedule)->format('d M Y, h:i A') : '—';

        return [
            'assigned_to_name' => $assigned,
            'created_by_name' => '—',
            'created_by_origin' => '',
            'record_status' => $status,
            'record_type' => translate('Booking'),
            'temperature' => '',
            'source_name' => '—',
            'service_label' => $service,
            'location_label' => $location,
            'received_label' => $received,
            'detail_rows' => [
                ['label' => translate('Booking_Status'), 'value' => $status],
                ['label' => translate('Customer'), 'value' => $customer],
                ['label' => translate('Provider'), 'value' => $provider],
                ['label' => translate('Service'), 'value' => $service],
                ['label' => translate('Location'), 'value' => $location],
                ['label' => translate('Schedule'), 'value' => $schedule],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function leadStatusLabel(Lead $lead, array $data): string
    {
        if ($lead->lead_type === Lead::TYPE_CUSTOMER && ! empty($data['customer_lead_status_id'])) {
            $status = CustomerLeadStatus::query()->find($data['customer_lead_status_id']);
            if ($status?->name) {
                return (string) $status->name;
            }
        }
        if ($lead->lead_type === Lead::TYPE_PROVIDER && ! empty($data['provider_lead_status_id'])) {
            $status = ProviderLeadStatus::query()->find($data['provider_lead_status_id']);
            if ($status?->name) {
                return (string) $status->name;
            }
        }

        return $this->leadOpenStatus->isLeadOpen($lead) ? translate('Open') : translate('Closed');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function leadServiceLabel(Lead $lead, array $data): string
    {
        if ($lead->lead_type === Lead::TYPE_PROVIDER) {
            $category = ! empty($data['provider_service_category']) ? Category::withoutGlobalScopes()->find($data['provider_service_category']) : null;
            $subCategory = ! empty($data['provider_service_subcategory']) ? Category::withoutGlobalScopes()->find($data['provider_service_subcategory']) : null;
            $parts = array_filter([
                trim((string) ($category?->name ?? '')),
                trim((string) ($subCategory?->name ?? '')),
            ]);

            return $parts !== [] ? implode(' · ', $parts) : '—';
        }

        $category = ! empty($data['service_category']) ? Category::withoutGlobalScopes()->find($data['service_category']) : null;
        $subCategory = ! empty($data['service_subcategory']) ? Category::withoutGlobalScopes()->find($data['service_subcategory']) : null;
        $service = ! empty($data['service_name']) ? Service::withoutGlobalScopes()->find($data['service_name']) : null;
        $parts = array_filter([
            trim((string) ($category?->name ?? '')),
            trim((string) ($subCategory?->name ?? '')),
            trim((string) ($service?->name ?? '')),
        ]);

        return $parts !== [] ? implode(' · ', $parts) : '—';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function leadLocationLabel(Lead $lead, array $data): string
    {
        $zoneIds = [];
        if (! empty($data['zone_ids']) && is_array($data['zone_ids'])) {
            $zoneIds = array_values(array_filter(array_map('strval', $data['zone_ids'])));
        } elseif (! empty($data['zone_id'])) {
            $zoneIds = [(string) $data['zone_id']];
        }
        $zoneNames = [];
        foreach ($zoneIds as $zoneId) {
            $name = trim((string) (Zone::withoutGlobalScopes()->find($zoneId)?->name ?? ''));
            if ($name !== '') {
                $zoneNames[] = $name;
            }
        }
        $area = ! empty($data['area_id']) ? CustomerLeadArea::query()->find($data['area_id']) : null;
        $parts = array_filter([
            $zoneNames !== [] ? implode(', ', $zoneNames) : '',
            trim((string) ($area?->name ?? '')),
            trim((string) ($data['district_id'] ?? '')) !== '' ? trim((string) (\Modules\LeadManagement\Entities\District::query()->find($data['district_id'])?->name ?? '')) : '',
        ]);

        return $parts !== [] ? implode(' · ', $parts) : '—';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function leadNotesLabel(Lead $lead, array $data): string
    {
        $keys = match ($lead->lead_type) {
            Lead::TYPE_PROVIDER => ['provider_service_details', 'provider_hold_remarks', 'provider_cancellation_remarks'],
            Lead::TYPE_INVALID => ['invalid_remarks'],
            Lead::TYPE_FUTURE_CUSTOMER => ['future_customer_remarks'],
            Lead::TYPE_FUTURE_PROVIDER => ['future_provider_remarks'],
            default => ['service_description', 'hold_remarks', 'cancellation_remarks'],
        };
        foreach ($keys as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value !== '' && $value !== '—') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function leadEstimatedLabel(array $data): string
    {
        $raw = trim((string) ($data['estimated_service_at'] ?? ''));
        if ($raw === '') {
            return '';
        }
        try {
            return Carbon::parse($raw)->format('d M Y, h:i A');
        } catch (\Throwable) {
            return $raw;
        }
    }

    /**
     * @param  list<array{label: string, value: string}>  $rows
     */
    private function pushDetailRow(array &$rows, string $label, string $value): void
    {
        $value = trim($value);
        if ($value === '' || $value === '—') {
            return;
        }
        $rows[] = ['label' => $label, 'value' => $value];
    }

    private function userDisplayName(?string $userId): string
    {
        if (! $userId) {
            return translate('Unassigned');
        }
        $user = User::query()->find($userId);
        if (! $user) {
            return translate('Unassigned');
        }
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return $name !== '' ? $name : (string) ($user->email ?: translate('Unassigned'));
    }
}
