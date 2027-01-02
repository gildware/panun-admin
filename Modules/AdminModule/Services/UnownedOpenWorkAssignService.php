<?php

namespace Modules\AdminModule\Services;

use Illuminate\Support\Facades\Schema;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\LeadManagement\Services\CallWrapupService;
use Modules\LeadManagement\Services\LeadFollowupService;
use Modules\LeadManagement\Services\LeadOpenStatusService;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Services\LeadWhatsAppAssignmentSyncService;

class UnownedOpenWorkAssignService
{
    public function __construct(
        private readonly CallWrapupService $wrapup,
        private readonly LeadOpenStatusService $leadOpenStatus,
        private readonly LeadFollowupService $followups,
    ) {}

    /**
     * @return array{calls: int, leads: int, bookings: int, followups: int}
     */
    public function assignAll(int $limit = 100): array
    {
        return [
            'calls' => $this->assignUnownedCallbacks($limit),
            'leads' => $this->assignUnownedLeads($limit),
            'bookings' => $this->assignUnownedBookings($limit),
            'followups' => $this->fillMissingLeadFollowups($limit),
        ];
    }

    public function assignUnownedCallbacks(int $limit = 100): int
    {
        if (! Schema::hasTable('superfone_calls')) {
            return 0;
        }

        $assigned = 0;
        $calls = SuperfoneCall::query()
            ->awaitingCallback()
            ->where(function ($owner) {
                $owner->whereNull('employee_user_id')
                    ->orWhere('employee_user_id', '')
                    ->orWhere('employee_user_id', '0');
            })
            ->orderByRaw('COALESCE(started_at, created_at)')
            ->limit(max(1, $limit))
            ->get();

        foreach ($calls as $call) {
            $this->wrapup->assignFallbackOwner($call);
            if ($call->isDirty('employee_user_id')) {
                $call->save();
            }
            if (filled($call->employee_user_id)) {
                $assigned++;
            }
        }

        return $assigned;
    }

    public function assignUnownedLeads(int $limit = 100): int
    {
        if (! Schema::hasTable('leads') || ! Schema::hasColumn('leads', 'handled_by')) {
            return 0;
        }

        $query = Lead::query()->where(function ($owner) {
            $owner->whereNull('handled_by')
                ->orWhere('handled_by', '')
                ->orWhere('handled_by', '0')
                ->orWhere('handled_by', Lead::HANDLED_BY_AI);
        });
        $this->leadOpenStatus->restrictQueryToOpenLeads($query);

        $assigned = 0;
        foreach ($query->orderBy('id')->limit(max(1, $limit))->get() as $lead) {
            $employee = $this->wrapup->pickActiveWrapupEmployee();
            if (! $employee instanceof User) {
                break;
            }

            $lead->handled_by = (string) $employee->id;
            if (Schema::hasColumn('leads', 'next_followup_at')
                && $this->followups->leadTypeRequiresMandatoryFollowup((string) $lead->lead_type)
                && empty($lead->next_followup_at)) {
                $lead->next_followup_at = $this->followups->defaultNextFollowupAt();
                if (Schema::hasColumn('leads', 'next_followup_reason') && blank($lead->next_followup_reason)) {
                    $lead->next_followup_reason = 'Assigned from unowned open work';
                }
            }
            $lead->save();

            try {
                app(LeadWhatsAppAssignmentSyncService::class)->onLeadSaved($lead);
            } catch (\Throwable $e) {
                report($e);
            }

            $assigned++;
        }

        return $assigned;
    }

    public function assignUnownedBookings(int $limit = 100): int
    {
        if (! Schema::hasTable('bookings') || ! Schema::hasColumn('bookings', 'assignee_id')) {
            return 0;
        }

        $assigned = 0;
        $bookings = Booking::query()
            ->eligibleForScheduledFollowups()
            ->where(function ($owner) {
                $owner->whereNull('assignee_id')
                    ->orWhere('assignee_id', '')
                    ->orWhere('assignee_id', '0');
            })
            ->orderBy('created_at')
            ->limit(max(1, $limit))
            ->get();

        foreach ($bookings as $booking) {
            $employee = $this->wrapup->pickActiveWrapupEmployee();
            if (! $employee instanceof User) {
                break;
            }
            $booking->assignee_id = (string) $employee->id;
            $booking->save();
            $assigned++;
        }

        return $assigned;
    }

    public function fillMissingLeadFollowups(int $limit = 100): int
    {
        if (! Schema::hasTable('leads') || ! Schema::hasColumn('leads', 'next_followup_at')) {
            return 0;
        }

        $query = Lead::query()->whereNull('next_followup_at');
        $this->leadOpenStatus->restrictQueryToOpenLeads($query);

        $filled = 0;
        foreach ($query->orderBy('id')->limit(max(1, $limit))->get() as $lead) {
            if (! $this->followups->leadTypeRequiresMandatoryFollowup((string) $lead->lead_type)) {
                continue;
            }
            $lead->next_followup_at = $this->followups->defaultNextFollowupAt();
            if (Schema::hasColumn('leads', 'next_followup_reason') && blank($lead->next_followup_reason)) {
                $lead->next_followup_reason = 'Follow-up date was missing';
            }
            $lead->save();
            $filled++;
        }

        return $filled;
    }
}
