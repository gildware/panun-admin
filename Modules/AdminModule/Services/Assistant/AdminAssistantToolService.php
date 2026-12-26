<?php

namespace Modules\AdminModule\Services\Assistant;

use Illuminate\Support\Facades\Gate;
use Modules\AdminModule\Entities\AiManagerFinding;
use Modules\AdminModule\Services\AdminBusinessAiToolExecutor;
use Modules\AdminModule\Services\AiManager\AiManagerFindingService;
use Modules\AdminModule\Services\AiManager\AiManagerFocus;
use Modules\AdminModule\Services\WorkflowNextStepService;
use Modules\BookingModule\Entities\Booking;
use Modules\LeadManagement\Entities\Lead;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Modules\ProviderManagement\Entities\Provider;
use Modules\TaskBoardModule\Entities\TaskTicket;
use Modules\UserManagement\Entities\User;

class AdminAssistantToolService
{
    /** @var array{url?: string, route?: string, entity_type?: string, entity_id?: string} */
    private array $page = [];

    public function __construct(
        private readonly AdminKnowledgeService $knowledge,
        private readonly AdminAssistantKbService $kb,
        private readonly AdminBusinessAiToolExecutor $businessTools,
        private readonly WorkflowNextStepService $workflow,
        private readonly AiManagerFindingService $findings,
    ) {}

    /**
     * @param  array{url?: string, route?: string, entity_type?: string, entity_id?: string}  $page
     */
    public function setPage(array $page): void
    {
        $this->page = $page;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function declarations(?User $user = null): array
    {
        $allowed = AdminAssistantAccess::allowedToolNames($user);
        $assistant = [
            [
                'name' => 'find_admin_page',
                'description' => 'Find admin pages the current user can open in any workspace they can enter, including HR timesheets, leave, payslips, training, accounts, marketing, and settings. Use this for where-is or how-do-I-open questions. If nothing matches, retry with a shorter word such as timesheet. Returns label, url, workspace, and actions.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Page name or task, such as lead list or offline payments'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'get_record_link',
                'description' => 'Find a lead, booking, customer, provider, call, task, or WhatsApp chat and return a link the user can open.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'description' => 'lead, booking, customer, provider, call, task, or whatsapp'],
                        'query' => ['type' => 'string', 'description' => 'Record id, booking readable id such as PK..., phone, or name'],
                    ],
                    'required' => ['type', 'query'],
                ],
            ],
            [
                'name' => 'how_to',
                'description' => 'Return the short admin guide for a task, with page links.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'topic' => ['type' => 'string'],
                    ],
                    'required' => ['topic'],
                ],
            ],
            [
                'name' => 'explain_current_page',
                'description' => 'Explain the admin page the user is on and what they can do there.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'url' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'list_my_findings',
                'description' => 'List the current user open AI Manager issues, with the page to open and the fix steps.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'list_team_findings',
                'description' => 'List open AI Manager issues for the team. Team leads and super-admins only.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'get_next_steps',
                'description' => 'Return the workflow next steps for the lead or booking on the current page, or for a given record.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string'],
                        'id' => ['type' => 'string'],
                    ],
                ],
            ],
        ];

        $declarations = [];
        foreach ($assistant as $declaration) {
            if (in_array($declaration['name'], $allowed, true)) {
                $declarations[] = $declaration;
            }
        }

        if (AdminAssistantAccess::profile($user) === 'super_admin' || in_array('analyze_employee_activity', $allowed, true)) {
            foreach (AdminBusinessAiToolExecutor::functionDeclarations() as $declaration) {
                $name = (string) ($declaration['name'] ?? '');
                if ($name !== '' && in_array($name, $allowed, true)) {
                    $declarations[] = $declaration;
                }
            }
        }

        return $declarations;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function execute(string $name, array $args, User $user): array
    {
        if (! AdminAssistantAccess::allowsTool($name, $user)) {
            return ['ok' => false, 'error' => 'not_allowed', 'message' => 'This tool is not available for your role.'];
        }

        return match ($name) {
            'find_admin_page' => $this->findPage($args, $user),
            'get_record_link' => $this->recordLink($args, $user),
            'how_to' => $this->howTo($args, $user),
            'explain_current_page' => $this->explainPage($args, $user),
            'list_my_findings' => $this->findings($user, false, (int) ($args['limit'] ?? 8)),
            'list_team_findings' => $this->findings($user, true, (int) ($args['limit'] ?? 12)),
            'get_next_steps' => $this->nextSteps($args, $user),
            default => $this->businessTools->execute($name, $args),
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function findPage(array $args, User $user): array
    {
        $query = trim((string) ($args['query'] ?? ''));
        $matches = $this->knowledge->search($query, $user);
        if ($matches === [] && $query !== '') {
            $matches = $this->knowledge->search(preg_replace('/s\b/', '', $query) ?? $query, $user);
        }

        return ['ok' => true, 'pages' => $matches, 'searched_workspaces' => 'any workspace this user can open'];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function howTo(array $args, User $user): array
    {
        $guides = [];
        foreach ($this->kb->search((string) ($args['topic'] ?? '')) as $guide) {
            $links = array_values(array_filter(
                $guide['links'],
                fn (array $link) => $this->knowledge->allowed($link['url'], $user),
            ));
            if ($guide['links'] !== [] && $links === []) {
                continue;
            }
            $guide['links'] = $links;
            $guides[] = $guide;
        }

        return ['ok' => true, 'guides' => $guides];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function explainPage(array $args, User $user): array
    {
        $url = trim((string) ($args['url'] ?? $this->page['url'] ?? ''));
        $page = $this->knowledge->explain($url, $user);
        if ($page === null) {
            return ['ok' => false, 'error' => 'not_allowed', 'message' => 'That page is not available to this user.'];
        }
        if (in_array((string) ($this->page['entity_type'] ?? ''), ['lead', 'booking'], true) && (string) ($this->page['entity_id'] ?? '') !== '') {
            $next = $this->nextSteps([], $user);
            $label = (string) ($next['record']['label'] ?? '');
            if (($next['ok'] ?? false) && $label !== '') {
                $page['title'] = $label;
                $page['label'] = $label;
                $page['url'] = (string) ($next['record']['url'] ?? $page['url']);
            }
        }

        return ['ok' => true, 'page' => $page, 'context' => $this->page];
    }

    /**
     * @return array<string, mixed>
     */
    private function findings(User $user, bool $team, int $limit): array
    {
        $limit = max(1, min(20, $limit));
        $query = $team && AdminAssistantAccess::seesTeamFindings($user)
            ? $this->findings->currentlyOpenQuery()
            : $this->findings->visibleOpenQuery($user);

        $rows = $query
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('first_detected_at')
            ->limit($limit)
            ->get();

        return [
            'ok' => true,
            'count' => $rows->count(),
            'issues' => $rows->map(fn (AiManagerFinding $finding) => $this->findings->present($finding))->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function nextSteps(array $args, User $user): array
    {
        $type = (string) ($args['type'] ?? $this->page['entity_type'] ?? '');
        $id = (string) ($args['id'] ?? $this->page['entity_id'] ?? '');
        if ($type === '' || $id === '') {
            return ['ok' => false, 'error' => 'no_record', 'message' => 'Open a lead or booking, or name the record.'];
        }

        if ($type === 'lead' && Gate::forUser($user)->allows('lead_view')) {
            $lead = Lead::query()->find($id);
            if (! $lead || ! AdminAssistantAccess::canOpenRecord($user, 'lead', $lead)) {
                return ['ok' => false, 'error' => 'not_found'];
            }
            $context = $this->workflow->forLead($lead);

            $recordUrl = route('admin.lead.show', $lead->id);
            $steps = $this->compactSteps($context, $recordUrl);

            return [
                'ok' => true,
                'record' => ['label' => 'Lead #'.$lead->id, 'url' => $recordUrl],
                'steps' => $steps,
                'message' => $steps === [] ? 'No next steps for this lead.' : null,
            ];
        }

        if ($type === 'booking' && Gate::forUser($user)->allows('booking_view')) {
            $booking = Booking::query()->find($id);
            if (! $booking || ! AdminAssistantAccess::canOpenRecord($user, 'booking', $booking)) {
                return ['ok' => false, 'error' => 'not_found'];
            }

            $recordUrl = route('admin.booking.details', $booking->id);
            $steps = $this->compactSteps($this->workflow->forBooking($booking), $recordUrl);
            $status = (string) ($booking->booking_status ?? '');

            return [
                'ok' => true,
                'record' => ['label' => 'Booking '.($booking->readable_id ?: $booking->id), 'url' => $recordUrl],
                'steps' => $steps,
                'status' => $status,
                'message' => $steps === [] ? $this->emptyStepsMessage('booking', $status) : null,
            ];
        }

        return ['ok' => false, 'error' => 'not_allowed'];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array{label: string, status: string, detail: string}>
     */
    private function compactSteps(array $context, string $recordUrl = ''): array
    {
        $steps = [];
        foreach ($context['steps'] ?? [] as $step) {
            if (! is_array($step)) {
                continue;
            }
            $key = (string) ($step['key'] ?? '');
            $focus = AiManagerFocus::forStep($key);
            $steps[] = [
                'key' => $key,
                'label' => (string) ($step['label'] ?? ''),
                'status' => (string) ($step['status'] ?? ''),
                'detail' => (string) ($step['detail'] ?? ''),
                'focus' => $focus,
                'fix_url' => $focus !== '' && $recordUrl !== '' ? AiManagerFocus::url($recordUrl, $focus) : '',
            ];
        }

        return $steps;
    }

    private function emptyStepsMessage(string $type, string $status): string
    {
        if ($type === 'booking') {
            return match ($status) {
                'completed' => 'This booking is completed. There are no next steps.',
                'canceled' => 'This booking is canceled. There are no next steps.',
                'refunded' => 'This booking is refunded. There are no next steps.',
                default => 'No next steps for this booking.',
            };
        }

        return 'No next steps for this lead.';
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function recordLink(array $args, User $user): array
    {
        $type = strtolower(trim((string) ($args['type'] ?? '')));
        $query = trim((string) ($args['query'] ?? ''));
        if ($type === '' || $query === '') {
            return ['ok' => false, 'error' => 'missing_query'];
        }

        $link = match ($type) {
            'lead' => $this->leadLink($query, $user),
            'booking' => $this->bookingLink($query, $user),
            'customer' => $this->customerLink($query, $user),
            'provider' => $this->providerLink($query, $user),
            'call' => $this->callLink($query, $user),
            'task' => $this->taskLink($query, $user),
            'whatsapp' => $this->whatsappLink($query, $user),
            default => null,
        };

        if ($link === null) {
            return ['ok' => false, 'error' => 'not_found', 'message' => 'No matching record this user can open.'];
        }

        return ['ok' => true, 'record' => $link];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function leadLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('lead_view')) {
            return null;
        }
        $digits = $this->digits($query);
        $lead = null;
        if ($digits !== '' && (strlen($digits) >= 10 || $digits !== $query)) {
            $lead = $this->findLeadByPhone($digits);
        }
        if (! $lead && ctype_digit($query)) {
            $lead = Lead::query()->find($query);
        }
        if (! $lead && $digits !== '') {
            $lead = $this->findLeadByPhone($digits);
        }
        if (! $lead || ! AdminAssistantAccess::canOpenRecord($user, 'lead', $lead)) {
            return null;
        }

        return ['label' => 'Lead #'.$lead->id, 'url' => route('admin.lead.show', $lead->id)];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function bookingLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('booking_view')) {
            return null;
        }
        $booking = Booking::query()
            ->where('id', $query)
            ->orWhere('readable_id', $query)
            ->first();
        if (! $booking || ! AdminAssistantAccess::canOpenRecord($user, 'booking', $booking)) {
            return null;
        }

        return ['label' => 'Booking '.($booking->readable_id ?: $booking->id), 'url' => route('admin.booking.details', $booking->id)];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function customerLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('customer_view')) {
            return null;
        }
        $customer = User::query()
            ->where('user_type', 'customer')
            ->where(function ($inner) use ($query) {
                $inner->where('id', $query)->orWhere('phone', 'like', '%'.$this->digits($query).'%');
            })
            ->first();
        if (! $customer) {
            return null;
        }

        return ['label' => trim($customer->first_name.' '.$customer->last_name) ?: 'Customer', 'url' => route('admin.customer.detail', $customer->id)];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function providerLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('provider_view')) {
            return null;
        }
        $digits = $this->digits($query);
        $provider = Provider::query()
            ->where('id', $query)
            ->orWhere('company_name', 'like', '%'.$query.'%')
            ->when($digits !== '', function ($inner) use ($digits) {
                $inner->orWhere('company_phone', 'like', '%'.$digits.'%')
                    ->orWhere('contact_person_phone', 'like', '%'.$digits.'%');
            })
            ->first();
        if (! $provider) {
            return null;
        }

        return ['label' => (string) ($provider->company_name ?: 'Provider'), 'url' => route('admin.provider.details', $provider->id)];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function callLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('lead_view')) {
            return null;
        }
        $call = SuperfoneCall::query()->find($query);
        if (! $call) {
            return null;
        }

        return ['label' => 'Call', 'url' => route('admin.calls.show', $call->id)];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function taskLink(string $query, User $user): ?array
    {
        if (! class_exists(TaskTicket::class)) {
            return null;
        }
        $ticket = TaskTicket::query()->find($query);
        if (! $ticket) {
            return null;
        }
        $url = route('admin.task-board.index');
        if (! $this->knowledge->allowed($url, $user)) {
            return null;
        }

        return ['label' => 'Task Board', 'url' => $url];
    }

    /**
     * @return array{label: string, url: string}|null
     */
    private function whatsappLink(string $query, User $user): ?array
    {
        if (! Gate::forUser($user)->allows('whatsapp_chat_view')) {
            return null;
        }
        $digits = $this->digits($query);
        $url = route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'chats', 'phone' => $digits !== '' ? $digits : $query]);

        return ['label' => 'WhatsApp chat', 'url' => $url];
    }

    private function findLeadByPhone(string $digits): ?Lead
    {
        $candidates = [$digits];
        if (strlen($digits) > 10) {
            $candidates[] = substr($digits, -10);
        }

        return Lead::query()
            ->where(function ($inner) use ($candidates) {
                foreach (array_unique($candidates) as $candidate) {
                    $inner->orWhere('phone_number', 'like', '%'.$candidate.'%');
                }
            })
            ->orderByDesc('id')
            ->first();
    }

    private function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }
}
