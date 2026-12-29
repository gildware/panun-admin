<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminUiControlsTest extends TestCase
{
    public function test_admin_views_do_not_ship_native_selects(): void
    {
        $files = $this->adminViewFiles();
        $this->assertNotEmpty($files);

        $allowed = [
            'js-select',
            'js-select-manual',
            'zone-tree-select',
            'lead-area-select',
            'lead-temperature-select',
            'people-att-select',
            'data-date-month',
            'data-date-year',
        ];

        foreach ($files as $file) {
            $html = (string) file_get_contents($file);
            preg_match_all('/<select\b[^>]*>/i', $html, $matches);

            foreach ($matches[0] as $tag) {
                $ok = false;
                foreach ($allowed as $token) {
                    if (str_contains($tag, $token)) {
                        $ok = true;
                        break;
                    }
                }

                $this->assertTrue($ok, basename($file).' still has a native select: '.$tag);
            }
        }
    }

    public function test_admin_views_and_scripts_do_not_use_browser_dialogs(): void
    {
        $files = array_merge($this->adminViewFiles(), $this->adminScriptFiles());
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $contents = (string) file_get_contents($file);
            $contents = (string) preg_replace('/\{\{--.*?--\}\}|\/\*.*?\*\/|\/\/[^\n]*/s', '', $contents);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(?:window\.)?(?:alert|confirm|prompt)\s*\(/',
                $contents,
                basename($file).' still uses a browser dialog'
            );
        }
    }

    public function test_admin_layouts_include_designed_dialog_and_select_assets(): void
    {
        $layouts = [
            base_path('Modules/AdminModule/Resources/views/layouts/new-master.blade.php'),
            base_path('Modules/AdminModule/Resources/views/layouts/master.blade.php'),
        ];

        foreach ($layouts as $layout) {
            $html = (string) file_get_contents($layout);
            $this->assertStringContainsString('_admin-ui-dialog', $html);
            $this->assertStringContainsString('_admin-ui-controls-scripts', $html);
            $this->assertStringContainsString('_admin-ui-controls-assets', $html);
        }

        $custom = (string) file_get_contents(public_path('assets/admin-module/js/custom.js'));
        $this->assertStringContainsString('minimumResultsForSearch: 0', $custom);
        $this->assertStringContainsString('includeRemaining', $custom);
        $this->assertStringContainsString('repairAdminSelect2Container', $custom);
    }

    /**
     * @return list<string>
     */
    private function adminViewFiles(): array
    {
        $files = [];
        foreach (glob(base_path('Modules/*/Resources/views/**/*.blade.php')) ?: [] as $file) {
            $files[] = $file;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('Modules'), \FilesystemIterator::SKIP_DOTS)
        );

        $files = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function adminScriptFiles(): array
    {
        return array_values(array_filter([
            public_path('assets/admin-module/js/ai-improvise.js'),
            public_path('assets/admin-module/js/manual-call-log-wrapup.js'),
            public_path('assets/admin-module/js/service-variations-panel.js'),
            public_path('assets/chatting-module/js/chat-delete.js'),
            public_path('assets/task-board-module/js/task-board.js'),
            public_path('assets/admin-module/js/admin-ui-dialogs.js'),
        ], 'is_file'));
    }
}
