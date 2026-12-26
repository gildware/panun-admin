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
        $skipAudit = is_array($payload['call_wrapup_skips'] ?? null) ? $payload['call_wrapup_skips'] : [];
        $waSkipAudit = is_array($payload['call_whatsapp_skips'] ?? null) ? $payload['call_whatsapp_skips'] : [];
        $hasSkipAlert = $kind !== 'employee' && ! empty($skipAudit['has_alert']);
        $hasWaSkipAlert = $kind !== 'employee' && ! empty($waSkipAudit['has_alert']);

        if ($open === 0 && ! $hasSkipAlert && ! $hasWaSkipAlert) {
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
            if ($hasSkipAlert) {
                $flagged24h = (int) ($skipAudit['flagged_24h'] ?? 0);
                $total24h = (int) ($skipAudit['total_24h'] ?? 0);
                $lines[] = '• '.($flagged24h > 0 ? 'HIGH' : 'MEDIUM').' — Calls marked Not relevant (24h): '.$total24h.' total, '.$flagged24h.' flagged for review';
                foreach (($skipAudit['high_skip_employees'] ?? []) as $skipEmp) {
                    $lines[] = '• MEDIUM — '.($skipEmp['name'] ?? 'Employee').' marked '
                        .(int) ($skipEmp['skips_24h'] ?? 0).' Not relevant in 24h ('
                        .(int) ($skipEmp['skips_7d'] ?? 0).'/'.(int) ($skipEmp['wrapped_7d'] ?? 0).' = '
                        .(int) ($skipEmp['skip_rate_7d'] ?? 0).'% over 7d'
                        .((int) ($skipEmp['flagged_24h'] ?? 0) > 0 ? ', '.(int) $skipEmp['flagged_24h'].' flagged' : '')
                        .')';
                }
                foreach (array_slice((array) ($skipAudit['flagged_calls'] ?? []), 0, 5) as $flagged) {
                    $lines[] = '• HIGH — Flagged skip by '.($flagged['employee'] ?? 'Employee').' on '
                        .($flagged['phone'] ?? '—').' ('.($flagged['why_flagged'] ?? 'review').'): '
                        .($flagged['reason'] ?? '');
                }
            }
            if ($hasWaSkipAlert) {
                $lines[] = '• MEDIUM — Post-call WhatsApp updates (24h): '
                    .(int) ($waSkipAudit['sent_24h'] ?? 0).' sent, '
                    .(int) ($waSkipAudit['skipped_24h'] ?? 0).' skipped'
                    .((int) ($waSkipAudit['failed_24h'] ?? 0) > 0 ? ', '.(int) $waSkipAudit['failed_24h'].' failed' : '');
                foreach (($waSkipAudit['high_skip_employees'] ?? []) as $waEmp) {
                    $lines[] = '• MEDIUM — '.($waEmp['name'] ?? 'Employee').' skipped post-call WhatsApp '
                        .(int) ($waEmp['skipped_24h'] ?? 0).' time(s) in 24h ('
                        .(int) ($waEmp['skipped_7d'] ?? 0).'/'.(int) ($waEmp['eligible_7d'] ?? 0).' = '
                        .(int) ($waEmp['skip_rate_7d'] ?? 0).'% over 7d)';
                }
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
