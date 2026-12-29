<?php

namespace Modules\AdminModule\Services\AiManager;

use App\Support\ProviderPhone;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminModule\Services\LeadDataQualityScoreService;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\CustomerLeadStatus;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadComment;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Entities\LeadTypeHistory;
use Modules\LeadManagement\Entities\PartyAlternatePhone;
use Modules\LeadManagement\Entities\ProviderLeadStatus;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\ProviderManagement\Services\BookingAdminFeedbackService;

class AiManagerCatalogRules
{
    private const ACTIVE_BOOKINGS = ['pending', 'accepted', 'ongoing', 'on_hold'];

    private ?string $onlyEntityType = null;

    private ?string $onlyEntityId = null;

    public function __construct(
        private readonly LeadOpenStatusService $openLeads,
        private readonly LeadDataQualityScoreService $quality,
        private readonly BookingAdminFeedbackService $feedback,
    ) {}

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    public function detect(string $ruleKey, array $rule, ?string $onlyEntityType = null, ?string $onlyEntityId = null): array
    {
        $this->onlyEntityType = $onlyEntityType;
        $this->onlyEntityId = $onlyEntityId;

        try {
            return $this->detectRule($ruleKey, $rule);
        } finally {
            $this->onlyEntityType = null;
            $this->onlyEntityId = null;
        }
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function detectRule(string $ruleKey, array $rule): array
    {
        return match ($ruleKey) {
            'lead.reschedule_loop' => $this->leadRescheduleLoop($ruleKey, $rule),
            'lead.stuck_unknown' => $this->leadStuckUnknown($ruleKey, $rule),
            'lead.provider_missing_fields' => $this->providerLeadsMissingFields($ruleKey, $rule),
            'lead.closed_without_reason' => $this->leadsClosedWithoutReason($ruleKey, $rule),
            'lead.open_but_has_booking' => $this->leadsOpenButHasBooking($ruleKey, $rule),
            'lead.hunting_stale' => $this->leadsHuntingStale($ruleKey, $rule),
            'lead.customer_not_hunting' => $this->leadsCustomerNotHunting($ruleKey, $rule),
            'lead.provider_already_exists' => $this->providerLeadsAlreadyExist($ruleKey, $rule),
            'lead.provider_completed_no_provider' => $this->providerLeadsCompletedWithoutAccount($ruleKey, $rule),
            'lead.low_quality_closed' => $this->leadsLowQualityClosed($ruleKey, $rule),
            'booking.unassigned' => $this->bookingsUnassigned($ruleKey, $rule),
            'booking.no_provider_near_schedule' => $this->bookingsNoProvider($ruleKey, $rule),
            'booking.no_followup_scheduled' => $this->bookingsNoFollowup($ruleKey, $rule),
            'booking.ongoing_too_long' => $this->bookingsOngoingTooLong($ruleKey, $rule),
            'booking.pending_cancellation_stale' => $this->bookingsPendingCancellation($ruleKey, $rule),
            'booking.verification_pending' => $this->bookingsVerificationPending($ruleKey, $rule),
            'booking.offline_payment_pending' => $this->bookingsOfflinePayment($ruleKey, $rule),
            'booking.completed_unpaid' => $this->bookingsCompletedUnpaid($ruleKey, $rule),
            'booking.feedback_missing' => $this->bookingsFeedbackMissing($ruleKey, $rule),
            'booking.missing_fields' => $this->bookingsMissingFields($ruleKey, $rule),
            'booking.reopen_unresolved' => $this->bookingsReopenUnresolved($ruleKey, $rule),
            'call.answered_no_notes' => $this->callsAnsweredNoNotes($ruleKey, $rule),
            'whatsapp.human_waiting' => $this->whatsappHumanWaiting($ruleKey, $rule),
            'whatsapp.unread_inbound' => $this->whatsappUnread($ruleKey, $rule),
            'intake.web_provider_request_stale' => $this->webProviderRequests($ruleKey, $rule),
            'intake.app_custom_request_stale' => $this->appCustomRequests($ruleKey, $rule),
            'task.overdue' => $this->tasksOverdue($ruleKey, $rule),
            'task.no_assignee' => $this->tasksNoAssignee($ruleKey, $rule),
            'task.no_due_date' => $this->tasksNoDueDate($ruleKey, $rule),
            'provider.change_request_pending' => $this->providerChangeRequests($ruleKey, $rule),
            'provider.withdraw_pending' => $this->providerWithdrawals($ruleKey, $rule),
            'customer.duplicate_phone' => $this->customerDuplicatePhones($ruleKey, $rule),
            'customer.phone_format' => $this->customerPhoneFormat($ruleKey, $rule),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadRescheduleLoop(string $key, array $rule): array
    {
        $need = max(1, (int) ($rule['count'] ?? 3));
        $drafts = [];
        foreach ($this->openLeadQuery()->limit(300)->get() as $lead) {
            $reschedules = DB::table('lead_followups')->where('lead_id', $lead->id)->where('followup_status', 'rescheduled')->count();
            $taken = DB::table('lead_followups')->where('lead_id', $lead->id)->where('followup_status', 'taken')->exists();
            if ($reschedules < $need || $taken) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, $reschedules.' reschedules and no taken follow-up.', 'add_followup');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadStuckUnknown(string $key, array $rule): array
    {
        $drafts = [];
        $leadQuery = Lead::query()->whereNull('deleted_at')->where('lead_type', 'unknown')
            ->where(function ($q) {
                $q->whereExists(fn ($s) => $s->selectRaw('1')->from('lead_followups')->whereColumn('lead_followups.lead_id', 'leads.id')->where('followup_status', 'taken'))
                    ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('superfone_calls')->whereColumn('superfone_calls.lead_id', 'leads.id')->where('outcome', 'answered'));
            });
        if (Schema::hasColumn('leads', 'non_responsive_at')) {
            $leadQuery->whereNull('non_responsive_at');
        }
        $this->constrainEntity($leadQuery, 'lead');
        $leads = $leadQuery
            ->limit(200)
            ->get();
        foreach ($leads as $lead) {
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This lead is still unknown after a taken follow-up or answered call.', 'lead_type');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providerLeadsMissingFields(string $key, array $rule): array
    {
        $fields = $this->fieldList($rule, ['district_id', 'zone_ids', 'provider_service_category']);
        $labels = ['district_id' => 'district', 'zone_ids' => 'zones', 'provider_service_category' => 'service category'];
        $drafts = [];
        foreach ($this->openLeadQuery()->where('lead_type', 'provider')->limit(300)->get() as $lead) {
            $data = $this->historyData($lead->id, 'provider');
            $missing = [];
            foreach ($fields as $column) {
                if ($this->blank($data[$column] ?? null)) {
                    $missing[] = $labels[$column] ?? $column;
                }
            }
            if ($missing === []) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'Missing: '.implode(', ', $missing).'.', $fields[0] ?? 'district_id');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsClosedWithoutReason(string $key, array $rule): array
    {
        $drafts = [];
        $leadQuery = Lead::query()->whereNull('deleted_at')
            ->whereIn('lead_type', ['invalid', 'future_customer', 'future_provider', 'customer', 'provider']);
        $this->constrainEntity($leadQuery, 'lead');
        $leads = $leadQuery
            ->limit(400)
            ->get();
        foreach ($leads as $lead) {
            $closedType = in_array($lead->lead_type, ['invalid', 'future_customer', 'future_provider'], true);
            $cancelled = false;
            if (! $closedType && in_array($lead->lead_type, ['customer', 'provider'], true)) {
                $data = $this->historyData($lead->id, (string) $lead->lead_type);
                $statusId = (int) ($data[$lead->lead_type === 'provider' ? 'provider_lead_status_id' : 'customer_lead_status_id'] ?? 0);
                $base = $this->statusBase((string) $lead->lead_type, $statusId);
                $cancelled = in_array($base, ['cancel', 'cancelled', 'canceled'], true);
            }
            if (! $closedType && ! $cancelled) {
                continue;
            }
            if (trim((string) $lead->remarks) !== '') {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This closed lead has no remarks or closing reason.', 'remarks');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsOpenButHasBooking(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openLeadQuery()->where('lead_type', 'customer')->limit(300)->get() as $lead) {
            $hasBooking = Booking::query()->where('lead_id', $lead->id)->whereIn('booking_status', self::ACTIVE_BOOKINGS)->exists();
            if (! $hasBooking) {
                continue;
            }
            $data = $this->historyData($lead->id, 'customer');
            $base = $this->statusBase('customer', (int) ($data['customer_lead_status_id'] ?? 0));
            $pending = $base === '' || $base === 'pending';
            $hunting = ($lead->hunting_status ?? '') === Lead::HUNTING_PUBLISHED;
            if (! $pending && ! $hunting) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'An active booking exists, but the lead is still pending or hunting is published.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsHuntingStale(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 48));
        $drafts = [];
        $leadQuery = Lead::query()->whereNull('deleted_at')
            ->where('hunting_status', Lead::HUNTING_PUBLISHED)
            ->where('hunting_started_at', '<', now()->subHours($hours));
        $this->constrainEntity($leadQuery, 'lead');
        $leads = $leadQuery
            ->limit(200)
            ->get();
        foreach ($leads as $lead) {
            $interested = Schema::hasTable('lead_hunting_interests')
                && DB::table('lead_hunting_interests')->where('lead_id', $lead->id)->exists();
            if ($interested) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'Hunting has been published for more than '.$hours.' hours with no interest.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsCustomerNotHunting(string $key, array $rule): array
    {
        if (! Schema::hasTable('leads') || ! Schema::hasColumn('leads', 'hunting_status')) {
            return [];
        }

        $hours = max(1, (int) ($rule['hours'] ?? 1));
        $cutoff = now()->subHours($hours);
        $huntingBoard = app(\Modules\LeadManagement\Services\LeadHuntingBoardService::class);
        $drafts = [];

        $leads = $this->openLeadQuery()
            ->where('lead_type', Lead::TYPE_CUSTOMER)
            ->where(function ($q) {
                $q->whereNull('hunting_status')
                    ->orWhere('hunting_status', '')
                    ->orWhere('hunting_status', Lead::HUNTING_OFF);
            })
            ->where('updated_at', '<', $cutoff)
            ->limit(300)
            ->get();

        foreach ($leads as $lead) {
            $data = $this->historyData($lead->id, 'customer');
            if (! $huntingBoard->isHuntReady($data)) {
                continue;
            }
            if (! $this->blank($data['temporary_provider_id'] ?? null) || ! $this->blank($data['booking_id'] ?? null)) {
                continue;
            }
            if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'lead_id')) {
                $bookingQuery = DB::table('bookings')
                    ->where('lead_id', $lead->id)
                    ->whereIn('booking_status', self::ACTIVE_BOOKINGS);
                if (Schema::hasColumn('bookings', 'deleted_at')) {
                    $bookingQuery->whereNull('deleted_at');
                }
                if ($bookingQuery->exists()) {
                    continue;
                }
            }
            try {
                $scheduledAt = Carbon::parse((string) ($data['estimated_service_at'] ?? ''));
                if ($scheduledAt->lt(now()->subHour())) {
                    continue;
                }
            } catch (\Throwable) {
                continue;
            }

            $drafts[] = $this->leadDraft(
                $key,
                $rule,
                $lead,
                'All job details are complete, but provider hunting is still off after '.$hours.'h with no booking.',
                'start_hunting'
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providerLeadsAlreadyExist(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openLeadQuery()->where('lead_type', 'provider')->limit(300)->get() as $lead) {
            $last10 = ProviderPhone::last10((string) $lead->phone_number);
            if ($last10 === null) {
                continue;
            }
            $exists = DB::table('providers')->whereNull('deleted_at')->where('is_approved', 1)->where('contact_phone_digits', $last10)->exists();
            if (! $exists) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'This phone already belongs to an approved provider.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providerLeadsCompletedWithoutAccount(string $key, array $rule): array
    {
        $statusIds = $this->statusIds('provider', ['completed']);
        if ($statusIds === []) {
            return [];
        }
        $drafts = [];
        $providerPhones = $this->providerAccountPhones();
        $completedProviderLeads = Lead::query()->whereNull('deleted_at')->where('lead_type', 'provider');
        $this->constrainEntity($completedProviderLeads, 'lead');
        foreach ($completedProviderLeads->limit(400)->get() as $lead) {
            $data = $this->historyData($lead->id, 'provider');
            if (! in_array((int) ($data['provider_lead_status_id'] ?? 0), $statusIds, true)) {
                continue;
            }
            if ($this->leadPhoneMatchesProviderAccount($lead, $providerPhones)) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'The provider lead is completed, but no provider account matches this phone.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function leadsLowQualityClosed(string $key, array $rule): array
    {
        $min = max(1, (int) ($rule['score'] ?? 60));
        $customerStatuses = CustomerLeadStatus::query()->get()->keyBy('id');
        $providerStatuses = ProviderLeadStatus::query()->get()->keyBy('id');
        $drafts = [];
        $qualityLeads = Lead::query()->whereNull('deleted_at')->orderByDesc('updated_at');
        $this->constrainEntity($qualityLeads, 'lead');
        $leads = $qualityLeads->limit(200)->get();
        foreach ($leads as $lead) {
            $histories = LeadTypeHistory::query()->where('lead_id', $lead->id)->orderByDesc('id')->get();
            if ($this->openLeads->isLeadOpenByTypeHistory($lead, $histories->first(), $customerStatuses, $providerStatuses)) {
                continue;
            }
            $calls = LeadFollowup::query()->where('lead_id', $lead->id)->get();
            $comments = Schema::hasTable('lead_comments')
                ? LeadComment::query()->where('lead_id', $lead->id)->get()
                : collect();
            $scored = $this->quality->scoreLead($lead, $histories, $calls, $comments, $customerStatuses, $providerStatuses);
            if ((int) ($scored['score'] ?? 100) >= $min) {
                continue;
            }
            $drafts[] = $this->leadDraft($key, $rule, $lead, 'Closed with a data-quality score of '.(int) $scored['score'].', below '.$min.'.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsUnassigned(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->activeBookings()->where(fn ($q) => $q->whereNull('assignee_id')->orWhere('assignee_id', ''))->limit(200)->get() as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' has no assignee.', 'assignee_id');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsNoProvider(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 24));
        $drafts = [];
        $bookings = $this->activeBookings()
            ->where(fn ($q) => $q->whereNull('provider_id')->orWhere('provider_id', ''))
            ->whereNotNull('service_schedule')
            ->where('service_schedule', '<=', now()->addHours($hours))
            ->limit(200)
            ->get();
        foreach ($bookings as $booking) {
            $past = $booking->service_schedule && Carbon::parse($booking->service_schedule)->lt(now());
            $drafts[] = $this->bookingDraft(
                $key,
                $rule,
                $booking,
                ($booking->readable_id ?: 'Booking').' has no provider and the schedule is '.($past ? 'already past' : 'within '.$hours.' hours').'.',
                'provider_id',
                $past ? 'critical' : null,
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsNoFollowup(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->activeBookings()->limit(200)->get() as $booking) {
            $has = DB::table('booking_followups')->where('booking_id', $booking->id)->where('status', 'scheduled')->whereIn('for', ['customer', 'provider'])->exists();
            if ($has) {
                continue;
            }
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' has no scheduled customer or provider follow-up.', 'booking_followup');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsOngoingTooLong(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 48));
        $drafts = [];
        $ongoingQuery = Booking::query()->where('booking_status', 'ongoing')->where('service_schedule', '<', now()->subHours($hours));
        $this->constrainEntity($ongoingQuery, 'booking');
        foreach ($ongoingQuery->limit(200)->get() as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' has been ongoing more than '.$hours.' hours past the schedule.', 'booking_status');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsPendingCancellation(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 4));
        $drafts = [];
        $cancelQuery = Booking::query()->where('booking_status', 'pending_cancellation')->where('updated_at', '<', now()->subHours($hours));
        $this->constrainEntity($cancelQuery, 'booking');
        foreach ($cancelQuery->limit(200)->get() as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' has waited more than '.$hours.' hours for a cancellation decision.', 'booking_status');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsVerificationPending(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 2));
        $drafts = [];
        $verifyQuery = Booking::query()->where('is_verified', 0)->whereIn('booking_status', self::ACTIVE_BOOKINGS)->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($verifyQuery, 'booking');
        foreach ($verifyQuery->limit(200)->get() as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' is still unverified after '.$hours.' hours.', 'booking_status');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsOfflinePayment(string $key, array $rule): array
    {
        if (! Schema::hasTable('booking_offline_payments')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 4));
        $offlineQuery = DB::table('booking_offline_payments')
            ->join('bookings', 'bookings.id', '=', 'booking_offline_payments.booking_id')
            ->whereNull('bookings.deleted_at')
            ->where('booking_offline_payments.payment_status', 'pending')
            ->where('booking_offline_payments.created_at', '<', now()->subHours($hours));
        $this->constrainEntity($offlineQuery, 'booking', 'bookings.id');
        $rows = $offlineQuery
            ->limit(200)
            ->get(['booking_offline_payments.id', 'booking_offline_payments.booking_id', 'bookings.assignee_id', 'bookings.readable_id']);
        $drafts = [];
        foreach ($rows as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'booking',
                (string) $row->booking_id,
                $row->assignee_id ? (string) $row->assignee_id : null,
                (string) $rule['title'],
                ($row->readable_id ?: 'Booking').' has an offline payment waiting more than '.$hours.' hours.',
                $rule['steps'],
                route('admin.booking.details', $row->booking_id),
                'Visit booking',
                AiManagerFocus::forRule($key, 'offline_payment'),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsCompletedUnpaid(string $key, array $rule): array
    {
        $drafts = [];
        $unpaidQuery = Booking::query()
            ->where('booking_status', 'completed')
            ->where('is_paid', 0)
            ->where(fn ($q) => $q->whereNull('allow_complete_without_full_payment')->orWhere('allow_complete_without_full_payment', 0));
        $this->constrainEntity($unpaidQuery, 'booking');
        $bookings = $unpaidQuery
            ->limit(200)
            ->get();
        foreach ($bookings as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' is completed and still unpaid.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsFeedbackMissing(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 24));
        $drafts = [];
        $feedbackQuery = Booking::query()->where('booking_status', 'completed')->where('updated_at', '<', now()->subHours($hours));
        $this->constrainEntity($feedbackQuery, 'booking');
        foreach ($feedbackQuery->limit(200)->get() as $booking) {
            $customerDone = $this->feedback->customerFeedbackResolved($booking);
            $providerDone = $this->feedback->providerFeedbackResolved($booking);
            if ($customerDone && $providerDone) {
                continue;
            }
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' was completed more than '.$hours.' hours ago and feedback is still missing.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsMissingFields(string $key, array $rule): array
    {
        $fields = $this->fieldList($rule, ['area_id', 'sub_category_id', 'service_address_id', 'service_description']);
        $drafts = [];
        foreach ($this->activeBookings()->limit(200)->get() as $booking) {
            $missing = [];
            foreach ($fields as $column) {
                if ($this->blank($booking->{$column} ?? null)) {
                    $missing[] = str_replace('_', ' ', $column);
                }
            }
            if ($missing === []) {
                continue;
            }
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' is missing: '.implode(', ', $missing).'.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function bookingsReopenUnresolved(string $key, array $rule): array
    {
        $hours = max(1, (int) ($rule['hours'] ?? 24));
        $drafts = [];
        $reopenQuery = Booking::query()
            ->whereNotNull('last_reopen_event_at')
            ->whereNull('reopen_resolved_at')
            ->where('last_reopen_event_at', '<', now()->subHours($hours));
        $this->constrainEntity($reopenQuery, 'booking');
        $bookings = $reopenQuery
            ->limit(200)
            ->get();
        foreach ($bookings as $booking) {
            $drafts[] = $this->bookingDraft($key, $rule, $booking, ($booking->readable_id ?: 'Booking').' was reopened more than '.$hours.' hours ago and is still unresolved.', 'booking_status');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function callsAnsweredNoNotes(string $key, array $rule): array
    {
        $seconds = max(1, (int) ($rule['seconds'] ?? 60));
        $callQuery = DB::table('superfone_calls')
            ->whereNull('deleted_at')
            ->where('outcome', 'answered')
            ->where('duration_seconds', '>', $seconds)
            ->whereNotNull('lead_followup_id')
            ->orderByDesc('started_at');
        $this->constrainEntity($callQuery, 'call');
        $rows = $callQuery
            ->limit(200)
            ->get();
        $drafts = [];
        foreach ($rows as $call) {
            $remarks = DB::table('lead_followups')->where('id', $call->lead_followup_id)->value('remarks');
            if (\Modules\LeadManagement\Services\CallWrapupService::remarksAreHuman(is_string($remarks) ? $remarks : null)) {
                continue;
            }
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'call',
                (string) $call->id,
                $call->employee_user_id ? (string) $call->employee_user_id : null,
                (string) $rule['title'],
                'An answered call longer than '.$seconds.' seconds has no human follow-up remarks.',
                $rule['steps'],
                route('admin.calls.show', $call->id),
                'Visit call',
                AiManagerFocus::forRule($key),
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function whatsappHumanWaiting(string $key, array $rule): array
    {
        if (! Schema::hasTable('whatsapp_users')) {
            return [];
        }
        $minutes = max(1, (int) ($rule['minutes'] ?? 15));
        $whatsappQuery = DB::table('whatsapp_users')
            ->whereNotNull('human_support_requested_at')
            ->where('human_support_requested_at', '<', now()->subMinutes($minutes));
        $this->constrainEntity($whatsappQuery, 'whatsapp_user');
        $rows = $whatsappQuery
            ->limit(200)
            ->get();
        $drafts = [];
        foreach ($rows as $row) {
            $replied = Schema::hasTable('whatsapp_messages')
                && DB::table('whatsapp_messages')
                    ->where('phone', $row->phone)
                    ->where('direction', 'OUT')
                    ->where('created_at', '>=', $row->human_support_requested_at)
                    ->exists();
            if ($replied) {
                continue;
            }
            $name = trim((string) ($row->name ?? '')) ?: 'WhatsApp customer';
            $phone = trim((string) ($row->phone ?? ''));
            $askedAt = ! empty($row->human_support_requested_at)
                ? Carbon::parse($row->human_support_requested_at)->timezone(config('app.timezone'))->format('d M Y, g:i A')
                : null;
            $lastMessage = $this->lastInboundWhatsAppText($phone);
            $problem = $name.($phone !== '' ? ' ('.$phone.')' : '').' asked to speak with a person'
                .($askedAt ? ' at '.$askedAt : ' more than '.$minutes.' minutes ago')
                .' and has not been answered.';
            if ($lastMessage !== '') {
                $problem .= ' Last message: "'.$lastMessage.'"';
            }
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'whatsapp_user',
                (string) $row->id,
                $this->humanOwner($row->handled_by ?? null),
                (string) $rule['title'],
                $problem,
                $rule['steps'],
                $this->whatsappUrl($phone, 'human_support'),
                'Open chat',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function whatsappUnread(string $key, array $rule): array
    {
        if (! Schema::hasTable('whatsapp_messages')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 1));
        $messageQuery = DB::table('whatsapp_messages')
            ->where('direction', 'IN')
            ->whereNull('admin_seen_at')
            ->where('created_at', '<', now()->subHours($hours))
            ->orderBy('created_at');
        if ($this->onlyEntityType === 'whatsapp_user' && $this->onlyEntityId) {
            $phone = Schema::hasTable('whatsapp_users')
                ? DB::table('whatsapp_users')->where('id', $this->onlyEntityId)->value('phone')
                : null;
            $messageQuery->where('phone', $phone ?: $this->onlyEntityId);
        }
        $rows = $messageQuery
            ->limit(200)
            ->get();
        $drafts = [];
        $seen = [];
        foreach ($rows as $row) {
            $phone = (string) $row->phone;
            if (isset($seen[$phone])) {
                continue;
            }
            $seen[$phone] = true;
            $user = Schema::hasTable('whatsapp_users') ? DB::table('whatsapp_users')->where('phone', $phone)->first() : null;
            $name = trim((string) ($user->name ?? '')) ?: 'WhatsApp customer';
            $message = $this->clipWhatsAppText((string) ($row->message_text ?? ''));
            $problem = $name.' ('.$phone.') sent a WhatsApp message that has been unread for more than '.$hours.' hour(s).';
            if ($message !== '') {
                $problem .= ' Message: "'.$message.'"';
            }
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'whatsapp_user',
                $user ? (string) $user->id : $phone,
                $user ? $this->humanOwner($user->handled_by ?? null) : null,
                (string) $rule['title'],
                $problem,
                $rule['steps'],
                $this->whatsappUrl($phone, 'chats'),
                'Open chat',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function webProviderRequests(string $key, array $rule): array
    {
        if (! Schema::hasTable('web_provider_requests')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 24));
        $drafts = [];
        $webQuery = DB::table('web_provider_requests')->where('status', 'PENDING_REVIEW')->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($webQuery, 'web_request');
        foreach ($webQuery->limit(200)->get() as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'web_request',
                (string) $row->id,
                null,
                (string) $rule['title'],
                trim((string) $row->name).' has waited more than '.$hours.' hours for review.',
                $rule['steps'],
                route('admin.booking.web-provider-requests.show', $row->id),
                'Visit request',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function appCustomRequests(string $key, array $rule): array
    {
        if (! Schema::hasTable('app_custom_requests')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 4));
        $drafts = [];
        $appQuery = DB::table('app_custom_requests')->where('status', 'pending')->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($appQuery, 'web_request');
        foreach ($appQuery->limit(200)->get() as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'web_request',
                (string) $row->id,
                null,
                (string) $rule['title'],
                trim((string) ($row->name ?: 'App request')).' has been pending more than '.$hours.' hours.',
                $rule['steps'],
                route('admin.booking.app-custom-requests.show', $row->id),
                'Visit request',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function tasksOverdue(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openTickets()->whereNotNull('task_tickets.end_date')->where('task_tickets.end_date', '<', now()->toDateString())->limit(200)->get() as $ticket) {
            $drafts[] = $this->taskDraft($key, $rule, $ticket, $ticket->title.' is overdue.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function tasksNoAssignee(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openTickets()->limit(200)->get() as $ticket) {
            $assigned = DB::table('task_ticket_assignees')->where('ticket_id', $ticket->id)->exists();
            if ($assigned) {
                continue;
            }
            $drafts[] = $this->taskDraft($key, $rule, $ticket, $ticket->title.' has no assignee.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function tasksNoDueDate(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->openTickets()->whereNull('task_tickets.end_date')->limit(200)->get() as $ticket) {
            $drafts[] = $this->taskDraft($key, $rule, $ticket, $ticket->title.' has no due date.');
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providerChangeRequests(string $key, array $rule): array
    {
        if (! Schema::hasTable('provider_change_requests')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 24));
        $drafts = [];
        $changeQuery = DB::table('provider_change_requests')->where('status', 2)->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($changeQuery, 'provider', 'provider_id');
        foreach ($changeQuery->limit(200)->get() as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'provider',
                (string) $row->provider_id,
                null,
                (string) $rule['title'],
                'A provider change request has waited more than '.$hours.' hours.',
                $rule['steps'],
                route('admin.provider.profile_change_request'),
                'Visit change requests',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function providerWithdrawals(string $key, array $rule): array
    {
        if (! Schema::hasTable('withdraw_requests')) {
            return [];
        }
        $hours = max(1, (int) ($rule['hours'] ?? 48));
        $drafts = [];
        $withdrawQuery = DB::table('withdraw_requests')->where('request_status', 'pending')->where('created_at', '<', now()->subHours($hours));
        $this->constrainEntity($withdrawQuery, 'provider');
        foreach ($withdrawQuery->limit(200)->get() as $row) {
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'provider',
                (string) $row->id,
                null,
                (string) $rule['title'],
                'A withdraw request of '.$row->amount.' has waited more than '.$hours.' hours.',
                $rule['steps'],
                route('admin.withdraw.request.list'),
                'Visit withdrawals',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function customerDuplicatePhones(string $key, array $rule): array
    {
        $groups = [];
        foreach ($this->customers(false) as $user) {
            $phone = (string) $user->phone;
            $phoneKey = ProviderPhone::isValidMobile($phone)
                ? ProviderPhone::last10($phone)
                : (ProviderPhone::isForeignNumber($phone) ? ProviderPhone::digits($phone) : null);
            if ($phoneKey === null) {
                continue;
            }
            $groups[$phoneKey][] = $user;
        }
        $drafts = [];
        foreach ($groups as $phoneKey => $users) {
            if (count($users) < 2) {
                continue;
            }
            $owner = $users[0];
            if ($this->onlyEntityType === 'customer' && $this->onlyEntityId) {
                $owner = collect($users)->first(fn ($user) => (string) $user->id === (string) $this->onlyEntityId);
                if (! $owner) {
                    continue;
                }
            }
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'customer',
                (string) $owner->id,
                null,
                (string) $rule['title'],
                count($users).' customers share phone ending '.$phoneKey.'.',
                $rule['steps'],
                route('admin.customer.detail', $owner->id),
                'Visit customer',
            );
        }

        return $drafts;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return list<FindingDraft>
     */
    private function customerPhoneFormat(string $key, array $rule): array
    {
        $drafts = [];
        foreach ($this->customers() as $user) {
            $phone = (string) $user->phone;
            $bad = false;
            if (ProviderPhone::isValidMobile($phone)) {
                $bad = ! ProviderPhone::isCanonical($phone);
            } elseif (! ProviderPhone::isForeignNumber($phone)) {
                $bad = true;
            }
            if (! $bad) {
                continue;
            }
            $name = trim($user->first_name.' '.$user->last_name) ?: 'Customer';
            $drafts[] = new FindingDraft(
                $key,
                (string) $rule['severity'],
                'customer',
                (string) $user->id,
                null,
                (string) $rule['title'],
                $name.' has phone '.$phone.', which is not stored in the expected format.',
                $rule['steps'],
                route('admin.customer.detail', $user->id),
                'Visit customer',
            );
            if (count($drafts) >= 200) {
                break;
            }
        }

        return $drafts;
    }

    private function openLeadQuery()
    {
        $query = Lead::query();
        $this->openLeads->restrictQueryToOpenLeads($query);
        $this->constrainEntity($query, 'lead');

        return $query;
    }

    private function activeBookings()
    {
        $query = Booking::query()->whereIn('booking_status', self::ACTIVE_BOOKINGS);
        $this->constrainEntity($query, 'booking');

        return $query;
    }

    private function openTickets()
    {
        $doneIds = DB::table('task_columns')->whereRaw('LOWER(name) = ?', ['done'])->pluck('id');

        $query = DB::table('task_tickets')
            ->whereNull('deleted_at')
            ->when($doneIds->isNotEmpty(), fn ($q) => $q->whereNotIn('column_id', $doneIds));
        $this->constrainEntity($query, 'task_ticket', 'task_tickets.id');

        return $query;
    }

    /**
     * @return list<object>
     */
    private function customers(bool $constrain = true): array
    {
        $query = DB::table('users')
            ->whereIn('user_type', defined('CUSTOMER_USER_TYPES') ? CUSTOMER_USER_TYPES : ['customer'])
            ->whereNull('deleted_at')
            ->whereNotNull('phone')
            ->where('phone', '!=', '');
        if ($constrain) {
            $this->constrainEntity($query, 'customer');
        }

        return $query
            ->limit(1000)
            ->get(['id', 'first_name', 'last_name', 'phone'])
            ->all();
    }

    private function constrainEntity($query, string $entityType, string $column = 'id')
    {
        if ($this->onlyEntityType === $entityType && $this->onlyEntityId !== null && $this->onlyEntityId !== '') {
            $query->where($column, $this->onlyEntityId);
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    private function historyData(int|string $leadId, string $type): array
    {
        $data = DB::table('lead_type_histories')->where('lead_id', $leadId)->where('type', $type)->orderByDesc('id')->value('data');

        return is_string($data) ? (json_decode($data, true) ?: []) : (is_array($data) ? $data : []);
    }

    private function statusBase(string $type, int $statusId): string
    {
        if ($statusId <= 0) {
            return 'pending';
        }
        $table = $type === 'provider' ? 'provider_lead_statuses' : 'customer_lead_statuses';
        if (! Schema::hasTable($table)) {
            return '';
        }

        return strtolower(trim((string) DB::table($table)->where('id', $statusId)->value('base_type')));
    }

    /**
     * @param  list<string>  $bases
     * @return list<int>
     */
    private function statusIds(string $type, array $bases): array
    {
        $table = $type === 'provider' ? 'provider_lead_statuses' : 'customer_lead_statuses';
        if (! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)
            ->whereIn(DB::raw('LOWER(base_type)'), $bases)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  list<string>  $fallback
     * @return list<string>
     */
    private function fieldList(array $rule, array $fallback): array
    {
        if (! array_key_exists('fields', $rule)) {
            return $fallback;
        }
        $fields = $rule['fields'];
        if (! is_array($fields)) {
            return $fallback;
        }

        return array_values(array_map('strval', $fields));
    }

    /**
     * @return array<string, true>
     */
    private function providerAccountPhones(): array
    {
        $phones = [];
        if (Schema::hasTable('providers')) {
            $query = DB::table('providers');
            if (Schema::hasColumn('providers', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            $columns = ['id'];
            foreach (['company_phone', 'contact_person_phone', 'contact_phone_digits', 'user_id'] as $column) {
                if (Schema::hasColumn('providers', $column)) {
                    $columns[] = $column;
                }
            }
            $providers = $query->get($columns);
            $userIds = [];
            foreach ($providers as $provider) {
                foreach (['company_phone', 'contact_person_phone', 'contact_phone_digits'] as $column) {
                    $digits = ProviderPhone::last10((string) ($provider->{$column} ?? ''));
                    if ($digits !== null) {
                        $phones[$digits] = true;
                    }
                }
                if (! empty($provider->user_id)) {
                    $userIds[] = (string) $provider->user_id;
                }
            }
            if ($userIds !== [] && Schema::hasTable('users') && Schema::hasColumn('users', 'phone')) {
                $users = DB::table('users')->whereIn('id', array_values(array_unique($userIds)));
                if (Schema::hasColumn('users', 'deleted_at')) {
                    $users->whereNull('deleted_at');
                }
                foreach ($users->get(['phone']) as $user) {
                    $digits = ProviderPhone::last10((string) ($user->phone ?? ''));
                    if ($digits !== null) {
                        $phones[$digits] = true;
                    }
                }
            }
        }
        if (Schema::hasTable('party_alternate_phones')) {
            foreach (DB::table('party_alternate_phones')->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER)->pluck('phone_digits') as $otherPhone) {
                $digits = ProviderPhone::last10((string) $otherPhone);
                if ($digits !== null) {
                    $phones[$digits] = true;
                }
            }
        }

        return $phones;
    }

    /**
     * @param  array<string, true>  $providerPhones
     */
    private function leadPhoneMatchesProviderAccount(Lead $lead, array $providerPhones): bool
    {
        $candidates = [];
        $leadDigits = ProviderPhone::last10((string) $lead->phone_number);
        if ($leadDigits !== null) {
            $candidates[] = $leadDigits;
        }
        if (Schema::hasTable('party_alternate_phones')) {
            foreach (DB::table('party_alternate_phones')
                ->where('owner_type', PartyAlternatePhone::OWNER_PROVIDER_LEAD)
                ->where('owner_id', (string) $lead->id)
                ->pluck('phone_digits') as $otherPhone) {
                $digits = ProviderPhone::last10((string) $otherPhone);
                if ($digits !== null) {
                    $candidates[] = $digits;
                }
            }
        }
        foreach ($candidates as $digits) {
            if (isset($providerPhones[$digits])) {
                return true;
            }
        }

        return false;
    }

    private function blank(mixed $value): bool
    {
        if (is_array($value)) {
            return $value === [];
        }

        return $value === null || trim((string) $value) === '';
    }

    private function humanOwner(?string $handledBy): ?string
    {
        return Lead::assigneeIsHuman($handledBy) ? trim((string) $handledBy) : null;
    }

    private function whatsappUrl(?string $phone = null, string $tab = 'chats'): string
    {
        $params = ['channel' => 'whatsapp', 'tab' => $tab];
        $phone = trim((string) $phone);
        if ($phone !== '') {
            $params['phone'] = $phone;
        }

        return route('admin.whatsapp.conversations.index', $params);
    }

    private function lastInboundWhatsAppText(string $phone): string
    {
        if ($phone === '' || ! Schema::hasTable('whatsapp_messages')) {
            return '';
        }
        $text = DB::table('whatsapp_messages')
            ->where('phone', $phone)
            ->where('direction', 'IN')
            ->orderByDesc('created_at')
            ->value('message_text');

        return $this->clipWhatsAppText(is_string($text) ? $text : '');
    }

    private function clipWhatsAppText(string $value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        if ($value === '') {
            return '';
        }
        if (mb_strlen($value) <= 140) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, 139)).'…';
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function leadDraft(string $key, array $rule, Lead $lead, string $problem, ?string $focus = null): FindingDraft
    {
        $name = trim((string) $lead->name) ?: 'Lead #'.$lead->id;
        $phone = trim((string) ($lead->phone_number ?? ''));
        $label = $name.' (#'.$lead->id.($phone !== '' ? ', '.$phone : '').')';

        return new FindingDraft(
            $key,
            (string) $rule['severity'],
            'lead',
            (string) $lead->id,
            $this->humanOwner($lead->handled_by),
            (string) $rule['title'],
            $label.': '.$problem,
            $rule['steps'],
            route('admin.lead.show', $lead->id),
            'Visit lead',
            AiManagerFocus::forRule($key, $focus),
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function bookingDraft(string $key, array $rule, Booking $booking, string $problem, ?string $focus = null, ?string $severity = null): FindingDraft
    {
        return new FindingDraft(
            $key,
            $severity ?: (string) $rule['severity'],
            'booking',
            (string) $booking->id,
            $booking->assignee_id ? (string) $booking->assignee_id : null,
            (string) $rule['title'],
            $problem,
            $rule['steps'],
            route('admin.booking.details', $booking->id),
            'Visit booking',
            AiManagerFocus::forRule($key, $focus),
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function taskDraft(string $key, array $rule, object $ticket, string $problem): FindingDraft
    {
        $owner = DB::table('task_ticket_assignees')->where('ticket_id', $ticket->id)->value('user_id') ?: $ticket->created_by;

        return new FindingDraft(
            $key,
            (string) $rule['severity'],
            'task_ticket',
            (string) $ticket->id,
            $owner ? (string) $owner : null,
            (string) $rule['title'],
            $problem,
            $rule['steps'],
            route('admin.task-board.tickets.show', $ticket->id),
            'Visit task',
        );
    }
}
