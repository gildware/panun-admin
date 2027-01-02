<?php

namespace Tests\Unit;

use Modules\BookingModule\Entities\BookingFollowup;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\LeadFollowup;
use Modules\LeadManagement\Services\CallLinkGuardService;
use Tests\TestCase;

class CallLinkGuardServiceTest extends TestCase
{
    public function test_direct_phone_match_on_open_lead_is_allowed_without_confirm(): void
    {
        $res = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_CUSTOMER,
            'caller_label' => 'Aamir',
            'call_phone' => '+919876543210',
            'lead_id' => 101,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919876543210',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_DIRECT, $res['status']);
        $this->assertSame([], $res['warnings']);
    }

    public function test_invalid_or_deleted_leads_are_always_blocked(): void
    {
        $invalid = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_UNKNOWN,
            'caller_label' => '',
            'call_phone' => '+919876543210',
            'lead_id' => 102,
            'lead_type' => Lead::TYPE_INVALID,
            'lead_phone' => '+919876543210',
            'lead_trashed' => false,
            'lead_is_open' => false,
            'lead_is_non_responsive' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $invalid['status']);

        $deleted = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_UNKNOWN,
            'caller_label' => '',
            'call_phone' => '+919876543210',
            'lead_id' => 103,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919876543210',
            'lead_trashed' => true,
            'lead_is_open' => false,
            'lead_is_non_responsive' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $deleted['status']);
    }

    public function test_known_customer_cannot_be_linked_to_another_persons_lead_or_booking(): void
    {
        $leadRes = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_CUSTOMER,
            'caller_label' => 'Aamir Khan',
            'call_phone' => '+919876543210',
            'lead_id' => 205,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919111111111',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => false,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $leadRes['status']);
        $this->assertStringContainsString('Aamir Khan', (string) $leadRes['block_reason']);

        $bookingRes = CallLinkGuardService::evaluateBookingDecision([
            'caller_kind' => CallLinkGuardService::CALLER_CUSTOMER,
            'caller_label' => 'Aamir Khan',
            'call_phone' => '+919876543210',
            'booking_label' => '#10045',
            'booking_status' => 'Accepted',
            'booking_is_open' => true,
            'phone_matches' => false,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $bookingRes['status']);
    }

    public function test_provider_call_for_customer_lead_is_allowed_with_confirm_and_warns_on_category_mismatch(): void
    {
        $matching = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'lead_id' => 301,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919888888888',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => false,
            'category_matched' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $matching['status']);
        $this->assertSame(CallLinkGuardService::REASON_PROVIDER_FOR_CUSTOMER, $matching['default_reason']);
        $this->assertSame(LeadFollowup::CALLED_PARTY_PROVIDER, $matching['suggested_called_party_type']);
        $this->assertSame([], $matching['warnings']);
        $this->assertSame('Provider match', $matching['badge']);

        $mismatch = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'lead_id' => 302,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919888888888',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => false,
            'category_mismatch' => 'Service category mismatch: provider is not subscribed to Plumbing.',
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $mismatch['status']);
        $this->assertSame('Category mismatch', $mismatch['badge']);
        $this->assertCount(1, $mismatch['warnings']);
    }

    public function test_provider_call_cannot_link_to_another_providers_provider_lead_or_unrelated_closed_booking(): void
    {
        $otherProviderLead = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'lead_id' => 401,
            'lead_type' => Lead::TYPE_PROVIDER,
            'lead_phone' => '+919666666666',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => false,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $otherProviderLead['status']);

        $ownProviderLead = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'lead_id' => 402,
            'lead_type' => Lead::TYPE_PROVIDER,
            'lead_phone' => '+919777777777',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $ownProviderLead['status']);

        $closedBooking = CallLinkGuardService::evaluateBookingDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'booking_label' => '#10099',
            'booking_status' => 'Completed',
            'booking_is_open' => false,
            'phone_matches' => false,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_BLOCKED, $closedBooking['status']);
    }

    public function test_unknown_number_linking_to_different_lead_requires_reason_choice(): void
    {
        $res = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_UNKNOWN,
            'caller_label' => '',
            'call_phone' => '+919555555555',
            'lead_id' => 501,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919888888888',
            'lead_trashed' => false,
            'lead_is_open' => true,
            'lead_is_non_responsive' => false,
            'phone_matches' => false,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $res['status']);
        $this->assertNull($res['default_reason']);
        $this->assertTrue($res['can_save_alternate']);
        $this->assertSame([
            CallLinkGuardService::REASON_PROVIDER_FOR_CUSTOMER,
            CallLinkGuardService::REASON_ALTERNATE_PHONE,
            CallLinkGuardService::REASON_FAMILY_CONTACT,
        ], $res['allowed_reasons']);
    }

    public function test_booking_direct_match_and_provider_reassignment_confirm(): void
    {
        $direct = CallLinkGuardService::evaluateBookingDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'booking_label' => '#10100',
            'booking_status' => 'Accepted',
            'booking_is_open' => true,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_DIRECT, $direct['status']);

        $otherProviderOpen = CallLinkGuardService::evaluateBookingDecision([
            'caller_kind' => CallLinkGuardService::CALLER_PROVIDER,
            'caller_label' => 'Kashmir Electricals',
            'call_phone' => '+919777777777',
            'booking_label' => '#10101',
            'booking_status' => 'Accepted',
            'booking_is_open' => true,
            'phone_matches' => false,
            'assigned_provider_name' => 'Valley Plumbers',
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $otherProviderOpen['status']);
        $this->assertSame(BookingFollowup::CALLED_PARTY_PROVIDER, $otherProviderOpen['suggested_called_party_type']);
        $this->assertCount(1, $otherProviderOpen['warnings']);
    }

    public function test_closed_phone_match_requires_closed_record_confirm(): void
    {
        $lead = CallLinkGuardService::evaluateLeadDecision([
            'caller_kind' => CallLinkGuardService::CALLER_CUSTOMER,
            'caller_label' => 'Aamir',
            'call_phone' => '+919876543210',
            'lead_id' => 201,
            'lead_type' => Lead::TYPE_CUSTOMER,
            'lead_phone' => '+919876543210',
            'lead_trashed' => false,
            'lead_is_open' => false,
            'lead_is_non_responsive' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $lead['status']);
        $this->assertSame(CallLinkGuardService::REASON_CLOSED_RECORD, $lead['default_reason']);
        $this->assertSame([CallLinkGuardService::REASON_CLOSED_RECORD], $lead['allowed_reasons']);

        $booking = CallLinkGuardService::evaluateBookingDecision([
            'caller_kind' => CallLinkGuardService::CALLER_CUSTOMER,
            'caller_label' => 'Aamir',
            'call_phone' => '+919876543210',
            'booking_label' => '#PK13NOV26006',
            'booking_status' => 'Completed',
            'booking_is_open' => false,
            'phone_matches' => true,
        ]);

        $this->assertSame(CallLinkGuardService::STATUS_CONFIRM, $booking['status']);
        $this->assertSame(CallLinkGuardService::REASON_CLOSED_RECORD, $booking['default_reason']);
        $this->assertSame([CallLinkGuardService::REASON_CLOSED_RECORD], $booking['allowed_reasons']);
    }
}
