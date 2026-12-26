<?php

namespace Modules\WhatsAppModule\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppGeminiSupportClient
{
    public function __construct(
        protected WhatsAppAiRuntimeResolver $runtimeResolver
    ) {}

    /** @var list<string> */
    private const DEPRECATED_20_MODELS = [
        'gemini-2.0-flash',
        'gemini-2.0-flash-lite',
        'gemini-2.0-pro',
    ];

    /**
     * @param  list<array<string, mixed>>  $contents
     * @param  list<array<string, mixed>>  $functionDeclarations
     * @param  array{toolCallingConfig?: array{mode?: string, allowedFunctionNames?: list<string>}, temperature?: float}|null  $generateOptions
     * @return array{type: 'text', text: string}|array{type: 'function_calls', calls: list<array{name: string, args: array<string, mixed>, id?: string}>, parts: list<array<string, mixed>>}|array{type: 'blocked', reason: string}
     */
    public function generateTurn(
        string $systemText,
        array $contents,
        array $functionDeclarations,
        ?WhatsAppAiExecutionRecorder $recorder = null,
        ?string $modelOverride = null,
        ?int $maxOutputTokensOverride = null,
        ?int $httpTimeoutOverride = null,
        ?array $generateOptions = null,
    ): array {
        $t0 = microtime(true);
        $withTools = $functionDeclarations !== [];
        $turn = $this->generateTurnInternal(
            $systemText,
            $contents,
            $functionDeclarations,
            $modelOverride,
            $maxOutputTokensOverride,
            $httpTimeoutOverride,
            $generateOptions,
        );
        $ms = (int) round((microtime(true) - $t0) * 1000);

        if ($recorder !== null) {
            $detail = [
                'ms' => $ms,
                'with_tools' => $withTools,
                'turn_type' => $turn['type'],
                'reason' => $turn['type'] === 'blocked' ? ($turn['reason'] ?? null) : null,
                'contents_turns' => count($contents),
            ];
            if ($turn['type'] === 'text') {
                $detail['text_preview'] = mb_substr((string) ($turn['text'] ?? ''), 0, 240);
            }
            if ($turn['type'] === 'function_calls' && isset($turn['calls'])) {
                $detail['tools_called'] = array_map(static fn (array $c): string => (string) ($c['name'] ?? ''), $turn['calls']);
            }
            $stepStatus = $turn['type'] === 'blocked' ? 'fail' : 'ok';
            $recorder->step('gemini.generate_turn', 'Gemini generateContent', $stepStatus, $detail);
        }

        return $turn;
    }

    /**
     * Single user turn, no tools — for template localization and similar short tasks.
     */
    public function generatePlainText(
        string $systemText,
        string $userText,
        ?WhatsAppAiExecutionRecorder $recorder = null,
        ?int $maxOutputTokensOverride = null,
        ?int $httpTimeoutOverride = null,
    ): ?string {
        $t0 = microtime(true);
        $turn = $this->generateTurnInternal(
            $systemText,
            [['role' => 'user', 'parts' => [['text' => $userText]]]],
            [],
            null,
            $maxOutputTokensOverride,
            $httpTimeoutOverride,
        );
        $ms = (int) round((microtime(true) - $t0) * 1000);

        if ($recorder !== null) {
            $detail = [
                'ms' => $ms,
                'turn_type' => $turn['type'],
                'reason' => $turn['type'] === 'blocked' ? ($turn['reason'] ?? null) : null,
            ];
            if ($turn['type'] === 'text') {
                $detail['text_preview'] = mb_substr((string) ($turn['text'] ?? ''), 0, 240);
            }
            $stepStatus = $turn['type'] === 'blocked' ? 'fail' : 'ok';
            $recorder->step('gemini.localize_plain', 'Gemini plain text (localization)', $stepStatus, $detail);
        }

        if ($turn['type'] !== 'text') {
            return null;
        }

        $out = trim((string) ($turn['text'] ?? ''));

        return $out === '' ? null : $out;
    }

    /**
     * @return list<string>
     */
    private function modelCandidates(?string $modelOverride = null): array
    {
        $primary = $this->normalizeGeminiModelId(
            $modelOverride ?? $this->runtimeResolver->geminiModel()
        );

        $ordered = [];
        if (in_array($primary, self::DEPRECATED_20_MODELS, true)) {
            Log::warning('WHATSAPP_GEMINI_MODEL points at a deprecated Gemini 2.0 model (often HTTP 404). Trying gemini-2.5-flash first.', [
                'configured' => $primary,
            ]);
            $ordered[] = 'gemini-2.5-flash';
        }
        $ordered[] = $primary;

        $fallbacks = [
            'gemini-2.5-flash',
            'gemini-2.5-flash-lite',
            'gemini-flash-latest',
            'gemini-1.5-flash',
        ];

        return array_values(array_unique(array_merge($ordered, $fallbacks)));
    }

    private function normalizeGeminiModelId(string $model): string
    {
        $m = trim($model);
        if ($m === '') {
            return 'gemini-2.5-flash';
        }
        if (str_starts_with($m, 'models/')) {
            $m = substr($m, strlen('models/'));
        }

        return $m;
    }

    /**
     * @param  list<array<string, mixed>>  $contents
     * @param  list<array<string, mixed>>  $functionDeclarations
     * @param  array{toolCallingConfig?: array{mode?: string, allowedFunctionNames?: list<string>}, temperature?: float}|null  $generateOptions
     * @return array{type: 'text', text: string}|array{type: 'function_calls', calls: list<array{name: string, args: array<string, mixed>, id?: string}>, parts: list<array<string, mixed>>}|array{type: 'blocked', reason: string}
     */
    private function generateTurnInternal(
        string $systemText,
        array $contents,
        array $functionDeclarations,
        ?string $modelOverride = null,
        ?int $maxOutputTokensOverride = null,
        ?int $httpTimeoutOverride = null,
        ?array $generateOptions = null,
    ): array {
        $key = (string) config('services.gemini.api_key');
        if ($key === '') {
            return ['type' => 'blocked', 'reason' => 'missing_api_key'];
        }

        $maxOut = $maxOutputTokensOverride ?? (int) config('whatsappmodule.gemini_max_output_tokens', 896);
        $temp = array_key_exists('temperature', $generateOptions ?? [])
            ? (float) $generateOptions['temperature']
            : (float) config('whatsappmodule.gemini_temperature', 0.35);
        $gen = [
            'maxOutputTokens' => $maxOut,
            'temperature' => $temp,
        ];
        $body = [
            'systemInstruction' => [
                'parts' => [['text' => $systemText]],
            ],
            'contents' => $this->normalizeContents($contents),
            'generationConfig' => $gen,
        ];
        if ($functionDeclarations !== []) {
            $body['tools'] = [
                ['functionDeclarations' => $functionDeclarations],
            ];
            $calling = is_array($generateOptions['toolCallingConfig'] ?? null)
                ? $generateOptions['toolCallingConfig']
                : [];
            $mode = strtoupper(trim((string) ($calling['mode'] ?? 'AUTO')));
            if (!in_array($mode, ['AUTO', 'ANY', 'NONE'], true)) {
                $mode = 'AUTO';
            }
            $fnConfig = ['mode' => $mode];
            $allowed = $calling['allowedFunctionNames'] ?? null;
            if (is_array($allowed) && $allowed !== []) {
                $fnConfig['allowedFunctionNames'] = array_values(array_filter(array_map('strval', $allowed)));
            }
            $body['toolConfig'] = [
                'functionCallingConfig' => $fnConfig,
            ];
        }

        $candidates = $this->modelCandidates($modelOverride);
        $last404Body = '';
        $retryableFailure = null;

        try {
            foreach ($candidates as $model) {
                $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
                    . rawurlencode($model)
                    . ':generateContent';

                $timeout = $httpTimeoutOverride ?? (int) config('whatsappmodule.gemini_http_timeout', 32);
                $response = Http::timeout($timeout)
                    ->withQueryParameters(['key' => $key])
                    ->acceptJson()
                    ->post($url, $body);

                if ($response->status() === 404) {
                    $last404Body = mb_substr($response->body(), 0, 800);
                    Log::info('Gemini generateContent 404 for model; trying next candidate', [
                        'model' => $model,
                        'body_preview' => $last404Body,
                    ]);

                    continue;
                }

                if ($response->failed()) {
                    $snippet = mb_substr($response->body(), 0, 2500);
                    Log::warning('Gemini generateContent failed', [
                        'model' => $model,
                        'status' => $response->status(),
                        'body' => $snippet,
                    ]);

                    $failure = $this->blockedHttpFailure($response->status(), $response->json(), $snippet);

                    // Quota is metered per model and overload is transient, so a different
                    // candidate can still succeed. Auth/request errors will not, so fail fast.
                    if (in_array($response->status(), [429, 503], true)) {
                        $retryableFailure = $failure;

                        continue;
                    }

                    return $failure;
                }

                return $this->parseGenerateContentSuccess($response->json(), $model);
            }

            if ($retryableFailure !== null) {
                Log::warning('Gemini generateContent: every model candidate was rate limited or overloaded', [
                    'tried' => $candidates,
                    'reason' => $retryableFailure['reason'] ?? '',
                ]);

                return $retryableFailure;
            }

            Log::warning('Gemini generateContent: all model candidates returned 404', [
                'tried' => $candidates,
                'last_body_preview' => $last404Body,
            ]);

            return [
                'type' => 'blocked',
                'reason' => 'http_404_all_models',
                'message' => $this->extractApiErrorMessage(null, $last404Body)
                    ?: 'All Gemini model candidates returned HTTP 404.',
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini exception', ['error' => $e->getMessage()]);

            return [
                'type' => 'blocked',
                'reason' => 'exception',
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Unexpected Gemini client exception.',
            ];
        }
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{type: 'blocked', reason: string, message: string, status?: int}
     */
    private function blockedHttpFailure(int $status, ?array $json, string $rawBody): array
    {
        $message = $this->extractApiErrorMessage($json, $rawBody);
        if ($message === '') {
            $message = 'Gemini HTTP '.$status.' with no error message in the response body.';
        }

        return [
            'type' => 'blocked',
            'reason' => 'http_'.$status,
            'message' => $message,
            'status' => $status,
        ];
    }

    /**
     * Prefer Gemini's own error.message; fall back to a short raw body snippet.
     *
     * @param  array<string, mixed>|null  $json
     */
    private function extractApiErrorMessage(?array $json, string $rawBody = ''): string
    {
        if (is_array($json) && isset($json['error']) && is_array($json['error'])) {
            $msg = trim((string) ($json['error']['message'] ?? ''));
            $status = trim((string) ($json['error']['status'] ?? ''));
            $code = $json['error']['code'] ?? null;
            if ($msg !== '') {
                $suffix = [];
                if ($status !== '') {
                    $suffix[] = $status;
                }
                if (is_numeric($code)) {
                    $suffix[] = 'HTTP '.(string) $code;
                }

                return $suffix === [] ? $msg : $msg.' ['.implode(', ', $suffix).']';
            }
        }

        $raw = trim($rawBody);
        if ($raw === '') {
            return '';
        }

        return mb_substr($raw, 0, 400);
    }

    /**
     * Replay the model parts exactly as Gemini returned them, including thought signatures.
     *
     * @param  array{calls?: list<array<string, mixed>>, parts?: list<array<string, mixed>>}  $turn
     * @return list<array<string, mixed>>
     */
    public function modelPartsFromTurn(array $turn): array
    {
        if (isset($turn['parts']) && is_array($turn['parts']) && $turn['parts'] !== []) {
            return $this->normalizeModelParts($turn['parts']);
        }

        $parts = [];
        foreach ($turn['calls'] ?? [] as $call) {
            if (! is_array($call)) {
                continue;
            }
            $functionCall = [
                'name' => (string) ($call['name'] ?? ''),
                'args' => $this->jsonObject($call['args'] ?? []),
            ];
            if (! empty($call['id'])) {
                $functionCall['id'] = (string) $call['id'];
            }
            $parts[] = ['functionCall' => $functionCall];
        }

        return $parts;
    }

    /**
     * Function calls this app injects itself were not produced by Gemini, so they have no signature.
     *
     * @param  list<array{name: string, args?: array<string, mixed>}>  $calls
     * @return list<array<string, mixed>>
     */
    public function syntheticModelFunctionCalls(array $calls): array
    {
        $parts = [];
        foreach (array_values($calls) as $index => $call) {
            $part = [
                'functionCall' => [
                    'name' => (string) ($call['name'] ?? ''),
                    'args' => $this->jsonObject($call['args'] ?? []),
                ],
            ];
            if ($index === 0) {
                $part['thoughtSignature'] = 'skip_thought_signature_validator';
            }
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $call
     * @param  array<string, mixed>  $result
     * @return array{functionResponse: array<string, mixed>}
     */
    public function functionResponsePart(array $call, array $result): array
    {
        $response = [
            'name' => (string) ($call['name'] ?? ''),
            'response' => $result,
        ];
        if (! empty($call['id'])) {
            $response['id'] = (string) $call['id'];
        }

        return ['functionResponse' => $response];
    }

    /**
     * Gemini rejects functionCall.args when PHP encodes an empty object as [].
     * Laravel decodes {} as [], so replayed tool turns must turn those back into objects.
     *
     * @param  list<array<string, mixed>>  $contents
     * @return list<array<string, mixed>>
     */
    private function normalizeContents(array $contents): array
    {
        foreach ($contents as &$content) {
            if (! is_array($content) || ! isset($content['parts']) || ! is_array($content['parts'])) {
                continue;
            }
            $content['parts'] = $this->normalizeModelParts($content['parts']);
        }
        unset($content);

        return array_values($contents);
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @return list<array<string, mixed>>
     */
    private function normalizeModelParts(array $parts): array
    {
        $normalized = [];
        foreach ($parts as $part) {
            if (! is_array($part)) {
                continue;
            }
            if (isset($part['functionCall']) && is_array($part['functionCall'])) {
                $part['functionCall']['args'] = $this->jsonObject($part['functionCall']['args'] ?? []);
            }
            $normalized[] = $part;
        }

        return $normalized;
    }

    private function jsonObject(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $value = (array) $value;
        }
        if (! is_array($value)) {
            return $value;
        }
        if ($value === [] || ! array_is_list($value)) {
            $object = new \stdClass();
            foreach ($value as $key => $item) {
                $object->{(string) $key} = $this->jsonObject($item);
            }

            return $object;
        }

        return array_map(fn ($item) => $this->jsonObject($item), $value);
    }

    /**
     * @param  array<string, mixed>|null  $json
     * @return array{type: 'text', text: string}|array{type: 'function_calls', calls: list<array{name: string, args: array<string, mixed>, id?: string}>, parts: list<array<string, mixed>>}|array{type: 'blocked', reason: string}
     */
    private function parseGenerateContentSuccess(?array $json, string $modelUsed): array
    {
        if (!is_array($json)) {
            return ['type' => 'blocked', 'reason' => 'invalid_json'];
        }

        if (isset($json['error']) && is_array($json['error'])) {
            $exact = $this->extractApiErrorMessage($json);
            $msg = (string) ($json['error']['message'] ?? 'error');
            Log::warning('Gemini API error in response body', [
                'model' => $modelUsed,
                'error' => $json['error'],
            ]);

            return [
                'type' => 'blocked',
                'reason' => 'api_'.mb_substr($msg, 0, 120),
                'message' => $exact !== '' ? $exact : $msg,
            ];
        }

        $feedback = $json['promptFeedback'] ?? null;
        if (is_array($feedback)) {
            $br = $feedback['blockReason'] ?? '';
            if (is_string($br) && $br !== '' && $br !== 'BLOCK_REASON_UNSPECIFIED') {
                Log::info('Gemini promptFeedback block', ['blockReason' => $br]);

                return ['type' => 'blocked', 'reason' => 'prompt_' . $br];
            }
        }

        $candidate = $json['candidates'][0] ?? null;
        if (!is_array($candidate)) {
            Log::warning('Gemini no candidates', [
                'model' => $modelUsed,
                'keys' => array_keys($json),
            ]);

            return ['type' => 'blocked', 'reason' => 'no_candidate'];
        }

        $finish = (string) ($candidate['finishReason'] ?? '');
        $okFinishes = ['', 'STOP', 'MAX_TOKENS'];

        $parts = $candidate['content']['parts'] ?? null;
        if (!is_array($parts)) {
            if ($finish !== '' && !in_array($finish, $okFinishes, true)) {
                return ['type' => 'blocked', 'reason' => 'finish_' . $finish];
            }

            Log::warning('Gemini candidate missing content.parts', [
                'model' => $modelUsed,
                'finishReason' => $finish,
                'candidate_keys' => array_keys($candidate),
            ]);

            // STOP with empty/missing parts happens intermittently with tool calling; treat as empty text so callers can retry.
            return ['type' => 'text', 'text' => ''];
        }

        $calls = [];
        $texts = [];
        $modelParts = [];
        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }
            $modelParts[] = $part;
            if (isset($part['functionCall']['name'])) {
                $fn = $part['functionCall'];
                $rawArgs = $fn['args'] ?? null;
                if (is_array($rawArgs)) {
                    $args = $rawArgs;
                } elseif (is_string($rawArgs) && $rawArgs !== '') {
                    $decoded = json_decode($rawArgs, true);
                    $args = is_array($decoded) ? $decoded : [];
                } else {
                    $args = [];
                }
                $call = [
                    'name' => (string) $fn['name'],
                    'args' => $args,
                ];
                if (! empty($fn['id'])) {
                    $call['id'] = (string) $fn['id'];
                }
                $calls[] = $call;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $texts[] = $part['text'];
            }
        }

        if ($calls !== []) {
            return ['type' => 'function_calls', 'calls' => $calls, 'parts' => $modelParts];
        }

        $merged = trim(implode("\n", $texts));

        if ($merged === '' && $finish !== '' && !in_array($finish, $okFinishes, true)) {
            Log::info('Gemini empty text with finishReason', ['finishReason' => $finish]);

            return ['type' => 'blocked', 'reason' => 'finish_' . $finish];
        }

        if ($finish !== '' && !in_array($finish, $okFinishes, true)) {
            Log::info('Gemini finishReason', ['reason' => $finish]);
        }

        return ['type' => 'text', 'text' => $merged];
    }
}
