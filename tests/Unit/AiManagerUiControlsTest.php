<?php

namespace Tests\Unit;

use Tests\TestCase;

class AiManagerUiControlsTest extends TestCase
{
    public function test_ai_manager_views_use_searchable_selects(): void
    {
        $files = array_merge(
            glob(base_path('Modules/AdminModule/Resources/views/admin/ai-manager/*.blade.php')) ?: [],
            glob(base_path('Modules/AdminModule/Resources/views/settings/ai-manager.blade.php')) ?: []
        );

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $html = (string) file_get_contents($file);
            $html = (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}|@\w+(\([^)]*\))?/s', '', $html);
            preg_match_all('/<select\b[^>]*>/i', $html, $matches);

            foreach ($matches[0] as $tag) {
                $this->assertStringContainsString(
                    'js-select',
                    $tag,
                    basename($file).' still has a native select: '.$tag
                );
            }
        }
    }

    public function test_ai_manager_scripts_do_not_use_browser_dialogs(): void
    {
        $files = [
            public_path('assets/admin-module/js/admin-ai-manager.js'),
            public_path('assets/admin-module/js/admin-ai-assistant.js'),
        ];

        foreach ($files as $file) {
            $js = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:window\.)?(?:alert|confirm|prompt)\s*\(/',
                $js,
                basename($file).' still uses a browser dialog'
            );
        }
    }
}
