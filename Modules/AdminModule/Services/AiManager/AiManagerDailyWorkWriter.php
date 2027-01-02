<?php

namespace Modules\AdminModule\Services\AiManager;

use Illuminate\Support\Facades\Log;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;

class AiManagerDailyWorkWriter
{
    public function __construct(
        private readonly WhatsAppGeminiSupportClient $gemini,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{summary: string, used_ai: bool}
     */
    public function writeTeam(array $payload): array
    {
        $plain = $this->plainTeam($payload);

        return $this->maybeAi(
            'You write a short end-of-day staff work report. Use only the facts provided. Do not invent names, counts, or issues. Start with one team count line. Then write a short block for each employee who worked. End with one line that names everyone who had no recorded work. For each worker cover quantity (leads, bookings, calls, WhatsApp), time and breaks, and quality (correct vs incorrect data, open issues). Put each fact on its own line starting with •. No greeting, no markdown headings.',
            $payload,
            $plain,
            1800,
        );
    }

    /**
     * @param  array<string, mixed>  $employee
     * @return array{summary: string, used_ai: bool}
     */
    public function writeEmployee(array $employee): array
    {
        $plain = $this->plainEmployee($employee);

        return $this->maybeAi(
            'You write a short end-of-day report for one employee. Use only the facts provided. Do not invent counts or issues. Start with one line naming the employee and whether they worked. Then put quantity, time and breaks, and quality on separate lines starting with •. No greeting, no markdown headings.',
            $employee,
            $plain,
            500,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function plainTeam(array $payload): string
    {
        $team = is_array($payload['team'] ?? null) ? $payload['team'] : [];
        $date = (string) ($payload['date_label'] ?? $payload['date'] ?? 'today');
        $lines = [
            'End of day work report for '.$date.': '.(int) ($team['worked'] ?? 0).' of '.(int) ($team['employees'] ?? 0).' employees worked.',
            '• Team: '.(int) ($team['leads_handled'] ?? 0).' leads, '.(int) ($team['bookings_handled'] ?? 0).' bookings, '.(int) ($team['calls'] ?? 0).' calls, '.(int) ($team['whatsapp_replies'] ?? 0).' WhatsApp replies',
            '• Quality: '.(int) ($team['incorrect_leads'] ?? 0).' leads and '.(int) ($team['incorrect_bookings'] ?? 0).' bookings still have open data issues, '.(int) ($team['open_findings'] ?? 0).' open findings',
        ];

        $idle = [];
        foreach (($payload['employees'] ?? []) as $employee) {
            if (! is_array($employee)) {
                continue;
            }
            if (empty($employee['worked'])) {
                $idle[] = (string) ($employee['name'] ?? 'Employee');
                continue;
            }
            $lines[] = '';
            $lines[] = $this->plainEmployee($employee);
        }
        if ($idle !== []) {
            $lines[] = '';
            $lines[] = '• No recorded work: '.implode(', ', $idle);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $employee
     */
    public function plainEmployee(array $employee): string
    {
        $name = (string) ($employee['name'] ?? 'Employee');
        $qty = is_array($employee['quantity'] ?? null) ? $employee['quantity'] : [];
        $time = is_array($employee['time'] ?? null) ? $employee['time'] : [];
        $quality = is_array($employee['quality'] ?? null) ? $employee['quality'] : [];
        $worked = ! empty($employee['worked']);

        $lines = [
            $name.($worked ? ' worked today.' : ' had no recorded work today.'),
            '• Quantity: '.(int) ($qty['leads_handled'] ?? 0).' leads handled, '.(int) ($qty['bookings_handled'] ?? 0).' bookings handled, '.(int) ($qty['calls'] ?? 0).' calls ('.(int) ($qty['calls_answered'] ?? 0).' answered), '.(int) ($qty['whatsapp_replies'] ?? 0).' WhatsApp replies, '.(int) ($qty['call_logs'] ?? 0).' call logs',
            '• Follow-ups: '.(int) ($qty['lead_followups_taken'] ?? 0).' lead, '.(int) ($qty['booking_followups_taken'] ?? 0).' booking',
            '• Time: worked '.($time['worked_label'] ?? '0m').', breaks '.($time['break_label'] ?? '0m').', away '.($time['away_label'] ?? '0m').(! empty($time['first_login']) ? ', first login '.$time['first_login'] : ''),
            '• Quality: '.(int) ($quality['correct_leads'] ?? 0).' leads correct, '.(int) ($quality['incorrect_leads'] ?? 0).' leads incorrect; '.(int) ($quality['correct_bookings'] ?? 0).' bookings correct, '.(int) ($quality['incorrect_bookings'] ?? 0).' bookings incorrect',
        ];

        if ((int) ($quality['lead_quality_scored'] ?? 0) > 0) {
            $lines[] = '• Lead data quality average '.(float) ($quality['lead_quality_avg'] ?? 0).' across '.(int) $quality['lead_quality_scored'].' leads ('.(int) ($quality['lead_quality_low'] ?? 0).' low)';
        }
        $lines[] = '• Open issues: '.(int) ($quality['open_findings'] ?? 0).' ('.(int) ($quality['critical_findings'] ?? 0).' critical, '.(int) ($quality['high_findings'] ?? 0).' high)';
        foreach (array_slice((array) ($quality['finding_titles'] ?? []), 0, 3) as $title) {
            $title = trim((string) $title);
            if ($title !== '') {
                $lines[] = '• Issue: '.$title;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array{summary: string, used_ai: bool}
     */
    private function maybeAi(string $system, array $facts, string $plain, int $maxTokens): array
    {
        if (! config('ai_manager.digest.use_ai') || (string) config('services.gemini.api_key') === '' || app(AiManagerTokenBudget::class)->exhausted()) {
            return ['summary' => $plain, 'used_ai' => false];
        }

        try {
            $text = $this->gemini->generatePlainText(
                $system,
                json_encode(['facts' => $facts, 'plain_fallback' => $plain], JSON_UNESCAPED_SLASHES) ?: $plain,
                null,
                $maxTokens,
                40,
            );
        } catch (\Throwable $e) {
            Log::warning('AI Manager daily work writer failed', ['error' => $e->getMessage()]);
            $text = null;
        }

        $text = trim((string) $text);
        if ($text === '' || ! $this->looksLikeBullets($text)) {
            return ['summary' => $plain, 'used_ai' => false];
        }

        app(AiManagerTokenBudget::class)->record('daily_work', AiManagerTokenBudget::estimate($text));

        return ['summary' => $text, 'used_ai' => true];
    }

    private function looksLikeBullets(string $text): bool
    {
        return str_contains($text, '•') || (bool) preg_match('/^\s*[-*]\s+/m', $text);
    }
}
