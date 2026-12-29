<div class="card">
    <div class="card-body py-2 px-3">
        <h3 class="c1 mb-1">Call wrap-up snooze</h3>
        <p class="text-muted small mb-2">These limits apply to assigned unfinished calls. Each call can still be snoozed twice.</p>
        <form method="post" action="{{ route('admin.lead.configuration.call-wrapup-snooze') }}" class="row g-2 align-items-end">
            @csrf
            <input type="hidden" name="return_tab" value="general-tab-pane">
            <div class="col-md-4">
                <label class="form-label mb-1" for="callWrapupSnoozeMinutes">Snooze time (minutes)</label>
                <input type="number"
                       class="form-control"
                       id="callWrapupSnoozeMinutes"
                       name="call_wrapup_snooze_minutes"
                       min="{{ \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_MINUTES_MIN }}"
                       max="{{ \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_MINUTES_MAX }}"
                       value="{{ old('call_wrapup_snooze_minutes', $callWrapupSnoozeMinutes ?? 5) }}"
                       required>
            </div>
            <div class="col-md-4">
                <label class="form-label mb-1" for="callWrapupMaxConcurrentSnooze">Max concurrent calls snoozed</label>
                <input type="number"
                       class="form-control"
                       id="callWrapupMaxConcurrentSnooze"
                       name="call_wrapup_max_concurrent_snooze"
                       min="{{ \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_CONCURRENT_MIN }}"
                       max="{{ \Modules\LeadManagement\Services\CallWrapupService::LOCK_SNOOZE_CONCURRENT_MAX }}"
                       value="{{ old('call_wrapup_max_concurrent_snooze', $callWrapupMaxConcurrentSnooze ?? 2) }}"
                       required>
            </div>
            <div class="col-md-4">
                @can('lead_configuration_update')
                    <button type="submit" class="btn btn-primary">{{ translate('Save') }}</button>
                @endcan
            </div>
        </form>
    </div>
</div>
