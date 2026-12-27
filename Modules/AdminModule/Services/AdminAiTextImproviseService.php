<?php

namespace Modules\AdminModule\Services;

use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;

class AdminAiTextImproviseService
{
    public const CONTEXT_GENERAL = 'general';

    public const CONTEXT_COMMENT = 'comment';

    public const CONTEXT_CALL_DESCRIPTION = 'call_description';

    public const CONTEXT_CALL_WRAPUP = 'call_wrapup';

    public const CONTEXT_LEAD_DESCRIPTION = 'lead_description';

    public const CONTEXT_BOOKING_DESCRIPTION = 'booking_description';

    public const CONTEXT_FOLLOWUP_REMARKS = 'followup_remarks';

    public const CONTEXT_TASK_DESCRIPTION = 'task_description';

    public const CONTEXT_CUSTOMER_MESSAGE = 'customer_message';

    public const CONTEXT_HR_NOTE = 'hr_note';

    /** @var list<string> */
    public const CONTEXTS = [
        self::CONTEXT_GENERAL,
        self::CONTEXT_COMMENT,
        self::CONTEXT_CALL_DESCRIPTION,
        self::CONTEXT_CALL_WRAPUP,
        self::CONTEXT_LEAD_DESCRIPTION,
        self::CONTEXT_BOOKING_DESCRIPTION,
        self::CONTEXT_FOLLOWUP_REMARKS,
        self::CONTEXT_TASK_DESCRIPTION,
        self::CONTEXT_CUSTOMER_MESSAGE,
        self::CONTEXT_HR_NOTE,
    ];

    private const MENTION_TOKEN_PATTERN = '/@\[[^\]]*\]\((?:staff|customer|provider|booking|service|lead):[A-Za-z0-9\-]{1,36}\)/i';

    private const MAX_OUTPUT_CHARS = 5000;

    public function __construct(
        private readonly WhatsAppGeminiSupportClient $gemini,
    ) {}

    /**
     * @param  array<int, string>  $preserveTokens
     * @return array{ok: true, improved_text: string, changed: bool}|array{ok: false, error: string, status: int}
     */
    public function improvise(string $text, string $context = self::CONTEXT_GENERAL, array $preserveTokens = []): array
    {
        $normalized = $this->normalizeInput($text);
        if (mb_strlen($normalized) < 2) {
            return [
                'ok' => false,
                'error' => 'Please enter at least a few characters to improvise.',
                'status' => 422,
            ];
        }

        if ((string) config('services.gemini.api_key') === '') {
            return [
                'ok' => false,
                'error' => 'AI text improvise is not configured yet (missing Gemini API key).',
                'status' => 503,
            ];
        }

        $safeContext = in_array($context, self::CONTEXTS, true) ? $context : self::CONTEXT_GENERAL;
        [$maskedText, $placeholderMap] = $this->protectTokens($normalized, $preserveTokens);

        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $turn = $this->gemini->generateTurn(
            $this->buildSystemPrompt($safeContext),
            [['role' => 'user', 'parts' => [['text' => $this->buildUserPrompt($maskedText)]]]],
            [],
            null,
            $model,
            1024,
            25,
            ['temperature' => 0.2],
        );

        if (($turn['type'] ?? '') !== 'text') {
            return $this->mapFailure($turn);
        }

        $rawOutput = (string) ($turn['text'] ?? '');
        $cleaned = $this->cleanModelOutput($rawOutput, $normalized);
        if ($cleaned === '') {
            return [
                'ok' => false,
                'error' => 'AI returned an empty response. Please try again.',
                'status' => 502,
            ];
        }

        $restored = $this->restoreTokens($cleaned, $placeholderMap, $maskedText);
        if (mb_strlen($restored) > self::MAX_OUTPUT_CHARS) {
            $restored = rtrim(mb_substr($restored, 0, self::MAX_OUTPUT_CHARS));
        }

        return [
            'ok' => true,
            'improved_text' => $restored,
            'changed' => $restored !== $normalized,
        ];
    }

    private function normalizeInput(string $text): string
    {
        $clean = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;
        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        return trim($clean);
    }

    /**
     * Protect structured mention tokens and registered display tags with placeholders
     * so the model never alters IDs, brackets, or tagged entity names.
     *
     * @param  array<int, string>  $preserveTokens
     * @return array{0: string, 1: array<string, string>}
     */
    private function protectTokens(string $text, array $preserveTokens): array
    {
        $map = [];
        $index = 0;

        $masked = preg_replace_callback(
            self::MENTION_TOKEN_PATTERN,
            static function (array $matches) use (&$map, &$index): string {
                $placeholder = '__PK_TAG_'.$index.'__';
                $map[$placeholder] = $matches[0];
                $index++;

                return $placeholder;
            },
            $text
        ) ?? $text;

        $extras = [];
        foreach ($preserveTokens as $token) {
            if (! is_string($token)) {
                continue;
            }
            $trimmed = trim($token);
            if ($trimmed !== '' && mb_strlen($trimmed) <= 200) {
                $extras[$trimmed] = true;
            }
        }

        $extraList = array_keys($extras);
        usort($extraList, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($extraList as $token) {
            if (! str_contains($masked, $token)) {
                continue;
            }
            $placeholder = '__PK_TAG_'.$index.'__';
            $map[$placeholder] = $token;
            $index++;
            $masked = str_replace($token, $placeholder, $masked);
        }

        return [$masked, $map];
    }

    /**
     * @param  array<string, string>  $placeholderMap
     */
    private function restoreTokens(string $output, array $placeholderMap, string $maskedInput): string
    {
        if ($placeholderMap === []) {
            return $output;
        }

        $result = $output;
        $missingPrefix = [];
        $missingSuffix = [];

        foreach ($placeholderMap as $placeholder => $originalToken) {
            if (str_contains($result, $placeholder)) {
                $result = str_replace($placeholder, $originalToken, $result);
            } elseif (str_starts_with(ltrim($maskedInput), $placeholder)) {
                $missingPrefix[] = $originalToken;
            } else {
                $missingSuffix[] = $originalToken;
            }
        }

        if ($missingPrefix !== []) {
            $result = implode(' ', $missingPrefix).' '.$result;
        }
        if ($missingSuffix !== []) {
            $result = $result.' '.implode(' ', $missingSuffix);
        }

        return trim($result);
    }

    private function cleanModelOutput(string $rawOutput, string $originalInput): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($rawOutput));

        if (preg_match('/^```(?:[a-zA-Z0-9_-]+)?\n([\s\S]*?)\n```$/', $text, $matches)) {
            $text = trim($matches[1]);
        }

        $originalQuoted = (str_starts_with($originalInput, '"') && str_ends_with($originalInput, '"'))
            || (str_starts_with($originalInput, "'") && str_ends_with($originalInput, "'"));

        if (! $originalQuoted && mb_strlen($text) >= 2) {
            $first = mb_substr($text, 0, 1);
            $last = mb_substr($text, -1);
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $inner = trim(mb_substr($text, 1, mb_strlen($text) - 2));
                if ($inner !== '') {
                    $text = $inner;
                }
            }
        }

        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function buildSystemPrompt(string $context): string
    {
        $contextHint = match ($context) {
            self::CONTEXT_COMMENT => 'Context: An internal staff comment on a CRM lead, booking, or task. Keep it concise, clear, and easy for teammates to scan.',
            self::CONTEXT_CALL_DESCRIPTION => 'Context: A call log description summarizing what was discussed on a phone call. Keep it factual, clear, and easy to review.',
            self::CONTEXT_CALL_WRAPUP => 'Context: Post-call wrap-up remarks recorded by an operations agent. Keep it factual, structured, and concise.',
            self::CONTEXT_LEAD_DESCRIPTION => 'Context: A customer or provider lead service description / remarks. Keep requirements, location, and expectations crystal clear.',
            self::CONTEXT_BOOKING_DESCRIPTION => 'Context: A service booking description / notes. Keep scope, instructions, and customer details clear and accurate.',
            self::CONTEXT_FOLLOWUP_REMARKS => 'Context: Follow-up remarks logged after contacting a customer or provider. Keep outcomes and next steps clear.',
            self::CONTEXT_TASK_DESCRIPTION => 'Context: An internal task ticket description. Keep requirements and action items cleanly formatted.',
            self::CONTEXT_CUSTOMER_MESSAGE => 'Context: A customer-facing or provider-facing message (WhatsApp, SMS, or notification). Keep it polite, warm, natural, clear, and concise.',
            self::CONTEXT_HR_NOTE => 'Context: An internal staff HR note (timesheet description, leave reason, or away explanation). Keep it factual, clear, and professional.',
            default => 'Context: An internal operations note / description in a home-services admin CRM.',
        };

        return <<<PROMPT
You are a writing editor for an internal home-services operations CRM (Panun Kaergar).
{$contextHint}

Your job:
- Fix spelling mistakes, typos, grammar, punctuation, capitalization, and sentence flow.
- Improve readability and formatting while keeping the note natural, concise, and professional.
- Preserve ALL original facts, names, phone numbers, dates, times, amounts, addresses, local place names, service names, and IDs exactly as given.
- NEVER invent new details, promises, times, prices, or actions that were not in the input.
- Preserve every placeholder token like __PK_TAG_0__, __PK_TAG_1__, etc., and any @mentions or @Staff:/@Provider:/@Service: tags EXACTLY verbatim in their natural place.
- Keep the same intent and roughly similar length. If the input is written in broken English or casual shorthand/Hinglish notes, rewrite it into clean, clear English while preserving all names and facts. If the input is entirely in another script (such as Urdu/Hindi Devanagari), fix grammar and formatting in that same language.
- Formatting rules:
  - For short 1-2 sentence notes, output a clean plain paragraph (no headings, no unnecessary bullets).
  - Use simple "- " bullet points or short line breaks ONLY when the input clearly contains multiple distinct points, items, or steps.
  - Do NOT use markdown headings (#), bold (**), or code blocks.
- Output ONLY the improved text itself. No preamble, no explanation, no surrounding quotes.
PROMPT;
    }

    private function buildUserPrompt(string $maskedText): string
    {
        return "Improve the spelling, grammar, punctuation, and formatting of the following text. Return only the improved text:\n\n".$maskedText;
    }

    /**
     * @param  array<string, mixed>  $turn
     * @return array{ok: false, error: string, status: int}
     */
    private function mapFailure(array $turn): array
    {
        $reason = (string) ($turn['reason'] ?? 'blocked');

        if ($reason === 'missing_api_key') {
            return [
                'ok' => false,
                'error' => 'AI text improvise is not configured yet (missing Gemini API key).',
                'status' => 503,
            ];
        }

        if ($reason === 'http_429' || str_contains(strtolower($reason), 'quota') || str_contains(strtolower($reason), 'rate')) {
            return [
                'ok' => false,
                'error' => 'AI is temporarily busy (rate limit reached). Please try again in a moment.',
                'status' => 429,
            ];
        }

        return [
            'ok' => false,
            'error' => 'Could not improvise text right now. Please try again.',
            'status' => 502,
        ];
    }
}
