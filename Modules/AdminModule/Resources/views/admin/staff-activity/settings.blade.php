@extends('adminmodule::layouts.new-master')

@section('title', 'Activity Tracking & Alert Settings')

@section('content')
@include('adminmodule::admin.staff-activity._styles')

<div class="main-content">
    <div class="container-fluid sa-scope py-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <h2 class="h5 mb-0 fw-bold" style="color:var(--sa-dark)">Activity Tracking &amp; Alert Settings</h2>
                <div style="font-size:12.5px;color:var(--sa-muted)">Configure idle/away detection thresholds, call-check windows, default fallback shift hours, and WhatsApp shift alerts.</div>
            </div>
            <div class="sa-tools">
                <a href="{{ route('admin.staff-activity.shifts') }}" class="sa-btn-primary">Employee Shift Roster</a>
                <a href="{{ route('admin.staff-activity.index') }}" class="sa-btn-outline">&larr; Back to Live Shift Board</a>
            </div>
        </div>

        <div class="sa-mock mb-3" style="border-left:4px solid var(--sa-ai)">
            <div class="sa-mock-body d-flex align-items-center justify-content-between flex-wrap gap-2" style="padding:12px 16px">
                <div>
                    <b style="color:var(--sa-dark)">Looking to set employee shifts, weekly offs, or day overrides?</b>
                    <div style="font-size:12.5px;color:var(--sa-muted)">Employee Shift Roster is now a dedicated page for recurring split shifts, reusable templates, monthly schedules, and date-specific overrides.</div>
                </div>
                <div class="sa-tools">
                    <a href="{{ route('admin.staff-activity.shifts', ['tab' => 'weekly']) }}" class="sa-btn-primary">Set Weekly Shifts &rarr;</a>
                    <a href="{{ route('admin.staff-activity.shifts') }}" class="sa-btn-outline">Monthly Sheet</a>
                    <a href="{{ route('admin.hr.configuration') }}" class="sa-btn-outline">Timesheet &amp; HR Config</a>
                </div>
            </div>
        </div>

        <div class="sa-mock">
            <div class="sa-mock-bar">
                <div class="sa-mock-title">Detection, Away Modal, Call-Check &amp; Escalation Thresholds</div>
            </div>
            <form method="POST" action="{{ route('admin.staff-activity.settings.save') }}" class="sa-mock-body">
                @csrf
                <div class="sa-grid2">
                    <div class="sa-field">
                        <label>Idle Cutoff (minutes)</label>
                        <input type="number" name="idle_cutoff_minutes" min="1" max="60" value="{{ $settings->idle_cutoff_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Offline Gap Start Timeout (minutes)</label>
                        <input type="number" name="offline_timeout_minutes" min="1" max="60" value="{{ $settings->offline_timeout_minutes ?? 10 }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Tab Background Flag (minutes)</label>
                        <input type="number" name="background_flag_minutes" min="2" max="120" value="{{ $settings->background_flag_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Away Reason Modal Trigger (&ge; min)</label>
                        <input type="number" name="away_modal_min_minutes" min="1" max="120" value="{{ $settings->away_modal_min_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Mid-Shift Drop Alert (minutes)</label>
                        <input type="number" name="mid_shift_drop_minutes" min="3" max="120" value="{{ $settings->mid_shift_drop_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Phone-Only Shift Alert (minutes)</label>
                        <input type="number" name="mobile_shift_alert_minutes" min="1" max="240" value="{{ $settings->mobile_shift_alert_minutes ?? 15 }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Late Login Nudge (+min after shift start)</label>
                        <input type="number" name="nudge_after_minutes" min="1" max="120" value="{{ $settings->nudge_after_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Manager Escalation (+min after shift start)</label>
                        <input type="number" name="escalate_after_minutes" min="2" max="240" value="{{ $settings->escalate_after_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Default Fallback Shift Start</label>
                        <input type="time" name="default_shift_start" value="{{ $settings->default_shift_start }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Default Fallback Shift End</label>
                        <input type="time" name="default_shift_end" value="{{ $settings->default_shift_end }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Call Live Check: Before (min)</label>
                        <input type="number" name="call_check_before_minutes" min="0" max="15" value="{{ $settings->call_check_before_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Call Live Check: After (min)</label>
                        <input type="number" name="call_check_after_minutes" min="0" max="15" value="{{ $settings->call_check_after_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field">
                        <label>Call Post-Check Window (min)</label>
                        <input type="number" name="call_post_check_minutes" min="2" max="60" value="{{ $settings->call_post_check_minutes }}" class="sa-input" required>
                    </div>
                    <div class="sa-field justify-content-center">
                        <label class="d-inline-flex align-items-center gap-2 mt-3" style="cursor:pointer">
                            <input type="checkbox" name="away_modal_allow_snooze" value="1" @checked($settings->away_modal_allow_snooze)>
                            <span>Allow 1x 2-min snooze on away popup</span>
                        </label>
                    </div>
                </div>

                <hr class="my-3">
                <div class="sa-field">
                    <label class="d-inline-flex align-items-center gap-2" style="cursor:pointer">
                        <input type="checkbox" name="whatsapp_alerts_enabled" value="1" @checked($settings->whatsapp_alerts_enabled)>
                        <span>Send WhatsApp template alerts on non-login / offline calls</span>
                    </label>
                </div>
                <div class="sa-grid2">
                    <div class="sa-field">
                        <label>WhatsApp Template Name (1 body param)</label>
                        <input type="text" name="whatsapp_template_name" value="{{ $settings->whatsapp_template_name }}" placeholder="e.g. staff_shift_login_reminder" class="sa-input">
                    </div>
                    <div class="sa-field">
                        <label>Template Language</label>
                        <input type="text" name="whatsapp_template_language" value="{{ $settings->whatsapp_template_language ?: 'en' }}" class="sa-input">
                    </div>
                </div>

                <div class="text-end mt-2">
                    <button type="submit" class="sa-btn-primary">Save Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
