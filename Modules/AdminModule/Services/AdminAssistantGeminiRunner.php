<?php

namespace Modules\AdminModule\Services;

use Illuminate\Support\Facades\Log;
use Modules\AdminModule\Services\Assistant\AdminAssistantAccess;
use Modules\AdminModule\Services\Assistant\AdminAssistantToolService;
use Modules\AdminModule\Services\Assistant\AdminKnowledgeService;
use Modules\UserManagement\Entities\User;
use Modules\WhatsAppModule\Services\WhatsAppGeminiSupportClient;

class AdminAssistantGeminiRunner
{
    public function __construct(
        private readonly WhatsAppGeminiSupportClient $gemini,
        private readonly AdminAssistantToolService $tools,
        private readonly AdminAssistantSessionService $session,
        private readonly AdminKnowledgeService $knowledge,
    ) {}

    /**
     * @param  array{url?: string, route?: string, entity_type?: string, entity_id?: string}  $page
     * @return array{ok: bool, reply?: string, error?: string}
     */
    public function chat(User $user, string $message, array $page = []): array
    {
        \Modules\AdminModule\Services\AiManager\AiManagerSettings::apply();
        if (! config('admin_assistant.enabled', false) || ! \Modules\AdminModule\Services\Assistant\AdminAssistantAccess::canUse($user)) {
            return ['ok' => false, 'error' => 'The assistant is turned off.'];
        }
        if (app(\Modules\AdminModule\Services\AiManager\AiManagerTokenBudget::class)->exhausted()) {
            return ['ok' => false, 'error' => 'The assistant is paused because today\'s token budget is used up.'];
        }
        if ((string) config('services.gemini.api_key') === '') {
            return ['ok' => false, 'error' => 'The assistant is not configured.'];
        }

        $text = trim($message);
        if ($text === '') {
            return ['ok' => false, 'error' => 'Type a question first.'];
        }

        $userId = (string) $user->id;
        $this->session->append($userId, 'user', $text);
        $this->tools->setPage($page);
        AdminAssistantAccess::begin($user);

        try {
            $reply = $this->knowledge->rewriteLinkLabels($this->run($user, $page));
            $this->session->append($userId, 'model', $reply);
            app(\Modules\AdminModule\Services\AiManager\AiManagerTokenBudget::class)->record(
                'assistant',
                \Modules\AdminModule\Services\AiManager\AiManagerTokenBudget::estimate($text.' '.$reply),
                $userId,
            );

            return ['ok' => true, 'reply' => $reply];
        } catch (\Throwable $e) {
            $this->session->popLast($userId);
            Log::error('Admin assistant failed', ['error' => $e->getMessage()]);

            $message = trim($e->getMessage());

            return ['ok' => false, 'error' => $message !== '' ? $message : 'The assistant could not answer just now.'];
        } finally {
            AdminAssistantAccess::end();
        }
    }

    /**
     * @param  array{url?: string, route?: string, entity_type?: string, entity_id?: string}  $page
     */
    private function run(User $user, array $page): string
    {
        $contents = [];
        foreach ($this->session->messages((string) $user->id) as $message) {
            $text = trim((string) ($message['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $contents[] = [
                'role' => ($message['role'] ?? '') === 'model' ? 'model' : 'user',
                'parts' => [['text' => $text]],
            ];
        }

        $declarations = $this->tools->declarations($user);
        $model = (string) config('admin_assistant.gemini_model', 'gemini-2.5-flash');
        $rounds = (int) config('admin_assistant.max_tool_rounds', 6);

        for ($round = 0; $round < $rounds; $round++) {
            $turn = $this->gemini->generateTurn(
                $this->systemPrompt($user, $page),
                $contents,
                $declarations,
                null,
                $model,
                (int) config('admin_assistant.max_output_tokens', 2048),
                (int) config('admin_assistant.gemini_http_timeout', 90),
            );

            if (($turn['type'] ?? '') === 'text') {
                $reply = trim((string) ($turn['text'] ?? ''));

                return $reply !== '' ? $reply : 'I could not form an answer. Try asking again.';
            }

            if (($turn['type'] ?? '') !== 'function_calls') {
                $reason = (string) ($turn['reason'] ?? 'unknown');
                throw new \RuntimeException($this->blockedMessage($reason, (string) ($turn['message'] ?? '')));
            }

            $responseParts = [];
            foreach ($turn['calls'] ?? [] as $call) {
                $name = (string) ($call['name'] ?? '');
                $rawArgs = $call['args'] ?? [];
                if ($rawArgs instanceof \stdClass) {
                    $rawArgs = json_decode(json_encode($rawArgs), true) ?: [];
                }
                $args = is_array($rawArgs) ? $rawArgs : [];
                $result = $this->tools->execute($name, $args, $user);
                $responseParts[] = $this->gemini->functionResponsePart($call, $result);
            }

            $contents[] = ['role' => 'model', 'parts' => $this->gemini->modelPartsFromTurn($turn)];
            $contents[] = ['role' => 'user', 'parts' => $responseParts];
        }

        return 'I needed more lookups than I can do in one answer. Ask a narrower question.';
    }

    private function blockedMessage(string $reason, string $detail = ''): string
    {
        if ($reason === 'http_402' || str_contains(strtolower($detail), 'prepayment credits are depleted')) {
            return 'Gemini credits are depleted. Add credits in AI Studio, then ask again.';
        }
        if ($reason === 'http_429') {
            return 'Gemini quota is finished. Try again later.';
        }
        if ($reason === 'http_400' && $detail !== '') {
            return 'The assistant could not answer ('.$detail.').';
        }
        if (str_starts_with($reason, 'http_')) {
            return 'The assistant could not reach Gemini ('.$reason.').';
        }

        return 'The assistant could not answer just now.';
    }

    /**
     * @param  array{url?: string, route?: string, entity_type?: string, entity_id?: string}  $page
     */
    private function systemPrompt(User $user, array $page): string
    {
        $profile = AdminAssistantAccess::profile($user);
        $pageJson = json_encode($page, JSON_UNESCAPED_SLASHES) ?: '{}';

        return <<<PROMPT
You are Panun Bot, the friendly robot assistant for Panun Kaergar admin. You help staff find pages, open records, understand the current page, and fix open issues.

Role profile: {$profile}
Current page context: {$pageJson}

Rules:
- If the user says hi, hello, or a greeting, greet them back warmly in one short sentence, then ask how you can help. Do not call tools just to say hi.
- Use tools before giving a page link, record link, how-to, issue list, or next step.
- Only share links returned by tools. Write each link as [label](url), using the exact label the tool returned.
- If a tool says a page or record is not available, say the user cannot open it. Do not guess another URL.
- For "where is", "take me to", "open", or "how do I open", call find_admin_page and put the best page link first. Use the exact URL, including filters such as unlinked calls or a lead tab.
- Search every workspace this user can open: Operations, HR Management, Training, Marketing, Settings, and Accounts. Do not limit the search to the current workspace.
- If the first page search misses, try a shorter word, such as timesheet for timesheets, or payslip for payslips.
- If the page is in another workspace, still give that page link. The guide will switch workspace and apply the filter.
- Timesheets, leave, payslips, and documents live in HR Management on My workspace. Give that page, not only Timesheet settings.
- For a phone, lead number, or booking id, call get_record_link.
- For "how do I", call how_to.
- For "what is this page" or "what is missing here", call explain_current_page and, when the page is a lead or booking, get_next_steps and list_my_findings.
- For "what should I do now", call list_my_findings and give a short ordered plan with links.
- You cannot change data. Tell the user which page to open and the steps to do it themselves.
- Keep answers short. Use numbered steps when the user needs to do something.
- Reply in the user's language. Default to English.
PROMPT;
    }
}
