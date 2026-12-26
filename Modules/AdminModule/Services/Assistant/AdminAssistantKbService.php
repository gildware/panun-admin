<?php

namespace Modules\AdminModule\Services\Assistant;

class AdminAssistantKbService
{
    /**
     * @return list<array{title: string, keywords: string, body: string, links: list<array{label: string, url: string}>}>
     */
    public function search(string $topic, int $limit = 3): array
    {
        $topic = trim($topic);
        if ($topic === '') {
            return [];
        }

        $terms = preg_split('/[^a-z0-9]+/i', strtolower($topic)) ?: [];
        $terms = array_values(array_filter($terms, fn (string $term) => strlen($term) >= 3));
        $scored = [];
        foreach ($this->guides() as $guide) {
            $visible = strtolower($guide['title'].' '.$guide['keywords']);
            $haystack = strtolower($visible.' '.$guide['body']);
            $score = $this->haystackHas($visible, strtolower($topic)) ? 6 : 0;
            $visibleHit = false;
            foreach ($terms as $term) {
                if ($this->haystackHas($visible, $term)) {
                    $visibleHit = true;
                    $score += 3;
                } elseif ($this->haystackHas($haystack, $term)) {
                    $score += 1;
                }
            }
            if ($visibleHit && $score > 0) {
                $scored[] = ['score' => $score, 'guide' => $guide];
            }
        }

        usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return array_map(static fn (array $row) => $row['guide'], array_slice($scored, 0, $limit));
    }

    /**
     * @return list<array{title: string, keywords: string, body: string, links: list<array{label: string, url: string}>}>
     */
    private function guides(): array
    {
        $this->seedMissingGuides();

        $guides = [];
        $seen = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('ai_assistant_kb_articles')
            && \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->where('enabled', 1)->exists()) {
            foreach (\Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->where('enabled', 1)->get() as $article) {
                $raw = "---\ntitle: ".$article->title."\nkeywords: ".$article->keywords."\nrelated_routes: ".$article->related_routes."\n---\n".$article->body;
                $parsed = $this->parse($raw);
                if ($parsed !== null) {
                    $guides[] = $parsed;
                    $seen[(string) $article->slug] = true;
                    $seen[strtolower((string) $article->title)] = true;
                }
            }
        }

        foreach (glob(resource_path('assistant-kb/*.md')) ?: [] as $file) {
            $slug = basename($file, '.md');
            $parsed = $this->parse((string) file_get_contents($file));
            if ($parsed === null || isset($seen[$slug]) || isset($seen[strtolower($parsed['title'])])) {
                continue;
            }
            $guides[] = $parsed;
        }

        return $guides;
    }

    /**
     * @return array{title: string, keywords: string, body: string, links: list<array{label: string, url: string}>}|null
     */
    private function parse(string $raw): ?array
    {
        if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $match)) {
            return null;
        }

        $meta = [];
        foreach (preg_split('/\n/', $match[1]) ?: [] as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $meta[$key] = $value;
        }

        $links = [];
        foreach (preg_split('/\s*,\s*/', (string) ($meta['related_routes'] ?? '')) ?: [] as $routeSpec) {
            $routeName = $routeSpec;
            $params = [];
            if (str_contains($routeSpec, '?')) {
                [$routeName, $query] = explode('?', $routeSpec, 2);
                parse_str($query, $params);
            }
            if ($routeName === '' || ! \Illuminate\Support\Facades\Route::has($routeName)) {
                continue;
            }
            try {
                if ($routeName === 'admin.whatsapp.conversations.index') {
                    $params['channel'] = $params['channel'] ?? 'whatsapp';
                }
                $url = route($routeName, $params);
                $links[] = [
                    'label' => $this->linkLabel($routeName, $url),
                    'url' => $url,
                ];
            } catch (\Throwable) {
                continue;
            }
        }

        return [
            'title' => (string) ($meta['title'] ?? 'Guide'),
            'keywords' => (string) ($meta['keywords'] ?? ''),
            'body' => trim($match[2]),
            'links' => $links,
        ];
    }

    private function linkLabel(string $routeName, string $url): string
    {
        return app(AdminKnowledgeService::class)->readableLabel($url)
            ?? ucwords(str_replace(['admin.', '.', '_', '-'], ['', ' ', ' ', ' '], $routeName));
    }

    private function seedMissingGuides(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('ai_assistant_kb_articles')) {
            return;
        }

        $existing = \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->pluck('slug')->all();
        foreach (glob(resource_path('assistant-kb/*.md')) ?: [] as $file) {
            $slug = basename($file, '.md');
            if (in_array($slug, $existing, true)) {
                continue;
            }
            $raw = (string) file_get_contents($file);
            if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $match)) {
                continue;
            }
            $meta = [];
            foreach (preg_split('/\n/', $match[1]) ?: [] as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode(':', $line, 2));
                $meta[$key] = $value;
            }
            \Illuminate\Support\Facades\DB::table('ai_assistant_kb_articles')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'slug' => $slug,
                'title' => (string) ($meta['title'] ?? $slug),
                'keywords' => (string) ($meta['keywords'] ?? ''),
                'body' => trim($match[2]),
                'related_routes' => (string) ($meta['related_routes'] ?? ''),
                'enabled' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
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
