<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Modules\AdminModule\Services\CallbackLockService;
use Modules\AdminModule\Services\FollowupLockService;
use Modules\LeadManagement\Entities\SuperfoneCall;
use Tests\TestCase;

class FollowupLockEmployeeFlowTest extends TestCase
{
    public function test_lock_modal_uses_employee_labels_and_short_call_log(): void
    {
        $html = (string) file_get_contents(base_path('Modules/AdminModule/Resources/views/admin/followup-lock/modal.blade.php'));

        $this->assertStringContainsString("translate('Call_now')", $html);
        $this->assertStringContainsString("translate('WhatsApp_now')", $html);
        $this->assertStringContainsString("translate('Assigned_To')", $html);
        $this->assertStringContainsString('followup-lock__assignee', $html);
        $this->assertStringContainsString('followup-lock__details', $html);
        $this->assertStringContainsString('detail_rows', $html);
        $this->assertStringContainsString("translate('I_called')", $html);
        $this->assertStringContainsString("translate('I_messaged')", $html);
        $this->assertStringContainsString("translate('Cannot_take_now')", $html);
        $this->assertStringContainsString("translate('Why_I_cannot_take_this_now')", $html);
        $this->assertStringContainsString('adminmodule::admin.followup._cannot-take-now-reasons', $html);
        $this->assertStringContainsString('followup-lock-call-log-form', $html);
        $this->assertStringContainsString("translate('Save_this_call_log_follow_up_will_close')", $html);
        $this->assertStringContainsString('followup-lock__upload', $html);
        $this->assertStringNotContainsString('open_call_log', $html);
    }

    public function test_lock_script_opens_short_call_log_instead_of_full_wrapup(): void
    {
        $js = (string) file_get_contents(public_path('assets/admin-module/js/followup-lock.js'));

        $this->assertStringContainsString('openShortCallLog', $js);
        $this->assertStringContainsString('followup-lock-call-log-form', $js);
        $this->assertStringContainsString('evaluateLockForm', $js);
        $this->assertStringContainsString('saveBtn.disabled = !ready', $js);
        $this->assertStringContainsString('Pick why you cannot take this follow-up now', $js);
        $this->assertStringContainsString('CannotTakeNowReasons', $js);
        $this->assertStringNotContainsString('nextReason.value = reason', $js);
        $this->assertStringNotContainsString('open_call_log', $js);
        $this->assertDoesNotMatchRegularExpression('/\b(?:window\.)?(?:alert|confirm|prompt)\s*\(/', $js);
    }

    public function test_short_call_log_route_is_allowed_during_lock(): void
    {
        $service = app(FollowupLockService::class);
        $request = Request::create('/admin/followup-lock/call-log', 'POST');
        $route = new \Illuminate\Routing\Route(['POST'], 'admin/followup-lock/call-log', []);
        $route->name('admin.followup-lock.call-log');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        $this->assertTrue($service->requestAllowedDuringLock($request, [
            'kind' => 'lead',
            'id' => '33',
        ]));
    }

    public function test_presence_heartbeat_is_allowed_during_lock(): void
    {
        $service = app(FollowupLockService::class);
        $request = Request::create('/admin/staff-presence/heartbeat', 'POST');
        $route = new \Illuminate\Routing\Route(['POST'], 'admin/staff-presence/heartbeat', []);
        $route->name('admin.staff-presence.heartbeat');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        $this->assertTrue($service->requestAllowedDuringLock($request, [
            'kind' => 'lead',
            'id' => '33',
        ]));
    }

    public function test_presence_heartbeat_is_allowed_during_callback_lock(): void
    {
        $request = Request::create('/admin/staff-presence/heartbeat', 'POST');
        $route = new \Illuminate\Routing\Route(['POST'], 'admin/staff-presence/heartbeat', []);
        $route->name('admin.staff-presence.heartbeat');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        $this->assertTrue(app(CallbackLockService::class)->requestAllowedDuringLock($request, new SuperfoneCall()));
    }

    public function test_call_log_defaults_fill_direct_outbound_skip(): void
    {
        $defaults = app(FollowupLockService::class)->callLogDefaults([
            'called_party_type' => 'customer',
            'contact_name' => 'Test Customer',
            'contact_phone' => '9999000123',
        ]);

        $this->assertSame('direct', $defaults['call_medium']);
        $this->assertSame('outbound', $defaults['call_direction']);
        $this->assertSame('single', $defaults['call_format']);
        $this->assertSame('customer', $defaults['called_party_type']);
        $this->assertSame('skip', $defaults['whatsapp_mode']);
        $this->assertSame('1', $defaults['followup_lock']);
        $this->assertNotSame('', $defaults['called_at']);
    }
}
