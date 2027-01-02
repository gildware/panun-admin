@extends('adminmodule::layouts.new-master')

@section('title', 'AI Manager & Assistant')

@push('css_or_js')
<style>
    .aim-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
    .aim-tabs a { border: 1px solid #e5e7eb; border-radius: 999px; padding: 4px 10px; font-size: 12px; color: #1f2937; text-decoration: none; }
    .aim-tabs a.is-active { background: #43466e; border-color: #43466e; color: #fff; }
    .aim-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 16px; margin-bottom: 12px; }
    .aim-card h2 { font-size: 15px; margin: 0 0 10px; }
    .aim-field { margin-bottom: 12px; }
    .aim-field label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 4px; }
    .aim-field input[type="text"], .aim-field input[type="number"], .aim-field input[type="time"], .aim-field select, .aim-field textarea { width: 100%; max-width: 420px; min-height: 36px; border: 1px solid #d1d5db; border-radius: 8px; padding: 6px 10px; }
    .aim-field .select2-container, .aim-rule-grid .select2-container { width: 100% !important; max-width: 420px; }
    .aim-rule-grid .select2-container { max-width: none; }
    .aim-field .select2-container--default .select2-selection--single,
    .aim-field .select2-container--default .select2-selection--multiple,
    .aim-rule-grid .select2-container--default .select2-selection--single {
        min-height: 36px;
        border: 1px solid #d1d5db;
        border-radius: 8px;
    }
    .aim-check { display: flex; align-items: center; gap: 8px; font-size: 13px; margin-bottom: 6px; }
    .aim-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
    .aim-rule { border-top: 1px solid #f1f5f9; padding: 10px 0; }
    .aim-rule-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 8px; }
    .aim-muted { color: #64748b; font-size: 12px; }
    .aim-history { max-height: 280px; overflow: auto; font-size: 12px; }
    .aim-group { font-size: 13px; font-weight: 700; margin: 14px 0 4px; }
</style>
@endpush

@section('content')
<div class="settings-module">
    @include('adminmodule::settings.partials._sidebar', [
        'settingsSections' => $settingsSections,
        'activeSettingsSectionKey' => $activeSettingsSectionKey,
    ])
    <div class="settings-module-main">
        <div class="settings-module-header">
            <h1 class="settings-module-title">AI Manager & Assistant</h1>
            <p class="settings-module-desc">Every audit limit, alert hour, and assistant option lives here. Changes apply on the next run.</p>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="aim-tabs">
            @foreach(['general' => 'General', 'assistant' => 'Assistant access', 'actions' => 'Actions', 'notifications' => 'Notifications', 'escalation' => 'Escalation', 'rules' => 'Rules', 'model' => 'AI model', 'kb' => 'Knowledge base'] as $key => $label)
                <a href="{{ route('admin.ai-manager.settings', ['tab' => $key]) }}" class="{{ $tab === $key ? 'is-active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        @if($tab !== 'kb')
        <form method="post" action="{{ route('admin.ai-manager.settings.save') }}">
            @csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif

        @if($tab === 'general')
            <div class="aim-card">
                <label class="aim-check"><input type="checkbox" name="enabled" value="1" @checked(config('ai_manager.enabled'))> AI Manager enabled</label>
                <label class="aim-check"><input type="checkbox" name="assistant_enabled" value="1" @checked(config('ai_manager.assistant_enabled', false))> AI Bot enabled</label>
                <p class="aim-muted">Shows the floating Panun Bot in the admin panel. Off by default.</p>
                <div class="aim-field"><label>Timezone</label><input type="text" name="timezone" value="{{ config('ai_manager.timezone') }}"></div>
                <div class="aim-field"><label>Fast audit, minutes</label><input type="number" min="1" name="audit_fast_minutes" value="{{ config('ai_manager.audit.fast_minutes', 5) }}"></div>
                <div class="aim-field"><label>Standard audit, minutes</label><input type="number" min="1" name="audit_standard_minutes" value="{{ config('ai_manager.audit.standard_minutes', 30) }}"></div>
                <div class="aim-field"><label>Deep audit at</label><input type="time" name="audit_deep_at" value="{{ config('ai_manager.audit.deep_at', '02:00') }}"></div>
            </div>
        @elseif($tab === 'assistant')
            <div class="aim-card">
                <h2>AI Bot</h2>
                <label class="aim-check"><input type="checkbox" name="assistant_enabled" value="1" @checked(config('ai_manager.assistant_enabled', false))> AI Bot enabled</label>
                <p class="aim-muted">Shows the floating Panun Bot in the admin panel. Off by default.</p>
            </div>
            <div class="aim-card">
                <h2>Who can use the assistant</h2>
                @foreach(['employee' => 'Employee', 'team_lead' => 'Team Lead', 'super_admin' => 'Super-admin'] as $role => $label)
                    <label class="aim-check"><input type="checkbox" name="assistant_roles[]" value="{{ $role }}" @checked(in_array($role, config('ai_manager.assistant.roles', []), true))> {{ $label }}</label>
                @endforeach
                <div class="aim-field">
                    <label>Employee data scope</label>
                    <select name="assistant_scope" class="js-select" data-placeholder="Search scope">
                        <option value="own" @selected(config('ai_manager.assistant.scope') === 'own')>Own records only</option>
                        <option value="permitted" @selected(config('ai_manager.assistant.scope', 'permitted') === 'permitted')>Records they can view</option>
                    </select>
                </div>
                <div class="aim-field">
                    <label>Turn the assistant off for these employees</label>
                    <select name="assistant_disabled_user_ids[]" class="js-select" multiple data-placeholder="Search employees">
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected(in_array($employee->id, config('ai_manager.assistant.disabled_user_ids', []), true))>{{ trim($employee->first_name.' '.$employee->last_name) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="aim-card">
                <h2>Tools by role</h2>
                @foreach(['employee', 'team_lead', 'super_admin'] as $role)
                    <p class="aim-muted">{{ str_replace('_', ' ', $role) }}</p>
                    @foreach(['navigation', 'how_to', 'own_findings', 'team_findings', 'bi', 'sql', 'financial'] as $tool)
                        <label class="aim-check"><input type="checkbox" name="tool_{{ $role }}_{{ $tool }}" value="1" @checked(config('ai_manager.assistant.tools.'.$role.'.'.$tool))> {{ str_replace('_', ' ', $tool) }}</label>
                    @endforeach
                @endforeach
            </div>
        @elseif($tab === 'actions')
            <div class="aim-card">
                <label class="aim-check"><input type="checkbox" name="actions_enabled" value="1" @checked(config('ai_manager.actions.enabled'))> Actions allowed after Confirm</label>
                <div class="aim-field"><label>Confirm card expiry, minutes</label><input type="number" min="1" name="actions_confirm_minutes" value="{{ config('ai_manager.actions.confirm_minutes', 10) }}"></div>
                <p class="aim-muted">Write tools are stored here and still wait for a later build. Nothing runs from chat yet.</p>
                @foreach(config('ai_manager.actions.allowed', []) as $action => $on)
                    <label class="aim-check"><input type="checkbox" name="action_{{ $action }}" value="1" @checked($on)> {{ str_replace('_', ' ', $action) }}</label>
                    <div class="aim-field">
                        @foreach(['employee', 'team_lead', 'super_admin'] as $role)
                            <label class="aim-check"><input type="checkbox" name="action_roles_{{ $action }}[]" value="{{ $role }}" @checked(in_array($role, config('ai_manager.actions.roles.'.$action, []), true))> {{ $role }}</label>
                        @endforeach
                    </div>
                @endforeach
                <h2>Never allowed</h2>
                <ul>@foreach($neverAllowed as $item)<li>{{ $item }}</li>@endforeach</ul>
            </div>
        @elseif($tab === 'notifications')
            <div class="aim-card">
                <label class="aim-check"><input type="checkbox" name="notifications_bell" value="1" @checked(config('ai_manager.notifications.bell', true))> Admin bell</label>
                <label class="aim-check"><input type="checkbox" name="notifications_fcm" value="1" @checked(config('ai_manager.notifications.fcm', true))> FCM push</label>
                <label class="aim-check"><input type="checkbox" disabled> WhatsApp to staff is off until a template is configured</label>
                <div class="aim-field"><label>Working hours start</label><input type="time" name="working_hours_start" value="{{ config('ai_manager.notifications.working_hours_start') }}"></div>
                <div class="aim-field"><label>Working hours end</label><input type="time" name="working_hours_end" value="{{ config('ai_manager.notifications.working_hours_end') }}"></div>
                <div class="aim-field">
                    <label>Working days</label>
                    @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $num => $label)
                        <label class="aim-check"><input type="checkbox" name="weekdays[]" value="{{ $num }}" @checked(in_array($num, config('ai_manager.notifications.weekdays', [1,2,3,4,5,6,7]), true))> {{ $label }}</label>
                    @endforeach
                </div>
                <div class="aim-field"><label>Holidays, comma-separated dates</label><input type="text" name="holidays" value="{{ implode(', ', config('ai_manager.notifications.holidays', [])) }}"></div>
                <div class="aim-field">
                    <label>Outside working hours</label>
                    <select name="outside_hours" class="js-select" data-placeholder="Search hours option">
                        <option value="digest" @selected(config('ai_manager.notifications.outside_hours') === 'digest')>Hold push and add to the next digest</option>
                        <option value="send" @selected(config('ai_manager.notifications.outside_hours') === 'send')>Send anyway</option>
                    </select>
                </div>
                <div class="aim-field"><label>Max push per user per hour</label><input type="number" min="1" name="max_per_hour" value="{{ config('ai_manager.notifications.max_per_hour') }}"></div>
                <div class="aim-field">
                    <label>Minimum severity for a push</label>
                    <select name="min_severity" class="js-select" data-placeholder="Search severity">
                        @foreach(['critical', 'high', 'medium', 'low'] as $sev)
                            <option value="{{ $sev }}" @selected(config('ai_manager.notifications.min_severity') === $sev)>{{ $sev }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="aim-field">
                    <label>Re-notify</label>
                    <select name="renotify" class="js-select" data-placeholder="Search re-notify">
                        <option value="severity_bump" @selected(config('ai_manager.notifications.renotify', 'severity_bump') === 'severity_bump')>Only on severity bump</option>
                        <option value="hours" @selected(config('ai_manager.notifications.renotify') === 'hours')>Every N hours while open</option>
                    </select>
                </div>
                <div class="aim-field"><label>Re-notify hours</label><input type="number" min="1" name="renotify_hours" value="{{ config('ai_manager.notifications.renotify_hours', 24) }}"></div>
                <label class="aim-check"><input type="checkbox" name="digest_employee_enabled" value="1" @checked(config('ai_manager.digest.employee_enabled', true))> Morning digest</label>
                <div class="aim-field"><label>Employee digest at</label><input type="time" name="digest_employee_at" value="{{ config('ai_manager.digest.employee_at') }}"></div>
                <label class="aim-check"><input type="checkbox" name="digest_leaders_enabled" value="1" @checked(config('ai_manager.digest.leaders_enabled', true))> Team-lead digest</label>
                <label class="aim-check"><input type="checkbox" name="digest_super_admin_enabled" value="1" @checked(config('ai_manager.digest.super_admin_enabled', true))> Super-admin digest</label>
                <div class="aim-field"><label>Leaders digest at</label><input type="time" name="digest_leaders_at" value="{{ config('ai_manager.digest.leaders_at') }}"></div>
                <label class="aim-check"><input type="checkbox" name="digest_daily_work_enabled" value="1" @checked(config('ai_manager.digest.daily_work_enabled', true))> End of day work report</label>
                <div class="aim-field"><label>End of day work report at</label><input type="time" name="digest_daily_work_at" value="{{ config('ai_manager.digest.daily_work_at', '22:30') }}"></div>
            </div>
        @elseif($tab === 'escalation')
            <div class="aim-card">
                <label class="aim-check"><input type="checkbox" name="escalation_enabled" value="1" @checked(config('ai_manager.escalation.enabled'))> Escalation enabled</label>
                <div class="aim-field">
                    <label>Chain</label>
                    <select name="escalation_chain" class="js-select" data-placeholder="Search chain">
                        <option value="team_lead_then_super" @selected(config('ai_manager.escalation.chain', 'team_lead_then_super') === 'team_lead_then_super')>Team Lead, then super-admin</option>
                        <option value="super_admin" @selected(config('ai_manager.escalation.chain') === 'super_admin')>Super-admin only</option>
                        <option value="none" @selected(config('ai_manager.escalation.chain') === 'none')>No escalation</option>
                    </select>
                </div>
                <div class="aim-field"><label>Critical unresolved, minutes</label><input type="number" min="1" name="critical_minutes" value="{{ config('ai_manager.escalation.critical_minutes') }}"></div>
                <div class="aim-field"><label>High unresolved, minutes</label><input type="number" min="1" name="high_minutes" value="{{ config('ai_manager.escalation.high_minutes') }}"></div>
                <div class="aim-field"><label>Super-admin after, hours</label><input type="number" min="1" name="super_admin_hours" value="{{ config('ai_manager.escalation.super_admin_hours') }}"></div>
                <div class="aim-field">
                    <label>Unowned findings</label>
                    <select name="escalation_triage" class="js-select" data-placeholder="Search unowned option">
                        <option value="gate_holders" @selected(config('ai_manager.escalation.triage', 'gate_holders') === 'gate_holders')>Team leads, then super-admins</option>
                        <option value="selected" @selected(config('ai_manager.escalation.triage') === 'selected')>Selected employees</option>
                    </select>
                </div>
                <div class="aim-field">
                    <label>Selected triage employees</label>
                    <select name="triage_user_ids[]" class="js-select" multiple data-placeholder="Search employees">
                        @foreach($employees as $employee)
                            <option value="{{ $employee->id }}" @selected(in_array($employee->id, config('ai_manager.escalation.triage_user_ids', []), true))>{{ trim($employee->first_name.' '.$employee->last_name) }}</option>
                        @endforeach
                    </select>
                </div>
                <h2>Team mapping</h2>
                @foreach($employees as $employee)
                    @if($employee->user_type !== 'super-admin')
                        <div class="aim-field">
                            <label>{{ trim($employee->first_name.' '.$employee->last_name) }}</label>
                            <select class="js-select" name="team_lead_by_user[{{ $employee->id }}]" class="js-select" data-placeholder="Search team lead">
                                <option value="">Team Lead role</option>
                                @foreach($employees as $lead)
                                    <option value="{{ $lead->id }}" @selected(config('ai_manager.escalation.team_lead_by_user.'.$employee->id) === $lead->id)>{{ trim($lead->first_name.' '.$lead->last_name) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                @endforeach
            </div>
        @elseif($tab === 'rules')
            <div class="aim-card">
                <label class="aim-check"><input type="checkbox" name="confirm_disable" value="1"> Confirm: turning a rule off dismisses its open findings with the reason “rule disabled”.</label>
                @php $groups = ['leads' => 'Leads', 'bookings' => 'Bookings', 'comms' => 'Calls, WhatsApp and intake', 'tasks' => 'Tasks, providers and customers']; @endphp
                @foreach($groups as $group => $label)
                    <div class="aim-group">{{ $label }}</div>
                    @foreach($ruleRows as $key => $rule)
                        @continue(($rule['group'] ?? '') !== $group)
                        <div class="aim-rule">
                            <strong>{{ $rule['title'] ?? $key }}</strong>
                            <div class="aim-muted">{{ $key }}</div>
                            <div class="aim-rule-grid">
                                <label class="aim-check"><input type="checkbox" name="rules[{{ $key }}][enabled]" value="1" @checked(!empty($rule['enabled']))> Enabled</label>
                                <select name="rules[{{ $key }}][severity]" class="js-select" data-placeholder="Search severity">
                                    @foreach(['critical','high','medium','low'] as $sev)
                                        <option value="{{ $sev }}" @selected(($rule['severity'] ?? '') === $sev)>{{ $sev }}</option>
                                    @endforeach
                                </select>
                                @foreach(['hours','minutes','days','count','score','seconds','critical_hours','critical_minutes','recent_days'] as $field)
                                    @if(array_key_exists($field, $rule))
                                        <input type="number" min="1" name="rules[{{ $key }}][{{ $field }}]" value="{{ $rule[$field] }}" placeholder="{{ $field }}">
                                    @endif
                                @endforeach
                                <label class="aim-check"><input type="checkbox" name="rules[{{ $key }}][notify_owner]" value="1" @checked($rule['notify_owner'] ?? true)> Notify owner</label>
                                <label class="aim-check"><input type="checkbox" name="rules[{{ $key }}][notify_team_lead]" value="1" @checked(!empty($rule['notify_team_lead']))> Notify team lead</label>
                                <input type="number" min="1" name="rules[{{ $key }}][escalate_after_minutes]" value="{{ $rule['escalate_after_minutes'] ?? '' }}" placeholder="Escalate after minutes">
                                <button type="button" class="btn btn-sm btn-outline-secondary aim-dry-run" data-rule="{{ $key }}">Run now (dry run)</button>
                                <span class="aim-muted aim-dry-result" data-rule="{{ $key }}"></span>
                            </div>
                            @php $fieldChoices = $rule['field_choices'] ?? $rule['fields'] ?? []; @endphp
                            @if(is_array($fieldChoices) && $fieldChoices !== [])
                                <div class="aim-muted">Required fields</div>
                                @foreach($fieldChoices as $field)
                                    <label class="aim-check"><input type="checkbox" name="rules[{{ $key }}][fields][]" value="{{ $field }}" @checked(in_array($field, (array) ($rule['fields'] ?? []), true))> {{ $field }}</label>
                                @endforeach
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        @elseif($tab === 'model')
            <div class="aim-card">
                <div class="aim-field">
                    <label>Provider</label>
                    <select name="model_provider" class="js-select" data-placeholder="Search provider">
                        <option value="gemini" selected>Gemini</option>
                        <option value="openai" disabled>OpenAI (needs a key in AI Configuration)</option>
                        <option value="claude" disabled>Claude (needs a key in AI Configuration)</option>
                    </select>
                </div>
                <div class="aim-field"><label>Model</label><input type="text" name="model_name" value="{{ config('ai_manager.model.model', 'gemini-2.5-flash') }}"></div>
                <div class="aim-field"><label>Max tool rounds</label><input type="number" min="1" name="max_tool_rounds" value="{{ config('ai_manager.model.max_tool_rounds', 10) }}"></div>
                <div class="aim-field"><label>Max output tokens</label><input type="number" min="1" name="max_output_tokens" value="{{ config('ai_manager.model.max_output_tokens', 4096) }}"></div>
                <div class="aim-field"><label>Daily token budget</label><input type="number" min="1" name="daily_token_budget" value="{{ config('ai_manager.model.daily_token_budget', 200000) }}"></div>
                <label class="aim-check"><input type="checkbox" name="digest_use_ai" value="1" @checked(config('ai_manager.digest.use_ai'))> Use AI for digests</label>
            </div>
        @endif

        @if($tab !== 'kb')
            <div class="aim-actions">
                <button class="btn btn-primary" type="submit">Save</button>
            </div>
        </form>
        <form method="post" action="{{ route('admin.ai-manager.settings.reset') }}" class="aim-actions">
            @csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
            <button class="btn btn-outline-secondary" type="submit">Reset this tab to default</button>
        </form>
        @endif

        @if($tab === 'kb')
            <div class="aim-card">
                <form method="post" action="{{ route('admin.ai-manager.settings.rebuild') }}">@csrf<button class="btn btn-outline-secondary" type="submit">Rebuild page catalog</button></form>
            </div>
            @foreach($articles as $article)
                <form method="post" action="{{ route('admin.ai-manager.settings.save') }}" class="aim-card">
                    @csrf
                    <input type="hidden" name="tab" value="kb">
                    <input type="hidden" name="id" value="{{ $article->id }}">
                    <div class="aim-field"><label>Title</label><input type="text" name="title" value="{{ $article->title }}"></div>
                    <div class="aim-field"><label>Slug</label><input type="text" name="slug" value="{{ $article->slug }}"></div>
                    <div class="aim-field"><label>Keywords</label><input type="text" name="keywords" value="{{ $article->keywords }}"></div>
                    <div class="aim-field"><label>Related routes</label><input type="text" name="related_routes" value="{{ $article->related_routes }}"></div>
                    <div class="aim-field"><label>Guide</label><textarea name="body" rows="5">{{ $article->body }}</textarea></div>
                    <label class="aim-check"><input type="checkbox" name="enabled" value="1" @checked($article->enabled)> Enabled</label>
                    <button class="btn btn-primary btn-sm" type="submit">Save guide</button>
                </form>
            @endforeach
            <form method="post" action="{{ route('admin.ai-manager.settings.save') }}" class="aim-card">
                @csrf
                <input type="hidden" name="tab" value="kb">
                <h2>Add a guide</h2>
                <div class="aim-field"><label>Title</label><input type="text" name="title" required></div>
                <div class="aim-field"><label>Slug</label><input type="text" name="slug" required></div>
                <div class="aim-field"><label>Keywords</label><input type="text" name="keywords"></div>
                <div class="aim-field"><label>Related routes</label><input type="text" name="related_routes"></div>
                <div class="aim-field"><label>Guide</label><textarea name="body" rows="4" required></textarea></div>
                <label class="aim-check"><input type="checkbox" name="enabled" value="1" checked> Enabled</label>
                <button class="btn btn-primary" type="submit">Add guide</button>
            </form>
        @endif

        <div class="aim-card">
            <h2>Change history</h2>
            <div class="aim-history">
                @forelse($history as $row)
                    <div>{{ $row['created_at'] }} · {{ $row['scope'] }} · {{ $row['item_key'] }}</div>
                @empty
                    <div class="aim-muted">No changes yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
<script>
document.querySelectorAll('.aim-dry-run').forEach(function (button) {
    button.addEventListener('click', function () {
        var rule = button.getAttribute('data-rule');
        var result = document.querySelector('.aim-dry-result[data-rule="' + rule + '"]');
        result.textContent = 'Checking…';
        fetch(@json(route('admin.ai-manager.settings.dry-run')), {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json'},
            body: JSON.stringify({rule: rule})
        }).then(function (res) { return res.json(); }).then(function (data) {
            result.textContent = (data.matches ?? 0) + ' records match';
        }).catch(function () { result.textContent = 'Dry run failed'; });
    });
});
</script>
@endpush
