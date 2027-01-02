<?php

namespace Tests\Unit;

use Modules\AdminModule\Support\FollowupCannotTakeNowCatalog;
use Tests\TestCase;

class FollowupCannotTakeNowCatalogTest extends TestCase
{
    public function test_cannot_take_now_reasons_are_employee_side_and_include_other(): void
    {
        $reasons = FollowupCannotTakeNowCatalog::reasons();

        $this->assertSame('Was on another call', $reasons['another_call']);
        $this->assertSame('Other', $reasons[FollowupCannotTakeNowCatalog::OTHER]);
        $this->assertContains('Shift ended / going off duty', FollowupCannotTakeNowCatalog::presetTexts());
        $this->assertNotContains('Customer did not answer', FollowupCannotTakeNowCatalog::presetTexts());
        $this->assertNotContains('Other', FollowupCannotTakeNowCatalog::presetTexts());
    }

    public function test_reason_picker_partial_uses_searchable_select_and_keeps_text_target(): void
    {
        $html = (string) file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/followup/_cannot-take-now-reasons.blade.php'));
        $js = (string) file_get_contents(public_path('assets/admin-module/js/cannot-take-now-reasons.js'));

        $this->assertStringContainsString('js-select', $html);
        $this->assertStringContainsString('data-cannot-take-select', $html);
        $this->assertStringContainsString('FollowupCannotTakeNowCatalog::reasons()', $html);
        $this->assertStringContainsString('minimumResultsForSearch: 0', $js);
        $this->assertStringContainsString('composedReason', $js);
        $this->assertStringContainsString('liftForm(group)', $js);
        $this->assertStringNotContainsString('field.value = text', $js);
    }
}
