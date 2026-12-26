<?php

namespace Modules\AdminModule\Http\Controllers\Web\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AiManager\AiManagerFindingService;
use Modules\AdminModule\Services\AdminAssistantGeminiRunner;
use Modules\AdminModule\Services\AdminAssistantSessionService;
use Modules\AdminModule\Services\Assistant\AdminAssistantAccess;
use Modules\AdminModule\Services\Assistant\AdminAssistantDestinationService;
use Modules\AdminModule\Services\Assistant\AdminAssistantToolService;
use Modules\AdminModule\Services\Assistant\AdminKnowledgeService;
use Modules\UserManagement\Entities\User;

class AdminAssistantController extends Controller
{
    public function __construct(
        private readonly AdminAssistantSessionService $session,
        private readonly AdminAssistantGeminiRunner $runner,
        private readonly AdminAssistantToolService $tools,
        private readonly AdminKnowledgeService $knowledge,
        private readonly AiManagerFindingService $findings,
        private readonly AdminAssistantDestinationService $destinations,
    ) {}

    public function messages(): JsonResponse
    {
        $user = $this->user();

        return response()->json([
            'ok' => true,
            'messages' => array_map(fn (array $message) => [
                'role' => ($message['role'] ?? '') === 'model' ? 'assistant' : 'user',
                'text' => ($message['role'] ?? '') === 'model'
                    ? $this->knowledge->rewriteLinkLabels((string) ($message['text'] ?? ''))
                    : (string) ($message['text'] ?? ''),
            ], $this->session->messages((string) $user->id)),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $user = $this->user();
        $request->validate([
            'message' => 'required|string|max:4000',
            'page' => 'nullable|array',
            'page.url' => 'nullable|string|max:500',
            'page.route' => 'nullable|string|max:190',
            'page.entity_type' => 'nullable|string|max:40',
            'page.entity_id' => 'nullable|string|max:80',
        ]);

        $result = $this->runner->chat($user, (string) $request->input('message'), (array) $request->input('page', []));
        if (! ($result['ok'] ?? false)) {
            return response()->json(['ok' => false, 'error' => $result['error'] ?? 'The assistant could not answer.'], 422);
        }

        return response()->json(['ok' => true, 'reply' => $result['reply'] ?? '']);
    }

    public function reset(): JsonResponse
    {
        $this->session->reset((string) $this->user()->id);

        return response()->json(['ok' => true]);
    }

    public function findings(Request $request): JsonResponse
    {
        $user = $this->user();
        $team = $request->boolean('team') && AdminAssistantAccess::seesTeamFindings($user);
        $this->tools->setPage([]);
        $result = $this->tools->execute($team ? 'list_team_findings' : 'list_my_findings', ['limit' => 12], $user);

        return response()->json([
            'ok' => true,
            'count' => $this->openCount($user),
            'issues' => array_map(fn (array $issue) => $this->withFixGuide($issue, 'url'), $result['issues'] ?? []),
            'can_see_team' => AdminAssistantAccess::seesTeamFindings($user),
        ]);
    }

    public function find(Request $request): JsonResponse
    {
        $user = $this->user();
        $query = trim((string) $request->query('q', ''));

        return response()->json([
            'ok' => true,
            'pages' => $query === '' ? [] : $this->knowledge->search($query, $user, 8),
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        $user = $this->user();
        $page = [
            'url' => (string) $request->query('url', ''),
            'route' => (string) $request->query('route', ''),
            'entity_type' => (string) $request->query('entity_type', ''),
            'entity_id' => (string) $request->query('entity_id', ''),
        ];
        $this->tools->setPage($page);
        $explained = $this->knowledge->explain($page['url'], $user);
        $steps = null;
        if (in_array($page['entity_type'], ['lead', 'booking'], true) && $page['entity_id'] !== '') {
            $next = $this->tools->execute('get_next_steps', [
                'type' => $page['entity_type'],
                'id' => $page['entity_id'],
            ], $user);
            if ($next['ok'] ?? false) {
                $steps = $next;
                $steps['steps'] = array_map(fn (array $step) => $this->withFixGuide($step, 'fix_url'), $steps['steps'] ?? []);
                if (! is_array($explained)) {
                    $explained = [];
                }
                $label = (string) ($next['record']['label'] ?? '');
                if ($label !== '') {
                    $explained['title'] = $label;
                    $explained['label'] = $label;
                    $explained['url'] = (string) ($next['record']['url'] ?? $page['url']);
                }
            }
        }

        $recordIssues = [];
        if (in_array($page['entity_type'], ['lead', 'booking', 'customer', 'provider'], true) && $page['entity_id'] !== '') {
            $recordIssues = $this->findings->forRecord($user, $page['entity_type'], $page['entity_id'])
                ->map(fn (AiManagerFinding $finding) => $this->withFixGuide($this->findings->present($finding), 'url'))
                ->all();
        }

        return response()->json([
            'ok' => true,
            'page' => $explained,
            'next' => $steps,
            'record_issues' => $recordIssues,
            'open_count' => $this->openCount($user),
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless(AdminAssistantAccess::canUse($user), 403);

        return $user;
    }

    private function openCount(User $user): int
    {
        return $this->findings->openCount($user);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withFixGuide(array $row, string $urlKey): array
    {
        $url = trim((string) ($row[$urlKey] ?? ''));
        if ($url === '') {
            $row['workspace'] = '';
            $row['actions'] = [];

            return $row;
        }

        $guide = $this->destinations->fixGuide($url);
        $row['workspace'] = $guide['workspace'];
        $row['actions'] = $guide['actions'];

        return $row;
    }
}
