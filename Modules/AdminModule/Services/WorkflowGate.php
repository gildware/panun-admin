<?php

namespace Modules\AdminModule\Services;

use Modules\AdminModule\Support\WorkflowStepDefinitions;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;

class WorkflowGate
{
    /**
     * Next Step is optional guidance. Actions are not blocked by workflow checklists.
     *
     * @param  array<string, mixed>  $context
     * @return array{allowed: bool, message: string, pending: array<int, array<string, mixed>>, hard_pending: array<int, array<string, mixed>>}
     */
    public function checkLeadAction(Lead $lead, string $action, array $context = [], bool $confirmed = false): array
    {
        if ($action === WorkflowStepDefinitions::ACTION_LEAD_CREATE_BOOKING && $lead->lead_type !== Lead::TYPE_CUSTOMER) {
            return $this->deny('Lead must be Customer type before creating a booking.');
        }

        return $this->allow();
    }

    /**
     * After Unknown → type change: do not interrupt with a confirmation popup.
     * WhatsApp + follow-up stay on the Next Step checklist only.
     *
     * @return array{allowed: bool, message: string, pending: array<int, array<string, mixed>>, hard_pending: array<int, array<string, mixed>>}
     */
    public function checkPostPanelUpdate(Lead $lead, bool $confirmed = false): array
    {
        return $this->allow();
    }

    /**
     * @return array{allowed: bool, message: string, pending: array<int, array<string, mixed>>, hard_pending: array<int, array<string, mixed>>}
     */
    public function checkBookingAction(Booking $booking, string $action, bool $confirmed = false): array
    {
        return $this->allow();
    }

    /**
     * @return array{allowed: bool, message: string, pending: array<int, array<string, mixed>>, hard_pending: array<int, array<string, mixed>>}
     */
    private function allow(): array
    {
        return ['allowed' => true, 'message' => '', 'pending' => [], 'hard_pending' => []];
    }

    /**
     * @return array{allowed: bool, message: string, pending: array<int, array<string, mixed>>, hard_pending: array<int, array<string, mixed>>}
     */
    private function deny(string $message): array
    {
        return [
            'allowed' => false,
            'message' => $message,
            'pending' => [],
            'hard_pending' => [],
        ];
    }
}
