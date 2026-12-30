<?php

namespace Tests\Unit;

use Modules\WhatsAppModule\Services\WhatsAppCloudService;
use PHPUnit\Framework\TestCase;

class WhatsAppTemplatePreviewExamplesTest extends TestCase
{
    public function test_nested_positional_body_examples_do_not_crash_preview(): void
    {
        $components = [[
            'type' => 'BODY',
            'text' => 'Hi {{1}}, a payment of {{2}} is due for {{3}}.',
            'example' => [
                'body_text' => [['CL Open Booking', 'Rs. 2500', 'TEST-CL-OPEN']],
            ],
        ]];

        $state = WhatsAppCloudService::extractTemplatePreviewState($components);

        $this->assertSame(
            'Hi CL Open Booking, a payment of Rs. 2500 is due for TEST-CL-OPEN.',
            $state['body_display']
        );
        $this->assertStringContainsString('Hi {{1}}', WhatsAppCloudService::previewTextFromComponents($components));
    }

    public function test_named_body_and_header_examples_fill_preview_text(): void
    {
        $components = [
            [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => 'Booking {{booking_id}}',
                'example' => [
                    'header_text_named_params' => [
                        ['param_name' => 'booking_id', 'example' => 'ABC123'],
                    ],
                ],
            ],
            [
                'type' => 'BODY',
                'text' => 'Hi {{customer_name}}, we are following up.',
                'example' => [
                    'body_text_named_params' => [
                        ['param_name' => 'customer_name', 'example' => 'Suhail'],
                    ],
                ],
            ],
        ];

        $state = WhatsAppCloudService::extractTemplatePreviewState($components);

        $this->assertSame('Booking ABC123', $state['header']['display_text'] ?? null);
        $this->assertSame('Hi Suhail, we are following up.', $state['body_display']);
    }

    public function test_flat_positional_body_examples_still_work(): void
    {
        $components = [[
            'type' => 'BODY',
            'text' => 'Hello {{1}}',
            'example' => [
                'body_text' => ['Aisha'],
            ],
        ]];

        $state = WhatsAppCloudService::extractTemplatePreviewState($components);

        $this->assertSame('Hello Aisha', $state['body_display']);
    }
}
