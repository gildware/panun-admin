<?php

namespace Tests\Unit;

use Modules\AdminModule\Services\AdminAiTextImproviseService;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;
use Tests\TestCase;

class AdminAiTextImproviseServiceTest extends TestCase
{
    public function test_it_improves_text_and_preserves_structured_and_display_mentions(): void
    {
        config(['services.gemini.api_key' => 'test-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        $capturedUserPrompt = null;
        $capturedSystemPrompt = null;

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->expects($this->once())
            ->method('generateTurn')
            ->willReturnCallback(function (string $system, array $contents) use (&$capturedUserPrompt, &$capturedSystemPrompt): array {
                $capturedSystemPrompt = $system;
                $capturedUserPrompt = (string) ($contents[0]['parts'][0]['text'] ?? '');

                return [
                    'type' => 'text',
                    'text' => '__PK_TAG_0__ please check with __PK_TAG_1__. Customer wants AC service tomorrow at 10 AM.',
                ];
            });

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise(
            '@[Tariq Ahmad](staff:1111-2222) plz chek with @Provider:Cool Air cust wants ac srvce tomorow 10am',
            AdminAiTextImproviseService::CONTEXT_COMMENT,
            ['@Provider:Cool Air']
        );

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['changed']);
        $this->assertSame(
            '@[Tariq Ahmad](staff:1111-2222) please check with @Provider:Cool Air. Customer wants AC service tomorrow at 10 AM.',
            $result['improved_text']
        );
        $this->assertStringContainsString('__PK_TAG_0__', (string) $capturedUserPrompt);
        $this->assertStringContainsString('__PK_TAG_1__', (string) $capturedUserPrompt);
        $this->assertStringNotContainsString('1111-2222', (string) $capturedUserPrompt);
        $this->assertStringContainsString('internal staff comment', (string) $capturedSystemPrompt);
    }

    public function test_it_recovers_protected_mention_if_model_drops_placeholder(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->method('generateTurn')->willReturn([
            'type' => 'text',
            'text' => 'Please follow up with the customer today.',
        ]);

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise(
            '@[Aamir](staff:abc-123) plz folow up with custmer today',
            AdminAiTextImproviseService::CONTEXT_COMMENT
        );

        $this->assertTrue($result['ok']);
        $this->assertSame('@[Aamir](staff:abc-123) Please follow up with the customer today.', $result['improved_text']);
    }

    public function test_it_strips_accidental_wrapping_quotes_and_code_fences(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->method('generateTurn')->willReturn([
            'type' => 'text',
            'text' => "```\n\"Customer confirmed the appointment for 4 PM.\"\n```",
        ]);

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise('custmer confrmed apointment 4pm', AdminAiTextImproviseService::CONTEXT_COMMENT);

        $this->assertTrue($result['ok']);
        $this->assertSame('Customer confirmed the appointment for 4 PM.', $result['improved_text']);
    }

    public function test_it_returns_503_when_api_key_is_missing(): void
    {
        config(['services.gemini.api_key' => '']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->expects($this->never())->method('generateTurn');

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise('custmer called regarding plumber', AdminAiTextImproviseService::CONTEXT_COMMENT);

        $this->assertFalse($result['ok']);
        $this->assertSame(503, $result['status']);
    }

    public function test_it_maps_rate_limit_to_429(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->method('generateTurn')->willReturn([
            'type' => 'blocked',
            'reason' => 'http_429',
        ]);

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise('custmer called regarding plumber', AdminAiTextImproviseService::CONTEXT_COMMENT);

        $this->assertFalse($result['ok']);
        $this->assertSame(429, $result['status']);
    }

    public function test_it_rejects_too_short_input(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->expects($this->never())->method('generateTurn');

        $service = new AdminAiTextImproviseService($mockGemini);
        $result = $service->improvise(' a ', AdminAiTextImproviseService::CONTEXT_COMMENT);

        $this->assertFalse($result['ok']);
        $this->assertSame(422, $result['status']);
    }

    public function test_it_supports_customer_message_and_hr_note_contexts(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $prompts = [];
        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->expects($this->exactly(2))
            ->method('generateTurn')
            ->willReturnCallback(function (string $system) use (&$prompts): array {
                $prompts[] = $system;

                return ['type' => 'text', 'text' => 'Polished message.'];
            });

        $service = new AdminAiTextImproviseService($mockGemini);
        $r1 = $service->improvise('srry for delay team is on way', AdminAiTextImproviseService::CONTEXT_CUSTOMER_MESSAGE);
        $r2 = $service->improvise('called 5 leads and updated bookings', AdminAiTextImproviseService::CONTEXT_HR_NOTE);

        $this->assertTrue($r1['ok']);
        $this->assertTrue($r2['ok']);
        $this->assertStringContainsString('customer-facing', $prompts[0]);
        $this->assertStringContainsString('HR note', $prompts[1]);
    }
}
