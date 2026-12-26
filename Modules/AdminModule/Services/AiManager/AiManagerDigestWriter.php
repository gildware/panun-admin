<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\Log;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;

class AiManagerDigestWriter
{
    public function __construct(
        private readonly WhatsAppGeminiSupportClient $gemini,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{summary: string, used_ai: bool}
     */
    public function write(string $kind, array $payload): array
    {
        $plain = $this->plain($kind, $payload);
        if (! config('ai_manager.digest.use_ai') || (string) config('services.gemini.api_key') === '' || app(AiManagerTokenBudget::class)->exhausted()) {
            return ['summary' => $plain, 'used_ai' => false];
        }

        try {
            $text = $this->gemini->generatePlainText(
                'You write a short admin work digest as a bullet list. Use only the facts provided. Do not invent issues, names, or counts. Start with one short count line. Then put each fact on its own line starting with •. Include the severity word (critical, high, medium, or low) on every issue bullet. No paragraph, no greeting, no markdown headings.',
                $this->prompt($kind, $payload),
                null,
                700,
                30,
            );
        } catch (\Throwable $e) {
            Log::warning('AI Manager digest writer failed', ['error' => $e->getMessage()]);
            $text = null;
        }

        $text = trim((string) $text);
        if ($text === '' || ! $this->looksLikeBullets($text)) {
            return ['summary' => $plain, 'used_ai' => false];
        }

        app(AiManagerTokenBudget::class)->record('digest', AiManagerTokenBudget::estimate($text));

        return ['summary' => $text, 'used_ai' => true];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function plain(string $kind, array $payload): string
    {
        $open = (int) ($payload['open'] ?? 0);
        if ($open === 0) {
            return $kind === 'employee'
                ? 'You have no open AI Manager issues today.'
                : 'The team has no open AI Manager issues today.';
        }

        $lines = [];
        if ($kind === 'employee') {
            $lines[] = 'You have '.$open.' open '.($open === 1 ? 'issue' : 'issues').':';
        } else {
            $people = $payload['employees'] ?? [];
            $lines[] = 'Team digest: '.$open.' open issues across '.count($people).' people.';
            $lines[] = '• '.(int) ($payload['resolved_24h'] ?? 0).' closed in the last 24 hours';
            $lines[] = '• Resolution rate '.(int) ($payload['resolution_rate'] ?? 0).'%';
            $lines[] = '• '.(int) ($payload['open_over_24h'] ?? 0).' still open after 24 hours';
            if ((int) ($payload['escalated_to_super'] ?? 0) > 0) {
                $lines[] = '• '.(int) $payload['escalated_to_super'].' escalated to super-admin';
            }
            foreach ($people as $employee) {
                $lines[] = '• '.($employee['name'] ?? 'Employee').': '.(int) ($employee['open'] ?? 0).' open, '.(int) ($employee['critical'] ?? 0).' critical, '.(int) ($employee['high'] ?? 0).' high';
            }
        }

        $counts = $payload['counts'] ?? [];
        foreach (['critical', 'high', 'medium', 'low'] as $severity) {
            $count = (int) ($counts[$severity] ?? 0);
            if ($count > 0) {
                $lines[] = '• '.$count.' '.$severity;
            }
        }

        foreach (($payload['items'] ?? $payload['oldest'] ?? []) as $item) {
            $severity = strtolower((string) ($item['severity'] ?? ''));
            $title = trim((string) ($item['title'] ?? 'Issue'));
            $problem = trim((string) ($item['problem'] ?? ''));
            $line = '• '.($severity !== '' ? strtoupper($severity).' — ' : '').$title;
            if ($problem !== '') {
                $line .= ': '.$problem;
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function prompt(string $kind, array $payload): string
    {
        return json_encode([
            'digest_kind' => $kind,
            'facts' => $payload,
            'plain_fallback' => $this->plain($kind, $payload),
        ], JSON_UNESCAPED_SLASHES) ?: $this->plain($kind, $payload);
    }

    private function looksLikeBullets(string $text): bool
    {
        return str_contains($text, '•') || (bool) preg_match('/^\s*[-*]\s+/m', $text);
    }
}
