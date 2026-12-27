<?php

namespace Tests\Feature;

use Modules\AdminModule\Http\Middleware\AdminMiddleware;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;
use Tests\TestCase;

class AdminAiTextImproviseEndpointTest extends TestCase
{
    public function test_guest_cannot_access_improvise_endpoint(): void
    {
        $response = $this->postJson(route('admin.ai.improvise-text'), [
            'text' => 'custmer want ac service',
            'context' => 'comment',
        ]);

        $response->assertStatus(401);
    }

    public function test_improvise_endpoint_validates_and_returns_improved_text(): void
    {
        config(['services.gemini.api_key' => 'test-key']);

        $mockGemini = $this->createMock(WhatsAppGeminiSupportClient::class);
        $mockGemini->expects($this->once())
            ->method('generateTurn')
            ->willReturn([
                'type' => 'text',
                'text' => 'Customer requested AC servicing tomorrow morning at 10 AM.',
            ]);

        $this->app->instance(WhatsAppGeminiSupportClient::class, $mockGemini);

        $response = $this->withoutMiddleware([AdminMiddleware::class])
            ->postJson(route('admin.ai.improvise-text'), [
                'text' => 'custmer reqsted ac srvicing tomorow mrning 10am',
                'context' => 'comment',
                'preserve_tokens' => [],
            ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'improved_text' => 'Customer requested AC servicing tomorrow morning at 10 AM.',
                'changed' => true,
            ]);
    }

    public function test_improvise_endpoint_rejects_invalid_context_and_empty_text(): void
    {
        $response = $this->withoutMiddleware([AdminMiddleware::class])
            ->postJson(route('admin.ai.improvise-text'), [
                'text' => '',
                'context' => 'invalid_ctx',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['text', 'context']);
    }
}
