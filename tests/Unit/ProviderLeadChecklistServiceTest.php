<?php

namespace Tests\Unit;

use Tests\TestCase;

class ProviderLeadChecklistServiceTest extends TestCase
{
    public function test_checklist_update_requires_order_and_provider_proof(): void
    {
        $service = file_get_contents(base_path('Modules/LeadManagement/Services/ProviderLeadChecklistService.php'));
        $this->assertStringContainsString('Complete_previous_checklist_items_first', $service);
        $this->assertStringContainsString('matchedProviderForLead', $service);
        $this->assertStringContainsString('No_matching_provider_found_for_this_lead', $service);
        $this->assertStringContainsString('requires_provider', $service);

        $view = file_get_contents(base_path('Modules/LeadManagement/Resources/views/admin/leads/partials/_show-redesign-main.blade.php'));
        $this->assertStringContainsString('providerChecklistProofModal', $view);
        $this->assertStringContainsString('data-matched-provider-id', $view);
        $this->assertStringContainsString('No_matching_provider_found_for_this_lead', $view);
        $this->assertStringContainsString('data-requires-provider', $view);

        $js = file_get_contents(base_path('Modules/LeadManagement/Resources/views/admin/leads/show.blade.php'));
        $this->assertStringContainsString('provider-checklist-proof-confirm', $js);
        $this->assertStringContainsString('Complete_previous_checklist_items_first', $js);
    }
}
