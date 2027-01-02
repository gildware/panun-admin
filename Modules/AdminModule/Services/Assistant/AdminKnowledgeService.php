<?php

namespace Modules\AdminModule\Services\Assistant;

use App\Support\AdminMarketingRegistry;
use App\Support\AdminNavRegistry;
use App\Support\AdminReportsRegistry;
use App\Support\AdminSettingsRegistry;
use App\Support\AdminWorkspace;
use App\Support\EmployeeSearchAccessFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Modules\AdminModule\Http\Controllers\Web\Admin\AdminController;
use Modules\UserManagement\Entities\User;

class AdminKnowledgeService
{
    /** @var array<string, array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>|null */
    private ?array $catalogIndex = null;

    /** @var array<string, bool> */
    private array $peopleAccessMemo = [];

    public function __construct(
        private readonly EmployeeSearchAccessFilter $accessFilter,
        private readonly AdminAssistantDestinationService $destinations,
    ) {}

    /**
     * @return list<array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>
     */
    public function catalog(): array
    {
        $seconds = (int) config('admin_assistant.catalog_cache_seconds', 3600);

        return Cache::remember('admin_assistant_catalog_v2', $seconds, fn () => $this->buildCatalog());
    }

    public function rebuild(): int
    {
        Cache::forget('admin_assistant_catalog');
        Cache::forget('admin_assistant_catalog_v2');
        $this->catalogIndex = null;

        return count($this->catalog());
    }

    /**
     * @return list<array{label: string, url: string, title: string, description: string}>
     */
    public function search(string $query, ?User $user = null, int $limit = 8): array
    {
        $user = $user ?? auth()->user();
        $query = trim($query);
        if ($query === '' || ! $user) {
            return [];
        }

        $tasks = array_values(array_filter(
            $this->destinations->search($query, $user, $limit),
            fn (array $page) => $this->allowed($page['url'], $user),
        ));

        $terms = $this->terms($query);
        $scored = [];
        foreach ($this->catalog() as $entry) {
            if (! $this->allowed($entry['url'], $user) || $this->isUtilityPage($entry, $query)) {
                continue;
            }
            if (! $this->passesRequiredGate((string) ($entry['required_gate'] ?? ''), $user)) {
                continue;
            }
            $score = $this->score($entry, $terms, $query, $user);
            if ($score <= 0) {
                continue;
            }
            $scored[] = ['score' => $score, 'entry' => $entry, 'title_match' => $this->titleHasAllTerms($entry, $terms)];
        }

        $titleMatches = array_values(array_filter($scored, fn (array $row) => $row['title_match']));
        if ($titleMatches !== []) {
            $scored = $titleMatches;
        }

        usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        $pages = array_map(fn (array $row) => [
            'label' => $row['entry']['title'],
            'url' => $row['entry']['url'],
            'title' => $row['entry']['title'],
            'description' => $row['entry']['description'],
            'workspace' => $this->destinations->workspaceForUrl($row['entry']['url']),
            'actions' => [],
        ], array_slice($scored, 0, $limit));

        $merged = $tasks;
        $seen = [];
        foreach ($tasks as $task) {
            $seen[$this->destinationKey($task['url'])] = true;
        }
        foreach ($pages as $page) {
            $key = $this->destinationKey($page['url']);
            if (isset($seen[$key])) {
                continue;
            }
            $merged[] = $page;
            $seen[$key] = true;
        }

        return array_slice($merged, 0, $limit);
    }

    /**
     * @return array{label: string, url: string, title: string, description: string}|null
     */
    public function explain(string $url, ?User $user = null): ?array
    {
        $user = $user ?? auth()->user();
        $path = $this->pathOf($url);
        if ($path === '' || ! $user || ! $this->allowed($url, $user)) {
            return null;
        }

        $wanted = $this->destinationKey($url);
        $best = null;
        $bestLen = -1;
        foreach ($this->catalog() as $entry) {
            if ($this->destinationKey($entry['url']) === $wanted) {
                $best = $entry;
                break;
            }
            $entryPath = $this->pathOf($entry['url']);
            if ($entryPath === '' || ($path !== $entryPath && ! str_starts_with($path, $entryPath.'/'))) {
                continue;
            }
            if (strlen($entryPath) > $bestLen) {
                $best = $entry;
                $bestLen = strlen($entryPath);
            }
        }

        if ($best === null) {
            return [
                'label' => 'This page',
                'url' => $this->absolute($url),
                'title' => 'This page',
                'description' => 'This admin page is open. Ask for the next step on this record, or search for the page you need.',
            ];
        }

        $title = $this->pageTitle($path, (string) $best['title']);

        return [
            'label' => $title,
            'url' => $this->absolute($url),
            'title' => $title,
            'description' => $best['description'],
        ];
    }

    public function readableLabel(string $url): ?string
    {
        $destination = $this->destinations->matchUrl($url);
        if ($destination !== null) {
            return $destination['title'];
        }

        $path = $this->pathOf(strtok($url, '?') ?: $url);
        $known = $this->knownPathLabels();
        if (isset($known[$path])) {
            return $known[$path];
        }

        $entry = $this->catalogEntry($url);
        if ($entry === null) {
            return null;
        }

        $title = trim((string) $entry['title']);
        if ($title === '') {
            return null;
        }

        return $title === strtolower($title) ? ucwords($title) : $title;
    }

    public function rewriteLinkLabels(string $text): string
    {
        return preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function (array $match) {
            $label = $this->readableLabel($match[2]) ?? $match[1];

            return '['.$label.']('.$match[2].')';
        }, $text) ?? $text;
    }

    public function allowed(string $url, ?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }

        $path = $this->pathOf($url);
        if ($path === '' || ! str_starts_with($path, 'admin')) {
            return false;
        }

        if ($user->user_type === 'super-admin') {
            return true;
        }

        $request = Request::create('/'.$path, 'GET');
        $workspace = AdminWorkspace::workspaceForPath($path);
        if (is_string($workspace) && in_array($workspace, AdminWorkspace::keys(), true) && ! AdminWorkspace::userCanEnter($workspace)) {
            return false;
        }
        if (AdminWorkspace::requestIsSettings($request) && ! AdminWorkspace::userCanEnter(AdminWorkspace::SETTINGS)) {
            return false;
        }
        if (AdminWorkspace::requestIsAccounts($request) && ! AdminWorkspace::userCanEnter(AdminWorkspace::ACCOUNTS)) {
            return false;
        }
        if (! $this->passesPeopleAccess($path, $user) || ! $this->passesTrainingAccess($path, $user)) {
            return false;
        }
        if (str_starts_with($path, 'admin/settings/timesheet')) {
            $people = app(\Modules\AdminModule\Services\PeopleWorkspace::class);
            if (! $people->isHr($user) && ! Gate::forUser($user)->allows('people_hr')) {
                return false;
            }
        }

        $entry = $this->catalogEntry($url);
        if ($entry !== null && ! $this->passesRequiredGate((string) ($entry['required_gate'] ?? ''), $user)) {
            return false;
        }

        return $this->accessFilter->isAllowed($path);
    }

    /**
     * @return list<array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>
     */
    private function buildCatalog(): array
    {
        $entries = [];

        foreach ($this->destinations->catalogPages() as $page) {
            $this->push(
                $entries,
                (string) ($page['url'] ?? ''),
                (string) ($page['title'] ?? ''),
                (string) ($page['workspace'] ?? ''),
                (string) ($page['keywords'] ?? ''),
                (string) ($page['required_gate'] ?? ''),
                (string) ($page['route_name'] ?? ''),
            );
        }

        foreach (AdminNavRegistry::items() as $item) {
            $this->push($entries, (string) ($item['url'] ?? ''), (string) ($item['label'] ?? ''), (string) ($item['group'] ?? ''), implode(' ', $item['paths'] ?? []));
        }

        foreach ([AdminSettingsRegistry::class, AdminReportsRegistry::class, AdminMarketingRegistry::class] as $registry) {
            foreach ($registry::sections() as $section) {
                foreach ($section['items'] ?? [] as $item) {
                    $permission = $item['permission'] ?? '';
                    $gate = is_array($permission) ? implode(',', $permission) : (string) $permission;
                    $this->push(
                        $entries,
                        (string) ($item['url'] ?? ''),
                        (string) ($item['label'] ?? ''),
                        (string) ($section['label'] ?? ''),
                        (string) ($item['label'] ?? ''),
                        $gate,
                    );
                }
            }
        }

        $menu = app(AdminController::class)->adminMenuWithRoutes();
        foreach ($menu as $item) {
            $this->push(
                $entries,
                (string) ($item['full_route'] ?? url((string) ($item['uri'] ?? ''))),
                (string) ($item['page_title'] ?? $item['route_name'] ?? ''),
                (string) ($item['module'] ?? ''),
                (string) ($item['keywords'] ?? ''),
            );
        }

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $name = (string) $route->getName();
            $uri = (string) $route->uri();
            if (! str_starts_with($name, 'admin.') || ! str_starts_with($uri, 'admin')) {
                continue;
            }
            if (str_contains($uri, '{')) {
                continue;
            }
            $this->push($entries, url($uri), str_replace(['admin.', '.', '-', '_'], [' ', ' ', ' ', ' '], $name), 'Admin', $name, '', $name);
        }

        return array_values($entries);
    }

    /**
     * @param  array<string, array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>  $entries
     */
    private function push(array &$entries, string $url, string $title, string $workspace, string $keywords, string $gate = '', string $routeName = ''): void
    {
        $url = trim($url);
        $title = trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', $title)) ?? $title);
        if ($url === '' || $title === '' || str_contains($url, '{')) {
            return;
        }

        $path = $this->pathOf($url);
        $key = $this->destinationKey($url);
        if ($path === '' || isset($entries[$key])) {
            return;
        }

        $entries[$key] = [
            'route_name' => $routeName,
            'url' => $this->absolute($url),
            'title' => $title,
            'workspace' => $workspace,
            'keywords' => trim($keywords.' '.$title),
            'description' => $workspace !== '' ? $title.' is in '.$workspace.'.' : $title.'.',
            'required_gate' => $gate,
        ];
    }

    /**
     * @param  array{title: string, keywords: string, description: string, url: string}  $entry
     * @param  list<string>  $terms
     */
    private function score(array $entry, array $terms, string $query, User $user): int
    {
        $haystack = strtolower($entry['title'].' '.$entry['keywords'].' '.$entry['description'].' '.$entry['url'].' '.($entry['route_name'] ?? ''));
        $visible = strtolower($entry['title'].' '.$entry['url'].' '.($entry['route_name'] ?? ''));
        foreach ($terms as $term) {
            if (! $this->haystackHas($haystack, $term)) {
                return 0;
            }
            if ($this->termRequiresVisibleMatch($term, $user) && ! $this->haystackHas($visible, $term)) {
                return 0;
            }
        }

        $score = $this->haystackHas($haystack, strtolower($query)) ? 8 : 0;
        foreach ($terms as $term) {
            if ($this->haystackHas(strtolower($entry['title']), $term)) {
                $score += 5;
            } else {
                $score += 2;
            }
        }

        return $score;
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

    private function pageTitle(string $path, string $fallback): string
    {
        if ($path === 'admin/ai-manager/my-issues') {
            return 'My Issues';
        }
        if ($path === 'admin/ai-manager/daily-report' || str_starts_with($path, 'admin/ai-manager/daily-report/')) {
            return 'Daily AI Report';
        }
        if ($path === 'admin/ai-manager/digests' || str_starts_with($path, 'admin/ai-manager/digests/')) {
            return 'AI Manager digest';
        }
        if ($path === 'admin/ai-manager/dashboard') {
            return 'AI Manager dashboard';
        }
        if ($path === 'admin/ai-manager/settings') {
            return 'AI Manager & Assistant';
        }
        if (preg_match('#^admin/lead/(\d+)$#', $path, $match) === 1) {
            return 'Lead #'.$match[1];
        }
        if (preg_match('#^admin/booking/details/([^/]+)$#', $path) === 1) {
            return 'Booking details';
        }

        return $fallback;
    }

    private function destinationKey(string $url): string
    {
        $path = $this->pathOf($url);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return $path.($query !== '' ? '?'.$query : '');
    }

    private function pathOf(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            $path = $url;
        }

        return trim($path, '/');
    }

    private function absolute(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        return url('/'.ltrim($url, '/'));
    }

    /**
     * @param  array{title: string, url: string}  $entry
     * @param  list<string>  $terms
     */
    private function titleHasAllTerms(array $entry, array $terms): bool
    {
        $title = strtolower($entry['title']);
        foreach ($terms as $term) {
            if (! $this->haystackHas($title, $term)) {
                return false;
            }
        }

        return $terms !== [];
    }

    /**
     * @param  array{title: string, url: string}  $entry
     */
    private function isUtilityPage(array $entry, string $query): bool
    {
        return $this->isUtilityPath($this->pathOf($entry['url']).' '.$entry['title'], $query);
    }

    private function isUtilityPath(string $value, string $query = ''): bool
    {
        $haystack = strtolower($value);
        $asked = strtolower($query);
        foreach (['search', 'ajax', 'trash', 'export', 'download', 'json'] as $word) {
            if ($asked !== '' && str_contains($asked, $word)) {
                continue;
            }
            if (preg_match('/(^|[\\/\\s_-])'.preg_quote($word, '/').'([\\/\\s_-]|$)/', $haystack) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}|null
     */
    private function catalogEntry(string $url): ?array
    {
        $index = $this->catalogIndex();
        $wanted = $this->destinationKey($url);
        if (isset($index[$wanted])) {
            return $index[$wanted];
        }

        return $index['path:'.$this->pathOf($url)] ?? null;
    }

    /**
     * @return array<string, array{route_name: string, url: string, title: string, workspace: string, keywords: string, description: string, required_gate: string}>
     */
    private function catalogIndex(): array
    {
        if ($this->catalogIndex !== null) {
            return $this->catalogIndex;
        }

        $index = [];
        foreach ($this->catalog() as $entry) {
            $index[$this->destinationKey($entry['url'])] = $entry;
            $pathKey = 'path:'.$this->pathOf($entry['url']);
            $index[$pathKey] ??= $entry;
        }

        return $this->catalogIndex = $index;
    }

    /**
     * @return array<string, string>
     */
    private function knownPathLabels(): array
    {
        return [
            'admin/lead/create' => 'Create lead',
            'admin/lead' => 'All Leads',
            'admin/booking/list' => 'Booking list',
            'admin/lead/todays-followups' => "Today's lead follow-ups",
            'admin/booking/todays-followups' => "Today's booking follow-ups",
            'admin/task-board' => 'Task Board',
            'admin/social-inbox/whatsapp/conversations' => 'WhatsApp chats',
            'admin/booking/list/offline-payment' => 'Offline payments',
            'admin/provider/onboarding-request' => 'Provider onboarding',
            'admin/people' => 'My workspace',
            'admin/people/team' => 'Team workspace',
            'admin/training' => 'My training',
            'admin/training/calls' => 'Call tests',
            'admin/settings/timesheet' => 'Timesheet settings',
        ];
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

    private function passesPeopleAccess(string $path, User $user): bool
    {
        $people = app(\Modules\AdminModule\Services\PeopleWorkspace::class);
        $userId = (string) $user->id;
        if (str_starts_with($path, 'admin/people/team')) {
            return $this->peopleFlag($userId, 'manager', fn () => $people->isManager($user) || $people->isHr($user));
        }
        if (str_starts_with($path, 'admin/people/approvals')) {
            return $this->peopleFlag($userId, 'approvals', fn () => $people->canReviewApprovals($user));
        }

        return true;
    }

    private function peopleFlag(string $userId, string $flag, callable $resolve): bool
    {
        $key = $userId.':'.$flag;
        if (! array_key_exists($key, $this->peopleAccessMemo)) {
            $this->peopleAccessMemo[$key] = (bool) $resolve();
        }

        return $this->peopleAccessMemo[$key];
    }

    private function passesTrainingAccess(string $path, User $user): bool
    {
        if ($user->user_type === 'super-admin') {
            return true;
        }

        return ! str_starts_with($path, 'admin/training/manage')
            && ! str_starts_with($path, 'admin/training/assign')
            && ! str_starts_with($path, 'admin/training/live')
            && ! str_starts_with($path, 'admin/training/calls/manage');
    }

    private function termRequiresVisibleMatch(string $term, User $user): bool
    {
        if ($user->user_type === 'super-admin') {
            return false;
        }

        return ($term === 'settings' && ! AdminWorkspace::userCanEnter(AdminWorkspace::SETTINGS))
            || ($term === 'accounts' && ! AdminWorkspace::userCanEnter(AdminWorkspace::ACCOUNTS));
    }

    private function passesRequiredGate(string $requiredGate, User $user): bool
    {
        $gates = array_values(array_filter(array_map('trim', explode(',', $requiredGate))));
        if ($gates === []) {
            return true;
        }

        foreach ($gates as $gate) {
            if (Gate::forUser($user)->allows($gate)) {
                return true;
            }
        }

        return false;
    }
}
