<?php

namespace Modules\AdminModule\Services\Assistant;

use App\Support\AdminWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\UserManagement\Entities\User;

class AdminAssistantDestinationService
{
    /**
     * @return list<array{label: string, url: string, title: string, description: string, workspace: string, actions: list<array<string, string>>}>
     */
    public function search(string $query, User $user, int $limit = 6): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $terms = $this->terms($query);
        $specific = $this->specificTerms($terms);
        $scored = [];
        foreach ($this->destinations($user) as $destination) {
            $haystack = strtolower($destination['title'].' '.$destination['keywords'].' '.$destination['description'].' '.$destination['url']);
            if ($specific === [] && ! $this->isWorkspaceDestination($destination)) {
                continue;
            }
            $score = $this->haystackHas($haystack, strtolower($query)) ? 12 : 0;
            if ($this->haystackHas(strtolower($destination['title']), implode(' ', $terms))) {
                $score += 10;
            }
            $matched = true;
            foreach ($terms as $term) {
                if (! $this->haystackHas($haystack, $term)) {
                    $matched = false;
                    break;
                }
                $score += $this->haystackHas(strtolower($destination['title'].' '.$destination['keywords']), $term) ? 5 : 2;
            }
            if ($specific !== []) {
                $specificHit = false;
                foreach ($specific as $term) {
                    if ($this->haystackHas($haystack, $term)) {
                        $specificHit = true;
                        break;
                    }
                }
                if (! $specificHit) {
                    continue;
                }
            }
            if (! $matched || $score <= 0) {
                continue;
            }
            $scored[] = ['score' => $score, 'destination' => $destination];
        }

        usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_map(
            fn (array $row) => $this->present($row['destination']),
            array_slice($scored, 0, $limit),
        );
    }

    /**
     * Pages the catalog should always know, including query-string tabs.
     *
     * @return list<array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>
     */
    public function catalogPages(): array
    {
        $pages = [];
        foreach ($this->allDestinations() as $destination) {
            $pages[] = [
                'route_name' => '',
                'url' => $destination['url'],
                'title' => $destination['title'],
                'workspace' => AdminWorkspace::label($destination['workspace']),
                'keywords' => $destination['keywords'],
                'description' => $destination['description'],
                'required_gate' => (string) ($destination['gate'] ?? ''),
            ];
        }

        return $pages;
    }

    /**
     * @return array{label: string, url: string, title: string, description: string, workspace: string, actions: list<array<string, string>>}|null
     */
    public function matchUrl(string $url, ?User $user = null): ?array
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return null;
        }

        $wanted = $this->normalize($url);
        foreach ($this->destinations($user) as $destination) {
            if ($this->normalize($destination['url']) === $wanted) {
                return $this->present($destination);
            }
        }

        return null;
    }

    public function workspaceForUrl(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $detected = AdminWorkspace::detect(Request::create('/'.$path, 'GET'));

        return $detected ?? AdminWorkspace::OPERATIONS;
    }

    /**
     * Guide steps that open the page where an issue is fixed.
     *
     * @return array{workspace: string, actions: list<array<string, string>>}
     */
    public function fixGuide(string $url): array
    {
        $workspace = $this->workspaceForUrl($url);
        $path = $this->relative($url);
        $actions = [];
        if ($workspace !== '' && AdminWorkspace::userCanEnter($workspace)) {
            $actions[] = [
                'type' => 'workspace',
                'key' => $workspace,
                'label' => AdminWorkspace::label($workspace),
                'url' => $this->relative(AdminWorkspace::landing($workspace)),
            ];
        }
        if ($path !== '') {
            $actions[] = [
                'type' => 'open',
                'url' => $path,
                'label' => 'Open',
            ];
        }

        return [
            'workspace' => $workspace,
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}>
     */
    private function destinations(User $user): array
    {
        $items = [];
        foreach ($this->allDestinations() as $destination) {
            if ($this->isWorkspaceDestination($destination) && ! AdminWorkspace::userCanEnter($destination['workspace'])) {
                continue;
            }
            $items[] = $destination;
        }

        return $items;
    }

    /**
     * @return list<array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}>
     */
    private function allDestinations(): array
    {
        $items = [];

        foreach (AdminWorkspace::keys() as $workspace) {
            $label = AdminWorkspace::label($workspace);
            $url = AdminWorkspace::landing($workspace);
            $items[] = $this->item(
                $label.' workspace',
                $label.' workspace '.$workspace,
                'Open the '.$label.' workspace.',
                $url,
                $workspace,
                [
                    ['type' => 'workspace', 'key' => $workspace, 'label' => $label, 'url' => $this->relative($url)],
                ],
            );
        }

        foreach ($this->workspacePages() as $page) {
            $items[] = $page;
        }

        $calls = $this->routeUrl('admin.calls.index');
        if ($calls !== null) {
            $items[] = $this->filteredCalls($calls, 'Unlinked calls', 'unlinked calls unmatched calls unlinked call', 'matched', 'no', 'Unmatched');
            $items[] = $this->filteredCalls($calls, 'Calls needing callback', 'needs callback callback calls', 'outcome', 'needs_callback', 'Needs callback');
            $items[] = $this->filteredCalls($calls, 'Missed calls', 'missed calls', 'outcome', 'missed', 'Missed');
        }

        $leads = $this->routeUrl('admin.lead.index');
        if ($leads !== null) {
            foreach ([
                'customer' => ['Customer leads', 'customer leads customer lead'],
                'provider' => ['Provider leads', 'provider leads provider lead'],
                'unknown' => ['Unknown leads', 'unknown leads'],
                'invalid' => ['Invalid leads', 'invalid leads'],
            ] as $tab => [$title, $keywords]) {
                $url = $this->withQuery($leads, ['tab' => $tab]);
                $items[] = $this->item(
                    $title,
                    $keywords,
                    $title.' opens the lead list with that tab selected.',
                    $url,
                    AdminWorkspace::OPERATIONS,
                    [
                        ['type' => 'workspace', 'key' => AdminWorkspace::OPERATIONS, 'label' => 'Operations', 'url' => $this->relative(AdminWorkspace::landing(AdminWorkspace::OPERATIONS))],
                        ['type' => 'open', 'url' => $this->relative($leads), 'label' => 'All Leads'],
                        ['type' => 'click', 'selector' => '[data-lead-tab="'.$tab.'"]', 'label' => $title],
                    ],
                );
            }
        }

        foreach ([
            'pending' => ['Pending bookings', 'pending bookings'],
            'accepted' => ['Accepted bookings', 'accepted bookings'],
            'ongoing' => ['Ongoing bookings', 'ongoing bookings'],
            'completed' => ['Completed bookings', 'completed bookings'],
            'canceled' => ['Canceled bookings', 'canceled bookings cancelled bookings'],
        ] as $status => [$title, $keywords]) {
            $url = $this->routeUrl('admin.booking.list', ['booking_status' => $status, 'service_type' => 'all']);
            if ($url === null) {
                continue;
            }
            $items[] = $this->item(
                $title,
                $keywords,
                $title.' opens the booking list with that status.',
                $url,
                AdminWorkspace::OPERATIONS,
                [
                    ['type' => 'workspace', 'key' => AdminWorkspace::OPERATIONS, 'label' => 'Operations', 'url' => $this->relative(AdminWorkspace::landing(AdminWorkspace::OPERATIONS))],
                    ['type' => 'open', 'url' => $this->relative($url), 'label' => $title],
                ],
            );
        }

        return $items;
    }

    /**
     * @return list<array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}>
     */
    private function workspacePages(): array
    {
        $pages = [];

        $add = function (string $title, string $keywords, string $description, ?string $url, string $workspace, string $gate = '') use (&$pages): void {
            if ($url === null || $url === '') {
                return;
            }
            $pages[] = $this->page($title, $keywords, $description, $url, $workspace, $gate);
        };

        $add('My workspace', 'my workspace people workspace staff home', 'Open your people workspace.', $this->routeUrl('admin.people.index'), AdminWorkspace::HR);
        $add('Timesheet', 'timesheet timesheets fill timesheet weekly timesheet hours work log my timesheet', 'Fill and submit your timesheet in HR Management.', $this->routeUrl('admin.people.index', ['section' => 'timesheet']), AdminWorkspace::HR);
        $add('Leaves', 'leave leaves my leave apply leave leave request time off', 'Apply for leave and see your leave balance.', $this->routeUrl('admin.people.index', ['section' => 'home']), AdminWorkspace::HR);
        $add('Profile', 'my profile people profile employee profile', 'Open your people profile.', $this->routeUrl('admin.people.index', ['section' => 'profile']), AdminWorkspace::HR);
        $add('Payslips', 'payslip payslips salary slip my payslip', 'Open your published payslips.', $this->routeUrl('admin.people.index', ['section' => 'payslips']), AdminWorkspace::HR);
        $add('Documents', 'documents my documents employee documents', 'Open your people documents.', $this->routeUrl('admin.people.index', ['section' => 'documents']), AdminWorkspace::HR);
        $add('Team workspace', 'team workspace my team', 'Open the team workspace.', $this->routeUrl('admin.people.team'), AdminWorkspace::HR);
        $add('Team timesheets', 'team timesheets approve timesheet timesheet approval manager timesheet', 'Review timesheets for people who report to you.', $this->routeUrl('admin.people.team', ['section' => 'timesheets']), AdminWorkspace::HR);
        $add('Team leave', 'team leave leave requests approve leave', 'Review leave requests for your team.', $this->routeUrl('admin.people.team', ['section' => 'leave']), AdminWorkspace::HR);
        $add('Approval Request', 'approval request approvals leave approval timesheet approval', 'Open leave and timesheet approvals.', $this->routeUrl('admin.people.approvals'), AdminWorkspace::HR);
        $add('Timesheet approvals', 'timesheet approvals approve timesheets pending timesheets', 'Approve submitted timesheets.', $this->routeUrl('admin.people.approvals', ['tab' => 'timesheet']), AdminWorkspace::HR);
        $add('People records', 'people records staff files employee records', 'Open HR staff records.', $this->routeUrl('admin.people.records'), AdminWorkspace::HR, 'people_hr');
        $add('Attendance', 'attendance mark attendance hr attendance', 'Open attendance in HR Management.', $this->routeUrl('admin.hr.attendance'), AdminWorkspace::HR, 'people_hr');
        $add('Holidays', 'holiday holidays company holidays', 'Open the holiday calendar.', $this->routeUrl('admin.people.holidays'), AdminWorkspace::HR, 'people_hr');
        $add('HR leaves', 'hr leaves leave types leave policies', 'Open HR leave types and policies.', $this->routeUrl('admin.hr.index', ['section' => 'leave', 'tab' => 'types']), AdminWorkspace::HR, 'people_hr');
        $add('Departments', 'department departments', 'Open departments.', $this->routeUrl('admin.hr.index', ['section' => 'departments']), AdminWorkspace::HR, 'people_hr');
        $add('HR configuration', 'hr configuration timesheet tasks timesheet configuration', 'Open HR configuration, including timesheet tasks.', $this->routeUrl('admin.hr.index', ['section' => 'configuration']), AdminWorkspace::HR, 'people_hr');
        $add('Employee list', 'employee list employees staff list', 'Open the employee list.', $this->routeUrl('admin.employee.index'), AdminWorkspace::HR, 'employee_view');
        $add('Roles and Permission', 'roles permission role setup', 'Open roles and permissions.', $this->routeUrl('admin.role.index'), AdminWorkspace::HR, 'role_view,role_add');

        $add('My training', 'my training training programs assigned training', 'Open the training assigned to you.', $this->routeUrl('admin.training.index'), AdminWorkspace::TRAINING);
        $add('Call tests', 'call tests call test training calls', 'Open your training call tests.', $this->routeUrl('admin.training.calls.index'), AdminWorkspace::TRAINING);
        $add('Training programs', 'training programs training setup manage training', 'Open training program setup.', $this->routeUrl('admin.training.manage'), AdminWorkspace::TRAINING);
        $add('Assign training', 'assign training training assign', 'Assign training to people.', $this->routeUrl('admin.training.assign'), AdminWorkspace::TRAINING);
        $add('Live training', 'live training training live', 'Open live training.', $this->routeUrl('admin.training.live'), AdminWorkspace::TRAINING);
        $add('Manage call tests', 'manage call tests training call tests setup', 'Open call test setup.', $this->routeUrl('admin.training.calls.manage'), AdminWorkspace::TRAINING);
        $add('Process Guides', 'process guides sop training guides', 'Open process guides.', $this->routeUrl('admin.process-guides.index'), AdminWorkspace::TRAINING);

        $add('Payroll', 'payroll accounts payroll payslips', 'Open payroll in Accounts.', $this->routeUrl('admin.accounts.payroll'), AdminWorkspace::ACCOUNTS, 'people_hr,ledger_view');
        $add('Salary', 'salary accounts salary employee salary', 'Open salary in Accounts.', $this->routeUrl('admin.accounts.salary'), AdminWorkspace::ACCOUNTS, 'people_hr');
        $add('Ledger', 'ledger accounts ledger', 'Open the ledger.', $this->routeUrl('admin.ledger.index'), AdminWorkspace::ACCOUNTS, 'ledger_view');
        $add('Transactions', 'transactions all transactions accounts transactions', 'Open transactions.', $this->routeUrl('admin.transaction.list', ['trx_type' => 'all']), AdminWorkspace::ACCOUNTS, 'transaction_view');
        $add('Withdraw Requests', 'withdraw requests withdrawals', 'Open withdraw requests.', $this->routeUrl('admin.withdraw.request.list', ['status' => 'all']), AdminWorkspace::ACCOUNTS, 'withdraw_view');

        $add('Timesheet settings', 'timesheet settings timesheet popup timesheet hours week off', 'Open timesheet settings.', $this->routeUrl('admin.settings.timesheet'), AdminWorkspace::SETTINGS);
        $add('AI Manager settings', 'ai manager settings assistant settings', 'Open AI Manager and assistant settings.', $this->routeUrl('admin.ai-manager.settings'), AdminWorkspace::SETTINGS, 'ai_manager_settings_update');

        $add('Ads list', 'ads list advertisements marketing ads', 'Open the ads list.', $this->routeUrl('admin.advertisements.ads-list', ['status' => 'all']), AdminWorkspace::MARKETING, 'advertisement_view');
        $add('Campaigns', 'campaigns marketing campaigns', 'Open campaigns.', $this->routeUrl('admin.campaign.list'), AdminWorkspace::MARKETING, 'campaign_view');
        $add('WhatsApp marketing', 'whatsapp marketing bulk message', 'Open WhatsApp marketing send.', $this->routeUrl('admin.whatsapp.marketing.bulk.create', ['channel' => 'whatsapp']), AdminWorkspace::MARKETING, 'whatsapp_marketing_bulk_view');

        $add('Open Work', 'open work pending work my work', 'Open your open work.', $this->routeUrl('admin.open-work.index'), AdminWorkspace::OPERATIONS);
        $add('Task Board', 'task board tasks tickets', 'Open the task board.', $this->routeUrl('admin.task-board.index'), AdminWorkspace::OPERATIONS);
        $add('My Issues', 'my issues ai issues findings', 'Open your AI Manager issues.', $this->routeUrl('admin.ai-manager.my-issues'), AdminWorkspace::OPERATIONS);
        $add('Daily AI Report', 'daily ai report end of day work report employee work', 'Open the Daily AI Report.', $this->routeUrl('admin.ai-manager.daily-report'), AdminWorkspace::OPERATIONS);
        $add('Progress Report', 'progress report employee activity my progress', 'Open the progress report.', $this->routeUrl('admin.my-progress'), AdminWorkspace::OPERATIONS);
        $add('All Leads', 'all leads lead list leads', 'Open the lead list.', $this->routeUrl('admin.lead.index'), AdminWorkspace::OPERATIONS, 'lead_view');
        $add('Booking list', 'booking list bookings all bookings', 'Open the booking list.', $this->routeUrl('admin.booking.list', ['booking_status' => 'all', 'service_type' => 'all']), AdminWorkspace::OPERATIONS, 'booking_view');

        return $pages;
    }

    /**
     * @return array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}
     */
    private function page(string $title, string $keywords, string $description, string $url, string $workspace, string $gate = ''): array
    {
        $label = AdminWorkspace::label($workspace);

        return $this->item(
            $title,
            $keywords.' '.$label.' '.$workspace,
            $description,
            $url,
            $workspace,
            [
                ['type' => 'workspace', 'key' => $workspace, 'label' => $label, 'url' => $this->relative(AdminWorkspace::landing($workspace))],
                ['type' => 'open', 'url' => $this->relative($url), 'label' => $title],
            ],
            $gate,
        );
    }

    /**
     * @return array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}
     */
    private function filteredCalls(string $calls, string $title, string $keywords, string $field, string $value, string $optionLabel): array
    {
        return $this->item(
            $title,
            $keywords,
            $title.' opens Calls and sets the '.$field.' filter.',
            $this->withQuery($calls, [$field => $value]),
            AdminWorkspace::OPERATIONS,
            [
                ['type' => 'workspace', 'key' => AdminWorkspace::OPERATIONS, 'label' => 'Operations', 'url' => $this->relative(AdminWorkspace::landing(AdminWorkspace::OPERATIONS))],
                ['type' => 'open', 'url' => $this->relative($calls), 'label' => 'Calls'],
                ['type' => 'filter', 'selector' => $field === 'matched' ? '#call-matched' : '#call-outcome', 'value' => $value, 'label' => $optionLabel, 'form' => '#calls-filter-form'],
            ],
        );
    }

    /**
     * @param  list<array<string, string>>  $actions
     * @return array{title: string, keywords: string, description: string, url: string, workspace: string, gate: string, actions: list<array<string, string>>}
     */
    private function item(string $title, string $keywords, string $description, string $url, string $workspace, array $actions, string $gate = ''): array
    {
        return [
            'title' => $title,
            'keywords' => $keywords,
            'description' => $description,
            'url' => $url,
            'workspace' => $workspace,
            'gate' => $gate,
            'actions' => $actions,
        ];
    }

    /**
     * @param  array{title: string, keywords: string, description: string, url: string, workspace: string, actions: list<array<string, string>>}  $destination
     * @return array{label: string, url: string, title: string, description: string, workspace: string, actions: list<array<string, string>>}
     */
    private function present(array $destination): array
    {
        return [
            'label' => $destination['title'],
            'url' => $destination['url'],
            'title' => $destination['title'],
            'description' => $destination['description'],
            'workspace' => $destination['workspace'],
            'actions' => $destination['actions'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    private function withQuery(string $url, array $query): string
    {
        $parts = parse_url($url) ?: [];
        $existing = [];
        if (! empty($parts['query'])) {
            parse_str((string) $parts['query'], $existing);
        }

        return $this->stripHost($url).'?'.http_build_query(array_merge($existing, $query));
    }

    private function routeUrl(string $name, array $params = []): ?string
    {
        if (! Route::has($name)) {
            return null;
        }

        try {
            return route($name, $params);
        } catch (\Throwable) {
            return null;
        }
    }

    private function relative(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return $path.($query !== '' ? '?'.$query : '');
    }

    private function stripHost(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function normalize(string $url): string
    {
        $path = '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        ksort($query);

        return $path.($query !== [] ? '?'.http_build_query($query) : '');
    }

    /**
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $parts = preg_split('/[^a-z0-9]+/i', strtolower($query)) ?: [];
        $stop = [
            'a', 'an', 'the', 'to', 'of', 'for', 'and', 'or', 'in', 'on', 'at', 'is', 'my', 'me', 'all',
            'page', 'pages', 'open', 'show', 'find', 'go', 'take', 'where', 'what', 'which', 'who', 'how',
            'can', 'you', 'i', 'do', 'does', 'did', 'please', 'get', 'need', 'want', 'look', 'looking',
            'tell', 'give', 'dedicated', 'guide', 'system', 'here', 'there', 'this', 'that', 'from',
            'with', 'about', 'into',
        ];

        $terms = array_values(array_filter($parts, fn (string $part) => strlen($part) >= 2 && ! in_array($part, $stop, true)));

        return $terms !== [] ? $terms : array_values(array_filter($parts, fn (string $part) => strlen($part) >= 2));
    }

    /**
     * @param  list<string>  $terms
     * @return list<string>
     */
    private function specificTerms(array $terms): array
    {
        $generic = ['call', 'calls', 'lead', 'leads', 'booking', 'bookings', 'workspace', 'workspaces'];

        return array_values(array_filter($terms, fn (string $term) => ! in_array($term, $generic, true) && ! in_array($this->stem($term), $generic, true)));
    }

    /**
     * @param  array{title: string, keywords: string, description: string, url: string, workspace: string, actions: list<array<string, string>>}  $destination
     */
    private function isWorkspaceDestination(array $destination): bool
    {
        return str_ends_with(strtolower($destination['title']), ' workspace');
    }

    private function haystackHas(string $haystack, string $term): bool
    {
        if ($term === '') {
            return true;
        }
        if (str_contains($haystack, $term)) {
            return true;
        }
        $stem = $this->stem($term);

        return $stem !== $term && str_contains($haystack, $stem);
    }

    private function stem(string $term): string
    {
        if (strlen($term) > 4 && str_ends_with($term, 'ies')) {
            return substr($term, 0, -3).'y';
        }
        if (strlen($term) > 3 && str_ends_with($term, 'ses')) {
            return substr($term, 0, -2);
        }
        if (strlen($term) > 3 && str_ends_with($term, 's') && ! str_ends_with($term, 'ss')) {
            return substr($term, 0, -1);
        }

        return $term;
    }
}
