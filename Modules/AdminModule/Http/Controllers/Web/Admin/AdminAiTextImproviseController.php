<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\AdminModule\Services\AdminAiTextImproviseService;

class AdminAiTextImproviseController extends Controller
{
    public function __construct(
        private readonly AdminAiTextImproviseService $improviseService,
    ) {}

    public function improvise(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'min:2', 'max:5000'],
            'context' => ['nullable', 'string', Rule::in(AdminAiTextImproviseService::CONTEXTS)],
            'preserve_tokens' => ['nullable', 'array', 'max:30'],
            'preserve_tokens.*' => ['string', 'max:200'],
        ]);

        $result = $this->improviseService->improvise(
            (string) $validated['text'],
            (string) ($validated['context'] ?? AdminAiTextImproviseService::CONTEXT_GENERAL),
            is_array($validated['preserve_tokens'] ?? null) ? $validated['preserve_tokens'] : [],
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => (string) ($result['error'] ?? 'Could not improvise text right now.'),
            ], (int) ($result['status'] ?? 502));
        }

        return response()->json([
            'ok' => true,
            'improved_text' => (string) $result['improved_text'],
            'changed' => (bool) ($result['changed'] ?? true),
        ]);
    }
}
