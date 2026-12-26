<?php

namespace Tests\Unit;

use Modules\WhatsAppModule\Services\WhatsAppTemplateContextService;
use Tests\TestCase;

class WhatsAppTemplateContextServiceTest extends TestCase
{
    private function sampleContext(): array
    {
        return [
            'phone' => '+919906123456',
            'is_provider' => false,
            'agent_name' => 'Kamran Ahmad',
            'profile' => [
                'label' => 'Profile',
                'fields' => [
                    'customer_name' => 'Suhail',
                    'customer_full_name' => 'Suhail Dar',
                    'customer_phone' => '9906123456',
                    'customer_address' => 'Rajbagh, Srinagar',
                ],
            ],
            'leads' => [
                [
                    'id' => 124,
                    'short_label' => 'Lead #124',
                    'label' => 'Lead #124 · AC Repair · Open',
                    'is_open' => true,
                    'fields' => [
                        'lead_id' => '#124',
                        'customer_name' => 'Suhail',
                        'service_name' => 'AC Gas Refill',
                        'customer_address' => 'Jawahar Nagar, Srinagar',
                        'callback_time' => '28 Dec, 04:00 PM',
                        'lead_status' => 'Follow Up',
                    ],
                ],
            ],
            'bookings' => [
                [
                    'id' => 'bk-1',
                    'readable_id' => '10428',
                    'short_label' => 'Booking #10428',
                    'label' => 'Booking #10428 · AC Repair · Ongoing',
                    'is_open' => true,
                    'fields' => [
                        'booking_id' => '10428',
                        'service_name' => 'Split AC Repair',
                        'booking_datetime' => '28 Dec 2026, 11:30 AM',
                        'booking_status' => 'Ongoing',
                        'customer_address' => 'Hyderpora, Srinagar',
                        'provider_name' => 'Kashmir Cool Tech',
                        'provider_phone' => '9906001122',
                        'total_bill' => '₹1,500.00',
                        'amount_paid' => '₹500.00',
                        'due_amount' => '₹1,000.00',
                    ],
                ],
                [
                    'id' => 'bk-2',
                    'readable_id' => '10100',
                    'short_label' => 'Booking #10100',
                    'label' => 'Booking #10100 · Plumbing · Completed',
                    'is_open' => false,
                    'fields' => [
                        'booking_id' => '10100',
                        'service_name' => 'Plumbing Tap Fix',
                        'booking_datetime' => '12 Dec 2026, 02:00 PM',
                        'booking_status' => 'Completed',
                        'total_bill' => '₹400.00',
                        'amount_paid' => '₹400.00',
                        'due_amount' => '₹0.00',
                    ],
                ],
            ],
            'active_booking_id' => 'bk-1',
            'active_lead_id' => 124,
        ];
    }

    public function test_sanitize_value_strips_newlines_and_placeholder_dashes(): void
    {
        $this->assertSame('', WhatsAppTemplateContextService::sanitizeValue(''));
        $this->assertSame('', WhatsAppTemplateContextService::sanitizeValue('—'));
        $this->assertSame('', WhatsAppTemplateContextService::sanitizeValue('Unknown'));
        $this->assertSame(
            'House 12, Rajbagh Srinagar',
            WhatsAppTemplateContextService::sanitizeValue("House 12,\n\t  Rajbagh   Srinagar ")
        );
    }

    public function test_friendly_first_name_ignores_phone_digits_and_unknown(): void
    {
        $this->assertSame('Suhail', WhatsAppTemplateContextService::friendlyFirstName('Suhail Dar'));
        $this->assertSame('', WhatsAppTemplateContextService::friendlyFirstName('Unknown'));
        $this->assertSame('', WhatsAppTemplateContextService::friendlyFirstName('+91 99061-23456'));
    }

    public function test_resolves_booking_then_lead_then_profile_priority(): void
    {
        $ctx = $this->sampleContext();

        // Customer name comes from Profile
        $name = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'customer_name', 0);
        $this->assertSame('Suhail', $name['value']);
        $this->assertSame('Profile', $name['source']);

        // Service name prefers active Booking over Lead
        $svc = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'service_name', 1);
        $this->assertSame('Split AC Repair', $svc['value']);
        $this->assertSame('Booking #10428', $svc['source']);

        // Alias `balance_due` maps to `due_amount` on active Booking
        $due = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'balance_due', 2);
        $this->assertSame('₹1,000.00', $due['value']);
        $this->assertSame('Booking #10428', $due['source']);

        // Callback time falls back to Lead when Booking doesn't have one
        $cb = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'callback_time', 3);
        $this->assertSame('28 Dec, 04:00 PM', $cb['value']);
        $this->assertSame('Lead #124', $cb['source']);

        // Agent name resolves from Staff
        $agent = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'agent_name', 4);
        $this->assertSame('Kamran Ahmad', $agent['value']);
        $this->assertSame('Staff', $agent['source']);
    }

    public function test_switching_booking_id_updates_resolved_values(): void
    {
        $ctx = $this->sampleContext();

        $svc = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'service_name', 0, bookingId: 'bk-2');
        $this->assertSame('Plumbing Tap Fix', $svc['value']);
        $this->assertSame('Booking #10100', $svc['source']);

        $bid = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'booking_no', 1, bookingId: 'bk-2');
        $this->assertSame('10100', $bid['value']);
        $this->assertSame('Booking #10100', $bid['source']);
    }

    public function test_positional_first_placeholder_resolves_name_and_provider_thread_prefers_provider(): void
    {
        $ctx = $this->sampleContext();
        $first = WhatsAppTemplateContextService::resolveAutoValue($ctx, '', 0);
        $this->assertSame('Suhail', $first['value']);

        // Second positional placeholder has no implicit guess
        $second = WhatsAppTemplateContextService::resolveAutoValue($ctx, '', 1);
        $this->assertSame('', $second['value']);

        // Provider thread prefers provider_name for positional {{1}}
        $provCtx = [
            'is_provider' => true,
            'profile' => [
                'label' => 'Provider Profile',
                'fields' => [
                    'provider_name' => 'Kashmir Cool Tech',
                ],
            ],
            'leads' => [],
            'bookings' => [],
        ];
        $provFirst = WhatsAppTemplateContextService::resolveAutoValue($provCtx, '', 0);
        $this->assertSame('Kashmir Cool Tech', $provFirst['value']);
        $this->assertSame('Provider Profile', $provFirst['source']);
    }

    public function test_blank_unknown_active_lead_falls_back_to_sibling_lead_for_name_and_service(): void
    {
        $ctx = [
            'is_provider' => false,
            'active_lead_id' => 22,
            'profile' => [
                'label' => 'Profile',
                'fields' => [
                    'customer_phone' => '9353294014',
                ],
            ],
            'bookings' => [],
            'leads' => [
                [
                    'id' => 22,
                    'short_label' => 'Lead #22',
                    'label' => 'Lead #22 · Unknown · Open',
                    'fields' => [
                        'lead_id' => '#22',
                        'callback_time' => '28 Dec, 02:30 AM',
                    ],
                ],
                [
                    'id' => 21,
                    'short_label' => 'Lead #21',
                    'label' => 'Lead #21 · Meeting · Open',
                    'fields' => [
                        'lead_id' => '#21',
                        'customer_name' => 'Meeting',
                        'customer_full_name' => 'Meeting',
                        'service_description' => 'AC gas refill',
                    ],
                ],
            ],
        ];

        $name = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'customer_name', 0);
        $this->assertSame('Meeting', $name['value']);
        $this->assertSame('Lead #21', $name['source']);

        $svc = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'service_name', 1);
        $this->assertSame('AC gas refill', $svc['value']);
        $this->assertSame('Lead #21', $svc['source']);

        // Active lead's own callback_time still wins over sibling
        $cb = WhatsAppTemplateContextService::resolveAutoValue($ctx, 'callback_time', 2);
        $this->assertSame('28 Dec, 02:30 AM', $cb['value']);
        $this->assertSame('Lead #22', $cb['source']);
    }
}
