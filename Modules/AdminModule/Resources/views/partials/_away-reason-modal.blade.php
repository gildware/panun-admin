@php
    $awayUser = auth()->user();
    $isStaffEligible = $awayUser instanceof \Modules\UserManagement\Entities\User
        && in_array($awayUser->user_type, ADMIN_USER_TYPES, true)
        && ! app(\Modules\AdminModule\Services\ImpersonationService::class)->isActive();
    $awayCategories = \Modules\AdminModule\Entities\StaffPresencePeriod::AWAY_REASON_CATEGORIES;
@endphp

@if($isStaffEligible)
<style>
.pk-away-overlay{
  position:fixed;inset:0;z-index:20080;display:none;align-items:center;justify-content:center;
  padding:16px;background:rgba(15,23,42,.58);backdrop-filter:blur(2px);
}
.pk-away-overlay.is-open{display:flex}
.pk-away-card{
  width:100%;max-width:480px;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;
  border:1px solid #cbd5e1;border-top:4px solid #43466e;border-radius:14px;
  background:#fff;padding:0;box-shadow:0 20px 48px rgba(15,23,42,.28);
  font-family:"DM Sans",system-ui,-apple-system,sans-serif;color:#1e293b;
}
.pk-away-card.is-break-card{padding:15px 17px;overflow:visible;display:block}
.pk-away-head{
  display:flex;justify-content:space-between;align-items:center;gap:8px;
  padding:13px 16px;background:#fff;border-bottom:1px solid #e2e8f0;flex:none;
}
.pk-away-card.is-break-card .pk-away-head{padding:0 0 10px;margin-bottom:8px}
.pk-away-head b{font-size:15px;font-weight:800;color:#0f172a;letter-spacing:-.01em}
.pk-away-head-right{display:inline-flex;align-items:center;gap:6px;flex:none}
.pk-away-pill{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:700;padding:3px 9px;border-radius:99px;background:#fef2f2;color:#dc2626;border:1px solid #fecaca;white-space:nowrap}
.pk-away-x{
  border:1px solid #cbd5e1;background:#f8fafc;color:#334155;border-radius:7px;
  padding:3px 9px;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;line-height:1.4;
  transition:all .15s;white-space:nowrap;
}
.pk-away-x:hover{background:#e2e8f0;color:#0f172a;border-color:#94a3b8}
.pk-away-body{
  flex:1;overflow-y:auto;background:#f1f5f9;padding:13px 14px;
}

/* Individual Gap Card — crisp elevated white card on slate canvas */
.pk-away-gap-item{
  position:relative;z-index:1;margin-top:12px;
  border:1px solid #cbd5e1;border-radius:12px;background:#ffffff;
  box-shadow:0 2px 6px rgba(15,23,42,.06);
}
.pk-away-gap-item.has-open-dd{z-index:90}
.pk-away-gap-item:first-child{margin-top:0}
.pk-away-gap-box{
  background:#f8fafc;border-bottom:1px solid #e2e8f0;border-radius:11px 11px 0 0;
  padding:10px 13px;display:flex;justify-content:space-between;align-items:center;gap:10px;
}
.pk-away-gap-type{display:block;font-size:14.5px;font-weight:800;color:#0f172a;line-height:1.2}
.pk-away-gap-time{display:block;font-size:12px;font-weight:600;color:#64748b;line-height:1.3;margin-top:2px;font-variant-numeric:tabular-nums}
.pk-away-gap-box .pk-dur{
  font-size:14px;font-weight:800;color:#b91c1c;background:#fef2f2;
  border:1px solid #fecaca;border-radius:8px;padding:3px 9px;white-space:nowrap;
}
.pk-away-gap-body{padding:11px 13px 12px}
.pk-step-lbl{
  display:block;font-size:10.5px;font-weight:700;text-transform:uppercase;
  letter-spacing:.05em;color:#64748b;margin-bottom:6px;
}
.pk-field-lbl{
  display:block;font-size:11.5px;font-weight:700;color:#334155;margin-bottom:4px;
}
.pk-field-lbl .pk-req{color:#dc2626;margin-left:2px}
.pk-mode-row{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.pk-mode-btn{
  display:flex;align-items:center;justify-content:center;gap:5px;
  border-radius:8px;padding:7px 10px;
  font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s;
}
.pk-mode-btn[data-mode="working"]{border:1.5px solid #86efac;background:#ecfdf5;color:#065f46}
.pk-mode-btn[data-mode="working"]:hover{background:#d1fae5;border-color:#34d399}
.pk-mode-btn[data-mode="working"].is-sel-working{background:#059669;border-color:#059669;color:#fff;box-shadow:0 2px 8px rgba(5,150,105,.24)}
.pk-mode-btn[data-mode="break"]{border:1.5px solid #fdba74;background:#fff7ed;color:#9a3412}
.pk-mode-btn[data-mode="break"]:hover{background:#ffedd5;border-color:#fb923c}
.pk-mode-btn[data-mode="break"].is-sel-break{background:#ea580c;border-color:#ea580c;color:#fff;box-shadow:0 2px 8px rgba(234,88,12,.24)}
.pk-related-wrap{
  display:none;margin-top:11px;padding-top:11px;border-top:1px dashed #cbd5e1;
}
.pk-related-wrap.is-visible{display:block}
.pk-dd{position:relative;margin-bottom:10px}
.pk-dd-field{position:relative;display:flex;align-items:center}
.pk-dd-input{
  width:100%;border:1.5px solid #cbd5e1;border-radius:8px;padding:7px 30px 7px 10px;
  font-size:12.5px;font-weight:600;color:#0f172a;background:#fff;font-family:inherit;outline:none;cursor:pointer;
}
.pk-dd-input:focus{border-color:#43466e;box-shadow:0 0 0 3px rgba(67,70,110,.12);cursor:text}
.pk-dd-input.is-invalid{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
.pk-dd-input::placeholder{font-weight:500;color:#94a3b8}
.pk-dd-caret{
  position:absolute;right:5px;top:50%;transform:translateY(-50%);
  border:none;background:transparent;color:#64748b;cursor:pointer;padding:4px 6px;
  font-size:11px;line-height:1;display:flex;align-items:center;justify-content:center;
}
.pk-dd-menu{
  position:absolute;left:0;right:0;top:calc(100% + 4px);z-index:120;display:none;
  max-height:175px;overflow-y:auto;background:#fff;border:1px solid #cbd5e1;
  border-radius:9px;padding:4px;box-shadow:0 14px 30px rgba(15,23,42,.18);
}
.pk-dd.open-up .pk-dd-menu{top:auto;bottom:calc(100% + 4px)}
.pk-dd.is-open .pk-dd-menu{display:block}
.pk-dd-opt{
  width:100%;text-align:left;border:none;background:transparent;border-radius:6px;
  padding:7px 10px;font-size:12.5px;font-weight:600;color:#1e293b;cursor:pointer;
  display:flex;align-items:center;justify-content:space-between;font-family:inherit;
}
.pk-dd-opt:hover,.pk-dd-opt.is-hi{background:#f1f5f9}
.pk-dd-opt.is-sel{background:#eef2ff;color:#4338ca}
.pk-dd-empty{padding:8px 10px;font-size:12px;color:#94a3b8;text-align:center}
.pk-reason-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px}
.pk-rchip{
  border:1px solid #e2e8f0;background:#f8fafc;border-radius:7px;padding:4px 9px;
  font-size:12px;font-weight:600;cursor:pointer;color:#1e293b;font-family:inherit;
}
.pk-rchip.is-sel{background:#f1efff;border-color:#6d5dfc;color:#6d5dfc}
.pk-away-input{
  width:100%;border:1.5px solid #cbd5e1;border-radius:8px;padding:7px 10px;font-size:12.5px;
  font-family:inherit;color:#0f172a;background:#fff;margin-bottom:0;outline:none;
}
.pk-away-input:focus{border-color:#43466e;box-shadow:0 0 0 3px rgba(67,70,110,.12)}
.pk-away-input.is-invalid{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
textarea.pk-gap-note{resize:vertical;min-height:54px;line-height:1.4;display:block}
.pk-away-gap-foot{
  display:flex;justify-content:space-between;align-items:center;gap:10px;
  margin-top:10px;padding-top:9px;border-top:1px solid #f1f5f9;
}
.pk-gap-err{color:#dc2626;font-size:11.5px;font-weight:600;display:none;line-height:1.3}
.pk-away-save-one{
  background:#43466e;color:#fff;border:none;border-radius:8px;padding:6px 16px;
  font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;white-space:nowrap;margin-left:auto;
  transition:background .15s;
}
.pk-away-save-one:hover{background:#2f314d}
.pk-away-save-one:disabled{opacity:.6;cursor:not-allowed}
.pk-away-err{color:#dc2626;font-size:12px;font-weight:600;margin:0;padding:8px 14px 0;background:#f1f5f9;display:none}
.pk-away-foot{
  display:flex;justify-content:space-between;align-items:center;gap:8px;
  padding:11px 16px;background:#fff;border-top:1px solid #e2e8f0;flex:none;
}
.pk-away-card.is-break-card .pk-away-foot{padding:10px 0 0;margin-top:10px}
.pk-away-snooze{
  border:1px solid #cbd5e1;background:#fff;color:#475569;border-radius:8px;
  font-size:12px;font-weight:600;cursor:pointer;padding:6px 12px;font-family:inherit;
}
.pk-away-snooze:hover{background:#f8fafc;color:#0f172a;border-color:#94a3b8}
.pk-away-submit{background:#43466e;color:#fff;border:none;border-radius:8px;padding:7px 15px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.pk-away-submit:hover{background:#2f314d}
.pk-away-submit:disabled{opacity:.6;cursor:not-allowed}
/* Verified Call Check & Direct Call Log Picker inside Gap Cards */
.pk-call-verify{
  display:none;margin:10px 0 4px;padding:10px 12px;border-radius:9px;
  font-size:12px;line-height:1.45;border:1px solid #e2e8f0;background:#f8fafc;color:#334155;
}
.pk-call-verify.is-open{display:block}
.pk-call-verify.is-ok{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
.pk-call-verify.is-warn{background:#fffbeb;border-color:#fde68a;color:#92400e}
.pk-cv-head{display:flex;align-items:center;justify-content:space-between;gap:8px;font-weight:700;font-size:12.5px}
.pk-cv-sub{margin-top:4px;font-size:11.5px;color:#475569}
.pk-call-verify.is-ok .pk-cv-sub{color:#047857}
.pk-call-verify.is-warn .pk-cv-sub{color:#92400e}
.pk-cv-calls{margin-top:7px;display:flex;flex-direction:column;gap:5px}
.pk-cv-call-row{
  display:flex;align-items:center;justify-content:space-between;gap:8px;
  padding:6px 8px;border-radius:7px;background:#fff;border:1px solid #a7f3d0;font-size:11.5px;color:#0f172a;
}
.pk-cv-call-row a{color:#047857;font-weight:700;text-decoration:none;white-space:nowrap}
.pk-cv-call-row a:hover{text-decoration:underline}
.pk-cv-search-wrap{margin-top:8px}
.pk-cv-search{
  width:100%;height:32px;padding:0 10px;border:1px solid #fcd34d;border-radius:7px;
  background:#fff;font-size:12px;color:#0f172a;font-family:inherit;outline:none;
}
.pk-cv-search:focus{border-color:#059669;box-shadow:0 0 0 2px rgba(5,150,105,.12)}
.pk-cv-targets{
  margin-top:6px;max-height:144px;overflow-y:auto;display:flex;flex-direction:column;gap:4px;
}
.pk-cv-target{
  display:flex;align-items:center;justify-content:space-between;gap:8px;
  padding:6px 8px;border-radius:7px;background:#fff;border:1px solid #e2e8f0;
}
.pk-cv-target-info{min-width:0}
.pk-cv-target-title{font-size:12px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pk-cv-target-sub{font-size:11px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pk-cv-log-link{
  flex:none;display:inline-flex;align-items:center;gap:4px;
  padding:4px 9px;border-radius:6px;background:#059669;color:#fff !important;
  font-size:11px;font-weight:700;text-decoration:none;white-space:nowrap;
}
.pk-cv-log-link:hover{background:#047857;color:#fff !important;text-decoration:none}
.pk-cv-actions{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px}
.pk-cv-recheck{
  border:1px solid #d97706;background:#fff;color:#b45309;border-radius:7px;
  padding:4px 10px;font-size:11.5px;font-weight:700;cursor:pointer;font-family:inherit;
}
.pk-cv-recheck:hover{background:#fef3c7}
.pk-cv-recheck:disabled{opacity:.6;cursor:not-allowed}
.pk-dur-sub{display:inline-block;margin-left:6px;font-size:10.5px;font-weight:600;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;padding:1px 6px;border-radius:999px}
.pk-call-verify.is-info{background:#eff6ff;border-color:#bfdbfe;color:#1e3a8a}
.pk-call-verify.is-info .pk-cv-sub{color:#1d4ed8}
.pk-cv-call-row.is-unverified{border-color:#bfdbfe}
.pk-cv-proof-wrap{
  margin-top:9px;padding:8px 10px;border-radius:8px;background:#fff;
  border:1px dashed #94a3b8;
}
.pk-cv-proof-lbl{
  display:flex;align-items:center;justify-content:space-between;gap:6px;
  font-size:11.5px;font-weight:700;color:#334155;margin-bottom:5px;
}
.pk-cv-proof-opt{font-weight:600;color:#64748b;font-size:10.5px}
.pk-cv-proof-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.pk-call-proof-input{font-size:11.5px;color:#334155;max-width:100%}
.pk-cv-proof-clear{
  border:1px solid #cbd5e1;background:#f8fafc;color:#475569;border-radius:6px;
  padding:2px 7px;font-size:11px;font-weight:600;cursor:pointer;display:none;
}
.pk-cv-proof-clear:hover{background:#e2e8f0;color:#0f172a}
.pk-cv-proof-hint{margin-top:4px;font-size:10.5px;color:#64748b}
</style>

{{-- Mandatory Away Reason Modal --}}
<div class="pk-away-overlay" id="pk-away-reason-overlay" role="dialog" aria-modal="true" aria-labelledby="pk-away-modal-title">
    <div class="pk-away-card">
        <div class="pk-away-head">
            <b id="pk-away-modal-title">Explain Your Away Time</b>
            <div class="pk-away-head-right">
                <span class="pk-away-pill">Required · On-Shift</span>
                <button type="button" class="pk-away-x" id="pk-away-dismiss-top" title="Snooze for 2 minutes (1x only)" style="display:none">Snooze 2m &times;</button>
            </div>
        </div>
        <div class="pk-away-err" id="pk-away-err"></div>
        <div class="pk-away-body" id="pk-away-gaps-list"></div>
        <div class="pk-away-foot">
            <button type="button" class="pk-away-snooze" id="pk-away-snooze-btn" style="display:none">Snooze 2 min (1x)</button>
            <button type="button" class="pk-away-submit" id="pk-away-submit-btn">Submit &amp; Continue</button>
        </div>
    </div>
</div>

{{-- Pre-Break Reason Modal --}}
<div class="pk-away-overlay" id="pk-break-reason-overlay" role="dialog" aria-modal="true" aria-labelledby="pk-break-modal-title">
    <div class="pk-away-card is-break-card" style="border-color:#bae6fd;border-top-color:#0284c7">
        <div class="pk-away-head">
            <b id="pk-break-modal-title" style="color:#0369a1">Set Status Reason</b>
            <span class="pk-away-pill" style="background:#f0f9ff;color:#0284c7;border-color:#bae6fd" id="pk-break-status-badge">On Break</span>
        </div>
        <label class="pk-field-lbl" for="pk-break-reason-input" style="margin-top:8px">Reason <span class="pk-req">*</span></label>
        <div class="pk-dd" id="pk-break-dd" data-selected-cat="">
            <div class="pk-dd-field">
                <input type="text" id="pk-break-reason-input" class="pk-dd-input" placeholder="Search break reason..." autocomplete="off" required aria-required="true">
                <button type="button" class="pk-dd-caret" id="pk-break-reason-caret" tabindex="-1" aria-label="Toggle break reasons">&#9662;</button>
            </div>
            <div class="pk-dd-menu" id="pk-break-reason-menu"></div>
        </div>
        <div style="font-size:12px;font-weight:600;color:#64748b;margin:10px 0 6px">Expected Time <span style="color:#dc2626">*</span></div>
        <div class="pk-reason-chips" id="pk-break-dur-presets" style="margin-bottom:7px">
            <button type="button" class="pk-rchip" data-val="10" data-unit="minutes">10 min</button>
            <button type="button" class="pk-rchip is-sel" data-val="15" data-unit="minutes">15 min</button>
            <button type="button" class="pk-rchip" data-val="30" data-unit="minutes">30 min</button>
            <button type="button" class="pk-rchip" data-val="45" data-unit="minutes">45 min</button>
            <button type="button" class="pk-rchip" data-val="1" data-unit="hours">1 hr</button>
            <button type="button" class="pk-rchip" data-val="2" data-unit="hours">2 hrs</button>
        </div>
        <div style="display:grid;grid-template-columns:1fr 118px;gap:8px;margin-bottom:8px">
            <input type="text" id="pk-break-duration-value" class="pk-away-input" inputmode="decimal" value="15" placeholder="e.g. 15, 1.5, or 1h 30m" autocomplete="off">
            <select id="pk-break-duration-unit" class="pk-away-input js-select" aria-label="Duration unit">
                <option value="minutes" selected>Minutes</option>
                <option value="hours">Hours</option>
            </select>
        </div>
        <div style="margin-bottom:8px">
            <input type="text" id="pk-break-note" class="pk-away-input" placeholder="Short note (optional)" maxlength="500">
        </div>
        <div id="pk-break-err" style="display:none;color:#dc2626;font-size:12px;font-weight:600;margin-bottom:6px"></div>
        <div class="pk-away-foot">
            <button type="button" class="pk-away-snooze" id="pk-break-cancel-btn">Cancel</button>
            <button type="button" class="pk-away-submit" id="pk-break-confirm-btn">Confirm Status</button>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var CATEGORIES = @json($awayCategories);
    var MODE_GROUPS = @json(\Modules\AdminModule\Entities\StaffPresencePeriod::AWAY_REASON_GROUPS);
    var SUBMIT_URL = @json(route('admin.staff-presence.away-reason'));
    var SNOOZE_URL = @json(route('admin.staff-presence.snooze-away'));
    var STATUS_URL = @json(route('admin.staff-presence.status'));
    var VERIFY_CALL_URL = @json(route('admin.staff-presence.verify-gap-call'));
    var SEARCH_TARGETS_URL = @json(route('admin.staff-presence.search-call-targets'));

    var currentGaps = [];
    var currentSnoozeState = { can_snooze: false, snooze_remaining_seconds: 0, snooze_seconds: 120, snooze_used: false };
    var pendingBreakStatus = null;
    var dismissReopenTimer = null;
    var snoozeInFlight = false;

    function buildLogDirectCallUrl(baseUrl, prefill) {
        if (!baseUrl) return '#';
        var sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
        var params = [
            'open_call_log=1',
            'call_medium=direct'
        ];
        if (prefill && prefill.called_at) params.push('called_at=' + encodeURIComponent(prefill.called_at));
        if (prefill && prefill.min !== undefined && prefill.min !== '') params.push('call_dur_min=' + encodeURIComponent(prefill.min));
        if (prefill && prefill.sec !== undefined && prefill.sec !== '') params.push('call_dur_sec=' + encodeURIComponent(prefill.sec));
        return baseUrl + sep + params.join('&');
    }

    function loadCallTargetsInto(boxEl, query, prefill, rowEl) {
        var listEl = boxEl.querySelector('.pk-cv-targets');
        if (!listEl) return;
        listEl.innerHTML = '<div style="font-size:11px;color:#64748b;padding:4px 2px">Searching leads &amp; bookings...</div>';
        $.ajax({
            url: SEARCH_TARGETS_URL,
            type: 'GET',
            dataType: 'json',
            data: { q: query || '' },
            success: function (res) {
                var results = (res && res.data && res.data.results) ? res.data.results : [];
                if (!results.length) {
                    listEl.innerHTML = '<div style="font-size:11.5px;color:#64748b;padding:6px 4px">No matching lead or booking found. Try name, phone, or ID.</div>';
                    return;
                }
                var out = '';
                results.forEach(function (item) {
                    var href = buildLogDirectCallUrl(item.url, prefill);
                    out += '<div class="pk-cv-target">';
                    out += '<div class="pk-cv-target-info">';
                    out += '<div class="pk-cv-target-title">' + escapeHtml(item.title) + '</div>';
                    out += '<div class="pk-cv-target-sub">' + escapeHtml(item.subtitle || '') + '</div>';
                    out += '</div>';
                    out += '<a href="' + escapeHtml(href) + '" target="_blank" rel="noopener" class="pk-cv-log-link">Log Direct Call &#8599;</a>';
                    out += '</div>';
                });
                listEl.innerHTML = out;
                listEl.querySelectorAll('.pk-cv-log-link').forEach(function (lnk) {
                    lnk.addEventListener('click', function () {
                        if (rowEl) rowEl._awaitingCallLogReturn = true;
                    });
                });
            },
            error: function () {
                listEl.innerHTML = '<div style="font-size:11.5px;color:#dc2626;padding:4px 2px">Could not load leads/bookings.</div>';
            }
        });
    }

    window.pkHandleGapReasonChanged = function (row, cat, opts) {
        if (!row) return;
        opts = opts || {};
        var box = row.querySelector('.pk-call-verify');
        var saveBtn = row.querySelector('.pk-away-save-one');
        var rErr = row.querySelector('.pk-gap-err');

        if (cat !== 'phone_call') {
            row.setAttribute('data-call-verified', '');
            row._awaitingCallLogReturn = false;
            if (box) {
                box.className = 'pk-call-verify';
                box.innerHTML = '';
            }
            if (saveBtn) saveBtn.disabled = false;
            return;
        }

        if (!box) return;
        var periodId = row.getAttribute('data-period-id');
        row.setAttribute('data-call-verified', 'checking');
        if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
        box.className = 'pk-call-verify is-open';
        box.innerHTML = '<div class="pk-cv-head">Checking Superfone &amp; Direct/WhatsApp call logs...</div><div class="pk-cv-sub">Verifying whether you were on a call during this gap.</div>';
        if (saveBtn) saveBtn.disabled = true;

        function buildProofUploadHtml() {
            return '<div class="pk-cv-proof-wrap">'
                + '<label class="pk-cv-proof-lbl"><span>Proof of Call Screenshot</span><span class="pk-cv-proof-opt">Optional &middot; Manager reviews</span></label>'
                + '<div class="pk-cv-proof-row">'
                + '<input type="file" class="pk-call-proof-input" accept="image/jpeg,image/png,image/webp,image/gif,.pdf">'
                + '<button type="button" class="pk-cv-proof-clear">Remove</button>'
                + '</div>'
                + '<div class="pk-cv-proof-hint">Upload a WhatsApp / phone call log screenshot (JPG, PNG, WEBP, PDF &middot; max 5 MB) to help your manager approve quickly.</div>'
                + '</div>';
        }

        function bindProofUploadControls(boxEl) {
            var fileInp = boxEl.querySelector('.pk-call-proof-input');
            var clearBtn = boxEl.querySelector('.pk-cv-proof-clear');
            if (!fileInp || !clearBtn) return;
            fileInp.addEventListener('change', function () {
                clearBtn.style.display = (fileInp.files && fileInp.files.length) ? 'inline-block' : 'none';
            });
            clearBtn.addEventListener('click', function () {
                fileInp.value = '';
                clearBtn.style.display = 'none';
            });
        }

        function runVerify() {
            row.setAttribute('data-call-verified', 'checking');
            if (saveBtn) saveBtn.disabled = true;
            $.ajax({
                url: VERIFY_CALL_URL,
                type: 'GET',
                dataType: 'json',
                data: { period_id: periodId },
                success: function (res) {
                    var data = (res && res.data) ? res.data : {};
                    var calls = data.matched_calls || [];
                    var unverifiedCalls = data.unverified_calls || [];
                    var prefill = {
                        called_at: data.gap_start_input || row.getAttribute('data-gap-start') || '',
                        min: data.gap_duration_minutes !== undefined ? data.gap_duration_minutes : (row.getAttribute('data-gap-min') || ''),
                        sec: data.gap_duration_seconds !== undefined ? data.gap_duration_seconds : (row.getAttribute('data-gap-sec') || '')
                    };

                    if (data.verified) {
                        row.setAttribute('data-call-verified', '1');
                        row._awaitingCallLogReturn = false;
                        box.className = 'pk-call-verify is-open is-ok';
                        var callsHtml = '';
                        calls.forEach(function (c) {
                            var linkHtml = c.url ? '<a href="' + escapeHtml(c.url) + '" target="_blank" rel="noopener">View &#8599;</a>' : '';
                            callsHtml += '<div class="pk-cv-call-row"><span><strong>' + escapeHtml(c.source_label) + '</strong> &middot; ' + escapeHtml(c.time_label) + ' (' + escapeHtml(c.duration_label) + ') &middot; ' + escapeHtml(c.target_label) + '</span>' + linkHtml + '</div>';
                        });

                        if (data.fully_covered) {
                            box.innerHTML = '<div class="pk-cv-head">&#10003; Verified Call Found &mdash; Removed from Offline Gaps</div>'
                                + '<div class="pk-cv-sub">This gap is covered by your verified call record (Superfone / recorded call). No away reason needed!</div>'
                                + '<div class="pk-cv-calls">' + callsHtml + '</div>';
                            if (window.toastr) toastr.success('Verified call found — gap removed from offline time.');
                            setTimeout(function () {
                                if (typeof opts.onAutoRemoved === 'function') {
                                    opts.onAutoRemoved(row, data.pending_away_gaps || []);
                                }
                            }, 1100);
                        } else {
                            if (saveBtn) saveBtn.disabled = false;
                            box.innerHTML = '<div class="pk-cv-head">&#10003; Verified Call Found (Covered ' + escapeHtml(data.covered_label || '') + ')</div>'
                                + '<div class="pk-cv-sub">Remaining uncovered time: <strong>' + escapeHtml(data.uncovered_label || '') + '</strong>. Add brief details (and optional screenshot) to send for Manager Approval.</div>'
                                + '<div class="pk-cv-calls">' + callsHtml + '</div>'
                                + buildProofUploadHtml();
                            bindProofUploadControls(box);
                        }
                    } else if (unverifiedCalls.length) {
                        row.setAttribute('data-call-verified', 'manual');
                        row._awaitingCallLogReturn = false;
                        if (saveBtn) saveBtn.disabled = false;
                        box.className = 'pk-call-verify is-open is-info';
                        var unvHtml = '';
                        unverifiedCalls.forEach(function (c) {
                            var linkHtml = c.url ? '<a href="' + escapeHtml(c.url) + '" target="_blank" rel="noopener">View &#8599;</a>' : '';
                            unvHtml += '<div class="pk-cv-call-row is-unverified"><span><strong>' + escapeHtml(c.source_label) + '</strong> (no recording) &middot; ' + escapeHtml(c.time_label) + ' (' + escapeHtml(c.duration_label) + ') &middot; ' + escapeHtml(c.target_label) + '</span>' + linkHtml + '</div>';
                        });
                        box.innerHTML = '<div class="pk-cv-head">Manual Direct / WhatsApp Call Found &mdash; Manager Approval Needed</div>'
                            + '<div class="pk-cv-sub">Calls without a recording (e.g. WhatsApp calls) require Manager approval instead of auto-clearing. You can optionally attach a call screenshot below and click Save.</div>'
                            + '<div class="pk-cv-calls">' + unvHtml + '</div>'
                            + buildProofUploadHtml();
                        bindProofUploadControls(box);
                    } else {
                        row.setAttribute('data-call-verified', 'manual');
                        if (saveBtn) saveBtn.disabled = false;
                        box.className = 'pk-call-verify is-open is-warn';
                        box.innerHTML = '<div class="pk-cv-head">No verified call found &mdash; Manager Approval Required</div>'
                            + '<div class="pk-cv-sub">No Superfone call or recorded call log matched this window. If this was a WhatsApp or direct call without a recording, you can log it on the Lead/Booking below and/or upload an optional screenshot proof, then click Save for Manager approval.</div>'
                            + buildProofUploadHtml()
                            + '<div class="pk-cv-search-wrap"><input type="text" class="pk-cv-search" placeholder="Optional: Search Lead or Booking to log Direct/WhatsApp call..."></div>'
                            + '<div class="pk-cv-targets"></div>'
                            + '<div class="pk-cv-actions">'
                            + '<span style="font-size:11px;color:#92400e">Logged the call in the other tab?</span>'
                            + '<button type="button" class="pk-cv-recheck">&#8635; Re-check Calls</button>'
                            + '</div>';

                        bindProofUploadControls(box);
                        var searchInp = box.querySelector('.pk-cv-search');
                        var recheckBtn = box.querySelector('.pk-cv-recheck');
                        var searchTimer = null;

                        loadCallTargetsInto(box, '', prefill, row);

                        if (searchInp) {
                            searchInp.addEventListener('input', function () {
                                if (searchTimer) clearTimeout(searchTimer);
                                var val = searchInp.value;
                                searchTimer = setTimeout(function () {
                                    loadCallTargetsInto(box, val, prefill, row);
                                }, 240);
                            });
                        }
                        if (recheckBtn) {
                            recheckBtn.addEventListener('click', function () {
                                recheckBtn.disabled = true;
                                recheckBtn.textContent = 'Checking...';
                                runVerify();
                            });
                        }
                    }
                },
                error: function () {
                    row.setAttribute('data-call-verified', 'manual');
                    if (saveBtn) saveBtn.disabled = false;
                    box.className = 'pk-call-verify is-open is-warn';
                    box.innerHTML = '<div class="pk-cv-head">Could not verify calls right now</div>'
                        + '<div class="pk-cv-sub">You can retry verification or submit with an optional call screenshot for Manager approval.</div>'
                        + buildProofUploadHtml()
                        + '<div class="pk-cv-actions"><span style="font-size:11px">Retry check?</span><button type="button" class="pk-cv-recheck">&#8635; Retry</button></div>';
                    bindProofUploadControls(box);
                    var rBtn = box.querySelector('.pk-cv-recheck');
                    if (rBtn) rBtn.addEventListener('click', runVerify);
                }
            });
        }

        row._runCallVerify = runVerify;
        runVerify();
    };

    window.addEventListener('focus', function () {
        document.querySelectorAll('.pk-away-gap-item').forEach(function (row) {
            if (row._awaitingCallLogReturn && typeof row._runCallVerify === 'function') {
                row._awaitingCallLogReturn = false;
                row._runCallVerify();
            }
        });
    });

    function syncSnoozeButtons(canSnooze) {
        var snoozeBtn = document.getElementById('pk-away-snooze-btn');
        var dismissTopBtn = document.getElementById('pk-away-dismiss-top');
        var displayVal = canSnooze ? 'inline-block' : 'none';
        if (snoozeBtn) {
            snoozeBtn.style.display = displayVal;
            snoozeBtn.disabled = false;
        }
        if (dismissTopBtn) {
            dismissTopBtn.style.display = displayVal;
            dismissTopBtn.disabled = false;
        }
    }

    function scheduleSnoozeReopen(remainingSeconds) {
        if (dismissReopenTimer) {
            clearTimeout(dismissReopenTimer);
            dismissReopenTimer = null;
        }
        var waitMs = Math.max(1000, (parseInt(remainingSeconds, 10) || 120) * 1000 + 500);
        dismissReopenTimer = setTimeout(function () {
            dismissReopenTimer = null;
            currentSnoozeState = {
                allow_snooze: !!currentSnoozeState.allow_snooze,
                can_snooze: false,
                snooze_seconds: currentSnoozeState.snooze_seconds || 120,
                snooze_remaining_seconds: 0,
                snooze_used: true
            };
            if (currentGaps.length) {
                renderGapsModal(currentGaps, false, currentSnoozeState);
            }
        }, waitMs);
    }

    function requestServerSnooze() {
        if (snoozeInFlight) return;
        if (!currentSnoozeState || !currentSnoozeState.can_snooze) {
            syncSnoozeButtons(false);
            return;
        }

        var overlay = document.getElementById('pk-away-reason-overlay');
        var err = document.getElementById('pk-away-err');
        var snoozeBtn = document.getElementById('pk-away-snooze-btn');
        var dismissTopBtn = document.getElementById('pk-away-dismiss-top');

        snoozeInFlight = true;
        if (snoozeBtn) snoozeBtn.disabled = true;
        if (dismissTopBtn) dismissTopBtn.disabled = true;

        $.ajax({
            url: SNOOZE_URL,
            type: 'POST',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (res) {
                snoozeInFlight = false;
                var state = (res && res.data && res.data.away_snooze) ? res.data.away_snooze : null;
                if (state) {
                    currentSnoozeState = state;
                }
                syncSnoozeButtons(false);
                if (overlay) overlay.classList.remove('is-open');
                if (window.toastr) {
                    toastr.info((res && res.message) ? res.message : 'Away prompt snoozed for 2 minutes (1x limit).');
                }
                var rem = state ? (parseInt(state.snooze_remaining_seconds, 10) || 120) : 120;
                scheduleSnoozeReopen(rem);
            },
            error: function (xhr) {
                snoozeInFlight = false;
                var state = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.away_snooze)
                    ? xhr.responseJSON.data.away_snooze
                    : null;
                if (state) {
                    currentSnoozeState = state;
                } else {
                    currentSnoozeState.can_snooze = false;
                }
                syncSnoozeButtons(!!(currentSnoozeState && currentSnoozeState.can_snooze));
                var msg = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : 'Snooze is unavailable. Please submit an explanation to continue.';
                if (err) {
                    err.textContent = msg;
                    err.style.display = 'block';
                }
            }
        });
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderGapsModal(gaps, allowSnooze, snoozeState) {
        var overlay = document.getElementById('pk-away-reason-overlay');
        var list = document.getElementById('pk-away-gaps-list');
        var err = document.getElementById('pk-away-err');
        if (!overlay || !list) return;

        if (!gaps || !gaps.length) {
            currentGaps = [];
            if (dismissReopenTimer) {
                clearTimeout(dismissReopenTimer);
                dismissReopenTimer = null;
            }
            overlay.removeAttribute('data-gap-ids');
            overlay.classList.remove('is-open');
            return;
        }

        var state = (snoozeState && typeof snoozeState === 'object')
            ? snoozeState
            : {
                allow_snooze: !!allowSnooze,
                can_snooze: !!allowSnooze,
                snooze_seconds: 120,
                snooze_remaining_seconds: 0,
                snooze_used: false
            };
        currentSnoozeState = state;

        // Server-enforced active 2-min snooze window
        var remainingSec = parseInt(state.snooze_remaining_seconds || 0, 10) || 0;
        if (remainingSec > 0) {
            currentGaps = gaps;
            overlay.classList.remove('is-open');
            scheduleSnoozeReopen(remainingSec);
            return;
        }

        var canSnooze = !!state.can_snooze;
        syncSnoozeButtons(canSnooze);

        // Avoid re-rendering if same gaps are already displayed (still keep snooze button visibility synced!)
        var idsKey = gaps.map(function (g) { return g.id; }).join(',');
        if (overlay.classList.contains('is-open') && overlay.getAttribute('data-gap-ids') === idsKey) {
            return;
        }

        currentGaps = gaps;
        overlay.setAttribute('data-gap-ids', idsKey);
        if (err) { err.style.display = 'none'; err.textContent = ''; }

        var submitAllBtn = document.getElementById('pk-away-submit-btn');
        if (submitAllBtn) {
            submitAllBtn.style.display = gaps.length > 1 ? 'inline-block' : 'none';
            submitAllBtn.textContent = 'Save All (' + gaps.length + ')';
        }

        function closeDropdown(ddEl) {
            if (!ddEl) return;
            if (ddEl._closeTimer) {
                clearTimeout(ddEl._closeTimer);
                ddEl._closeTimer = null;
            }
            ddEl.classList.remove('is-open', 'open-up');
            var parentRow = ddEl.closest('.pk-away-gap-item');
            if (parentRow) parentRow.classList.remove('has-open-dd');
        }

        function closeAllDropdowns(exceptDd) {
            list.querySelectorAll('.pk-dd.is-open').forEach(function (other) {
                if (other !== exceptDd) closeDropdown(other);
            });
        }

        function openDropdown(ddEl, row, mode, query) {
            if (!ddEl || !mode) return;
            if (ddEl._closeTimer) {
                clearTimeout(ddEl._closeTimer);
                ddEl._closeTimer = null;
            }
            closeAllDropdowns(ddEl);
            renderDropdownOptions(ddEl, mode, query);

            var bodyEl = overlay.querySelector('.pk-away-body');
            var rect = ddEl.getBoundingClientRect();
            var containerRect = bodyEl ? bodyEl.getBoundingClientRect() : { top: 0, bottom: window.innerHeight };
            var spaceBelow = Math.min(window.innerHeight, containerRect.bottom) - rect.bottom;
            var spaceAbove = rect.top - Math.max(0, containerRect.top || 0);
            if (spaceBelow < 170 && spaceAbove > spaceBelow) {
                ddEl.classList.add('open-up');
            } else {
                ddEl.classList.remove('open-up');
            }

            if (row) row.classList.add('has-open-dd');
            ddEl.classList.add('is-open');
        }

        function renderDropdownOptions(ddEl, mode, query) {
            var menu = ddEl.querySelector('.pk-dd-menu');
            if (!menu) return;
            var keys = MODE_GROUPS[mode] || [];
            var selectedCat = ddEl.getAttribute('data-selected-cat') || '';
            var q = String(query || '').trim().toLowerCase();
            var htmlOut = '';
            var count = 0;

            keys.forEach(function (k) {
                var label = CATEGORIES[k];
                if (!label) return;
                if (q && label.toLowerCase().indexOf(q) === -1) return;
                var selCls = selectedCat === k ? ' is-sel' : '';
                htmlOut += '<button type="button" class="pk-dd-opt' + selCls + '" data-cat="' + escapeHtml(k) + '" data-label="' + escapeHtml(label) + '"><span>' + escapeHtml(label) + '</span>' + (selectedCat === k ? '<span>&#10003;</span>' : '') + '</button>';
                count++;
            });

            menu.innerHTML = count ? htmlOut : '<div class="pk-dd-empty">No matching reason</div>';
            menu.querySelectorAll('.pk-dd-opt').forEach(function (opt) {
                opt.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    var cat = opt.getAttribute('data-cat');
                    var lbl = opt.getAttribute('data-label');
                    ddEl.setAttribute('data-selected-cat', cat);
                    var inp = ddEl.querySelector('.pk-dd-input');
                    if (inp) {
                        inp.value = lbl;
                        inp.classList.remove('is-invalid');
                    }
                    closeDropdown(ddEl);
                    var parentRow = ddEl.closest('.pk-away-gap-item');
                    var rowErr = parentRow ? parentRow.querySelector('.pk-gap-err') : null;
                    if (rowErr) { rowErr.style.display = 'none'; rowErr.textContent = ''; }
                    if (parentRow && window.pkHandleGapReasonChanged) {
                        window.pkHandleGapReasonChanged(parentRow, cat, {
                            onAutoRemoved: function (removedRow, remainingServerGaps) {
                                currentGaps = remainingServerGaps || [];
                                removedRow.remove();
                                var remainingRows = list.querySelectorAll('.pk-away-gap-item');
                                if (!remainingRows.length || !currentGaps.length) {
                                    overlay.removeAttribute('data-gap-ids');
                                    overlay.classList.remove('is-open');
                                } else {
                                    overlay.setAttribute('data-gap-ids', currentGaps.map(function (g) { return g.id; }).join(','));
                                    if (submitAllBtn) {
                                        submitAllBtn.style.display = remainingRows.length > 1 ? 'inline-block' : 'none';
                                        submitAllBtn.textContent = 'Save All (' + remainingRows.length + ')';
                                    }
                                }
                            }
                        });
                    }
                });
            });
        }

        function initSearchableDropdown(row) {
            var ddEl = row.querySelector('.pk-dd');
            if (!ddEl) return;
            var inp = ddEl.querySelector('.pk-dd-input');
            var caret = ddEl.querySelector('.pk-dd-caret');

            if (inp) {
                function handleOpenFromInput() {
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    var selectedLabel = CATEGORIES[ddEl.getAttribute('data-selected-cat') || ''] || '';
                    var filterText = (inp.value.trim() === selectedLabel) ? '' : inp.value;
                    openDropdown(ddEl, row, mode, filterText);
                }

                inp.addEventListener('focus', handleOpenFromInput);
                inp.addEventListener('click', handleOpenFromInput);
                inp.addEventListener('input', function () {
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    ddEl.setAttribute('data-selected-cat', '');
                    openDropdown(ddEl, row, mode, inp.value);
                });
                inp.addEventListener('keydown', function (ev) {
                    var opts = Array.prototype.slice.call(ddEl.querySelectorAll('.pk-dd-opt'));
                    if (ev.key === 'Escape') {
                        closeDropdown(ddEl);
                        return;
                    }
                    if (!opts.length) return;
                    var curIdx = opts.findIndex(function (o) { return o.classList.contains('is-hi'); });
                    if (ev.key === 'ArrowDown') {
                        ev.preventDefault();
                        if (!ddEl.classList.contains('is-open')) handleOpenFromInput();
                        opts.forEach(function (o) { o.classList.remove('is-hi'); });
                        opts[(curIdx + 1) % opts.length].classList.add('is-hi');
                    } else if (ev.key === 'ArrowUp') {
                        ev.preventDefault();
                        opts.forEach(function (o) { o.classList.remove('is-hi'); });
                        opts[(curIdx <= 0 ? opts.length - 1 : curIdx - 1)].classList.add('is-hi');
                    } else if (ev.key === 'Enter' && ddEl.classList.contains('is-open')) {
                        ev.preventDefault();
                        var pick = opts[curIdx >= 0 ? curIdx : 0];
                        if (pick) pick.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
                    }
                });
                inp.addEventListener('blur', function () {
                    ddEl._closeTimer = setTimeout(function () {
                        closeDropdown(ddEl);
                        var selCat = ddEl.getAttribute('data-selected-cat') || '';
                        if (selCat && CATEGORIES[selCat]) {
                            inp.value = CATEGORIES[selCat];
                        }
                    }, 160);
                });
            }

            if (caret) {
                caret.addEventListener('mousedown', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    var mode = row.getAttribute('data-mode') || '';
                    if (!mode) return;
                    if (ddEl.classList.contains('is-open')) {
                        closeDropdown(ddEl);
                    } else {
                        openDropdown(ddEl, row, mode, '');
                        if (inp) inp.focus();
                    }
                });
            }
        }

        var html = '';
        gaps.forEach(function (gap) {
            var coveredBadge = gap.covered_call_label
                ? '<span class="pk-dur-sub">' + escapeHtml(gap.covered_call_label) + ' call deducted</span>'
                : '';
            html += '<div class="pk-away-gap-item" data-period-id="' + escapeHtml(gap.id) + '" data-mode="" data-call-verified="" data-gap-start="' + escapeHtml(gap.gap_start_input || '') + '" data-gap-min="' + escapeHtml(gap.gap_duration_minutes !== undefined ? gap.gap_duration_minutes : '') + '" data-gap-sec="' + escapeHtml(gap.gap_duration_seconds !== undefined ? gap.gap_duration_seconds : '') + '">';
            html += '<div class="pk-away-gap-box"><div><span class="pk-away-gap-type">' + escapeHtml(gap.label || 'Away Gap') + '</span><span class="pk-away-gap-time">' + escapeHtml(gap.window_label || '') + coveredBadge + '</span></div><span class="pk-dur">' + escapeHtml(gap.duration_label || '') + '</span></div>';
            html += '<div class="pk-away-gap-body">';
            html += '<span class="pk-step-lbl">What were you doing?</span>';
            html += '<div class="pk-mode-row">';
            html += '<button type="button" class="pk-mode-btn" data-mode="working">I was working</button>';
            html += '<button type="button" class="pk-mode-btn" data-mode="break">I was on break</button>';
            html += '</div>';
            html += '<div class="pk-related-wrap">';
            html += '<label class="pk-field-lbl">Reason <span class="pk-req">*</span></label>';
            html += '<div class="pk-dd" data-selected-cat="">';
            html += '<div class="pk-dd-field"><input type="text" class="pk-dd-input" placeholder="Search reason..." autocomplete="off"><button type="button" class="pk-dd-caret" tabindex="-1" aria-label="Toggle options">&#9662;</button></div>';
            html += '<div class="pk-dd-menu"></div>';
            html += '</div>';
            html += '<div class="pk-call-verify"></div>';
            html += '<label class="pk-field-lbl">Brief details <span class="pk-req">*</span></label>';
            html += '<textarea rows="2" class="pk-away-input pk-gap-note" placeholder="Briefly explain what happened (required, min 5 chars)..." maxlength="500"></textarea>';
            html += '<div class="pk-away-gap-foot"><span class="pk-gap-err"></span><button type="button" class="pk-away-save-one">Save</button></div>';
            html += '</div>';
            html += '</div>';
            html += '</div>';
        });

        list.innerHTML = html;

        list.querySelectorAll('.pk-away-gap-item').forEach(function (row) {
            initSearchableDropdown(row);
            var noteEl = row.querySelector('.pk-gap-note');
            if (noteEl) {
                noteEl.addEventListener('input', function () {
                    noteEl.classList.remove('is-invalid');
                    var rErr = row.querySelector('.pk-gap-err');
                    if (rErr) { rErr.style.display = 'none'; rErr.textContent = ''; }
                });
            }
        });

        list.querySelectorAll('.pk-mode-btn').forEach(function (modeBtn) {
            modeBtn.addEventListener('click', function () {
                var row = modeBtn.closest('.pk-away-gap-item');
                if (!row) return;
                var mode = modeBtn.getAttribute('data-mode');
                row.setAttribute('data-mode', mode);

                row.querySelectorAll('.pk-mode-btn').forEach(function (b) {
                    b.classList.remove('is-sel-working', 'is-sel-break');
                });
                modeBtn.classList.add(mode === 'working' ? 'is-sel-working' : 'is-sel-break');

                var wrap = row.querySelector('.pk-related-wrap');
                var ddEl = row.querySelector('.pk-dd');
                var inp = row.querySelector('.pk-dd-input');
                var rowErr = row.querySelector('.pk-gap-err');
                if (rowErr) { rowErr.style.display = 'none'; rowErr.textContent = ''; }
                if (wrap) wrap.classList.add('is-visible');
                if (window.pkHandleGapReasonChanged) window.pkHandleGapReasonChanged(row, '');
                if (ddEl) {
                    ddEl.setAttribute('data-selected-cat', '');
                    if (inp) {
                        inp.value = '';
                        inp.placeholder = mode === 'working' ? 'Search work reason...' : 'Search break reason...';
                    }
                    openDropdown(ddEl, row, mode, '');
                    if (inp) inp.focus();
                }
            });
        });

        list.querySelectorAll('.pk-away-save-one').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = btn.closest('.pk-away-gap-item');
                if (!row) return;
                var periodId = row.getAttribute('data-period-id');
                var mode = row.getAttribute('data-mode') || '';
                var ddEl = row.querySelector('.pk-dd');
                var cat = ddEl ? (ddEl.getAttribute('data-selected-cat') || '') : '';
                var noteInput = row.querySelector('.pk-gap-note');
                var note = noteInput ? noteInput.value.trim() : '';
                var rowErr = row.querySelector('.pk-gap-err');

                if (rowErr) { rowErr.style.display = 'none'; rowErr.textContent = ''; }
                var ddInp = row.querySelector('.pk-dd-input');
                if (ddInp) ddInp.classList.remove('is-invalid');
                if (noteInput) noteInput.classList.remove('is-invalid');

                if (!mode) {
                    if (rowErr) { rowErr.textContent = 'Choose "I was working" or "I was on break" first.'; rowErr.style.display = 'block'; }
                    return;
                }
                if (!cat) {
                    if (ddInp) { ddInp.classList.add('is-invalid'); ddInp.focus(); }
                    if (rowErr) { rowErr.textContent = 'Select a reason from the dropdown.'; rowErr.style.display = 'block'; }
                    return;
                }
                if (cat === 'phone_call' && row.getAttribute('data-call-verified') === 'checking') {
                    if (rowErr) { rowErr.textContent = 'Checking call records, please wait a moment...'; rowErr.style.display = 'block'; }
                    return;
                }
                if (note.length < 5) {
                    if (noteInput) { noteInput.classList.add('is-invalid'); noteInput.focus(); }
                    if (rowErr) { rowErr.textContent = 'Enter brief details (at least 5 characters).'; rowErr.style.display = 'block'; }
                    return;
                }
                if (cat === 'other') {
                    var prefix = mode === 'working' ? '[Working] ' : '[Break] ';
                    if (note.indexOf(prefix) !== 0) note = prefix + note;
                }

                var formData = new FormData();
                formData.append('items[0][period_id]', periodId);
                formData.append('items[0][reason_category]', cat);
                formData.append('items[0][reason_note]', note);
                var proofInp = row.querySelector('.pk-call-proof-input');
                if (cat === 'phone_call' && proofInp && proofInp.files && proofInp.files[0]) {
                    formData.append('items[0][call_proof]', proofInp.files[0]);
                }

                btn.disabled = true;
                btn.textContent = 'Saving...';
                $.ajax({
                    url: SUBMIT_URL,
                    type: 'POST',
                    dataType: 'json',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function (res) {
                        currentGaps = (res && res.data && res.data.pending_away_gaps) ? res.data.pending_away_gaps : [];
                        row.remove();
                        if (window.toastr) toastr.success('Gap reason saved.');
                        var remainingRows = list.querySelectorAll('.pk-away-gap-item');
                        if (!remainingRows.length || !currentGaps.length) {
                            overlay.removeAttribute('data-gap-ids');
                            overlay.classList.remove('is-open');
                        } else {
                            overlay.setAttribute('data-gap-ids', currentGaps.map(function (g) { return g.id; }).join(','));
                            if (submitAllBtn) {
                                submitAllBtn.style.display = remainingRows.length > 1 ? 'inline-block' : 'none';
                                submitAllBtn.textContent = 'Save All (' + remainingRows.length + ')';
                            }
                        }
                    },
                    error: function (xhr) {
                        btn.disabled = false;
                        btn.textContent = 'Save';
                        var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save. Try again.';
                        if (rowErr) { rowErr.textContent = msg; rowErr.style.display = 'block'; }
                    }
                });
            });
        });

        overlay.classList.add('is-open');
    }

    window.pkHandlePendingAwayGaps = function (gaps, allowSnooze, awaySnooze) {
        renderGapsModal(gaps || [], !!allowSnooze, awaySnooze || null);
    };

    window.pkSyncPendingAwayGaps = function (gaps) {
        currentGaps = Array.isArray(gaps) ? gaps : [];
        var overlay = document.getElementById('pk-away-reason-overlay');
        if (!currentGaps.length && overlay) {
            overlay.removeAttribute('data-gap-ids');
            overlay.classList.remove('is-open');
        }
    };

    var snoozeBtn = document.getElementById('pk-away-snooze-btn');
    if (snoozeBtn) {
        snoozeBtn.addEventListener('click', requestServerSnooze);
    }

    var dismissTopBtn = document.getElementById('pk-away-dismiss-top');
    if (dismissTopBtn) {
        dismissTopBtn.addEventListener('click', requestServerSnooze);
    }

    var submitBtn = document.getElementById('pk-away-submit-btn');
    if (submitBtn) {
        submitBtn.addEventListener('click', function () {
            var overlay = document.getElementById('pk-away-reason-overlay');
            var err = document.getElementById('pk-away-err');
            var items = [];
            var valid = true;

            document.querySelectorAll('#pk-away-gaps-list .pk-away-gap-item').forEach(function (row) {
                var periodId = row.getAttribute('data-period-id');
                var mode = row.getAttribute('data-mode') || '';
                var ddEl = row.querySelector('.pk-dd');
                var cat = ddEl ? (ddEl.getAttribute('data-selected-cat') || '') : '';
                var noteInput = row.querySelector('.pk-gap-note');
                var note = noteInput ? noteInput.value.trim() : '';

                var ddInp = row.querySelector('.pk-dd-input');
                if (ddInp) ddInp.classList.remove('is-invalid');
                if (noteInput) noteInput.classList.remove('is-invalid');

                if (!mode) {
                    valid = false;
                    if (err) {
                        err.textContent = 'Please select Working or Break for each gap first.';
                        err.style.display = 'block';
                    }
                    return;
                }
                if (!cat) {
                    valid = false;
                    if (ddInp) ddInp.classList.add('is-invalid');
                    if (err) {
                        err.textContent = 'Please select a reason from the dropdown for each gap.';
                        err.style.display = 'block';
                    }
                    return;
                }
                if (cat === 'phone_call' && row.getAttribute('data-call-verified') === 'checking') {
                    valid = false;
                    if (err) {
                        err.textContent = 'Checking call records, please wait a moment...';
                        err.style.display = 'block';
                    }
                    return;
                }
                if (note.length < 5) {
                    valid = false;
                    if (noteInput) noteInput.classList.add('is-invalid');
                    if (err) {
                        err.textContent = 'Please enter brief details (at least 5 characters) for each gap.';
                        err.style.display = 'block';
                    }
                    return;
                }
                if (cat === 'other') {
                    var prefix = mode === 'working' ? '[Working] ' : '[Break] ';
                    if (note.indexOf(prefix) !== 0) note = prefix + note;
                }
                var proofInp = row.querySelector('.pk-call-proof-input');
                var proofFile = (cat === 'phone_call' && proofInp && proofInp.files && proofInp.files[0]) ? proofInp.files[0] : null;
                items.push({ period_id: periodId, reason_category: cat, reason_note: note, call_proof: proofFile });
            });

            if (!valid || !items.length) return;

            var formData = new FormData();
            items.forEach(function (it, idx) {
                formData.append('items[' + idx + '][period_id]', it.period_id);
                formData.append('items[' + idx + '][reason_category]', it.reason_category);
                formData.append('items[' + idx + '][reason_note]', it.reason_note);
                if (it.call_proof) {
                    formData.append('items[' + idx + '][call_proof]', it.call_proof);
                }
            });

            submitBtn.disabled = true;
            $.ajax({
                url: SUBMIT_URL,
                type: 'POST',
                dataType: 'json',
                data: formData,
                processData: false,
                contentType: false,
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function (res) {
                    submitBtn.disabled = false;
                    currentGaps = (res && res.data && res.data.pending_away_gaps) ? res.data.pending_away_gaps : [];
                    if (overlay) {
                        overlay.removeAttribute('data-gap-ids');
                        overlay.classList.remove('is-open');
                    }
                    if (currentGaps.length) {
                        var nextSnooze = (res && res.data && res.data.away_snooze) ? res.data.away_snooze : null;
                        renderGapsModal(currentGaps, !!(nextSnooze && nextSnooze.can_snooze), nextSnooze);
                    }
                    if (window.toastr) toastr.success('Away reason submitted.');
                },
                error: function (xhr) {
                    submitBtn.disabled = false;
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save reason. Please try again.';
                    if (err) { err.textContent = msg; err.style.display = 'block'; }
                }
            });
        });
    }

    // Break reason modal helper called by header presence buttons
    var breakDdEl = document.getElementById('pk-break-dd');
    var breakReasonInp = document.getElementById('pk-break-reason-input');
    var breakReasonCaret = document.getElementById('pk-break-reason-caret');
    var breakReasonMenu = document.getElementById('pk-break-reason-menu');

    function closeBreakReasonDd() {
        if (!breakDdEl) return;
        if (breakDdEl._closeTimer) {
            clearTimeout(breakDdEl._closeTimer);
            breakDdEl._closeTimer = null;
        }
        breakDdEl.classList.remove('is-open', 'open-up');
    }

    function renderBreakReasonOptions(query) {
        if (!breakDdEl || !breakReasonMenu) return;
        var keys = (MODE_GROUPS && MODE_GROUPS.break) ? MODE_GROUPS.break : [];
        var selectedCat = breakDdEl.getAttribute('data-selected-cat') || '';
        var q = String(query || '').trim().toLowerCase();
        var htmlOut = '';
        var count = 0;

        keys.forEach(function (k) {
            var label = CATEGORIES[k];
            if (!label) return;
            if (q && label.toLowerCase().indexOf(q) === -1) return;
            var selCls = selectedCat === k ? ' is-sel' : '';
            htmlOut += '<button type="button" class="pk-dd-opt' + selCls + '" data-cat="' + escapeHtml(k) + '" data-label="' + escapeHtml(label) + '"><span>' + escapeHtml(label) + '</span>' + (selectedCat === k ? '<span>&#10003;</span>' : '') + '</button>';
            count++;
        });

        breakReasonMenu.innerHTML = count ? htmlOut : '<div class="pk-dd-empty">No matching break reason</div>';
        breakReasonMenu.querySelectorAll('.pk-dd-opt').forEach(function (opt) {
            opt.addEventListener('mousedown', function (ev) {
                ev.preventDefault();
                ev.stopPropagation();
                var cat = opt.getAttribute('data-cat') || '';
                var lbl = opt.getAttribute('data-label') || '';
                breakDdEl.setAttribute('data-selected-cat', cat);
                if (breakReasonInp) {
                    breakReasonInp.value = lbl;
                    breakReasonInp.classList.remove('is-invalid');
                }
                closeBreakReasonDd();
                clearBreakError();
            });
        });
    }

    function openBreakReasonDd(query) {
        if (!breakDdEl) return;
        if (breakDdEl._closeTimer) {
            clearTimeout(breakDdEl._closeTimer);
            breakDdEl._closeTimer = null;
        }
        renderBreakReasonOptions(query);
        breakDdEl.classList.add('is-open');
    }

    if (breakReasonInp) {
        function openBreakFromInput() {
            var selectedLabel = CATEGORIES[breakDdEl ? (breakDdEl.getAttribute('data-selected-cat') || '') : ''] || '';
            var filterText = (breakReasonInp.value.trim() === selectedLabel) ? '' : breakReasonInp.value;
            openBreakReasonDd(filterText);
        }

        breakReasonInp.addEventListener('focus', openBreakFromInput);
        breakReasonInp.addEventListener('click', openBreakFromInput);
        breakReasonInp.addEventListener('input', function () {
            if (breakDdEl) breakDdEl.setAttribute('data-selected-cat', '');
            breakReasonInp.classList.remove('is-invalid');
            clearBreakError();
            openBreakReasonDd(breakReasonInp.value);
        });
        breakReasonInp.addEventListener('keydown', function (ev) {
            var opts = breakReasonMenu ? Array.prototype.slice.call(breakReasonMenu.querySelectorAll('.pk-dd-opt')) : [];
            if (ev.key === 'Escape') {
                closeBreakReasonDd();
                return;
            }
            if (!opts.length) return;
            var curIdx = opts.findIndex(function (o) { return o.classList.contains('is-hi'); });
            if (ev.key === 'ArrowDown') {
                ev.preventDefault();
                if (breakDdEl && !breakDdEl.classList.contains('is-open')) openBreakFromInput();
                opts.forEach(function (o) { o.classList.remove('is-hi'); });
                opts[(curIdx + 1) % opts.length].classList.add('is-hi');
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                opts.forEach(function (o) { o.classList.remove('is-hi'); });
                opts[(curIdx <= 0 ? opts.length - 1 : curIdx - 1)].classList.add('is-hi');
            } else if (ev.key === 'Enter' && breakDdEl && breakDdEl.classList.contains('is-open')) {
                ev.preventDefault();
                var pick = opts[curIdx >= 0 ? curIdx : 0];
                if (pick) pick.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
            }
        });
        breakReasonInp.addEventListener('blur', function () {
            if (!breakDdEl) return;
            breakDdEl._closeTimer = setTimeout(function () {
                closeBreakReasonDd();
                var selCat = breakDdEl.getAttribute('data-selected-cat') || '';
                if (selCat && CATEGORIES[selCat]) {
                    breakReasonInp.value = CATEGORIES[selCat];
                } else {
                    breakReasonInp.value = '';
                }
            }, 160);
        });
    }

    if (breakReasonCaret) {
        breakReasonCaret.addEventListener('mousedown', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            if (breakDdEl && breakDdEl.classList.contains('is-open')) {
                closeBreakReasonDd();
            } else {
                openBreakReasonDd('');
                if (breakReasonInp) breakReasonInp.focus();
            }
        });
    }

    function parseBreakDurationMinutes(rawText, unit) {
        var text = String(rawText || '').trim().toLowerCase();
        if (!text) return null;

        // Support combined forms like "1h 30m", "1 hr 15 min"
        var hmMatch = text.match(/^(\d+(?:\.\d+)?)\s*(?:h|hr|hrs|hour|hours)\s+(\d+(?:\.\d+)?)\s*(?:m|min|mins|minute|minutes)?$/);
        if (hmMatch) {
            var totalHm = Math.round((parseFloat(hmMatch[1]) * 60) + parseFloat(hmMatch[2]));
            return (isFinite(totalHm) && totalHm >= 1 && totalHm <= 480) ? totalHm : null;
        }

        // Support explicit unit inside text like "2h", "1.5 hours", "25m", "40 min"
        var singleUnitMatch = text.match(/^(\d+(?:\.\d+)?)\s*(h|hr|hrs|hour|hours|m|min|mins|minute|minutes)$/);
        if (singleUnitMatch) {
            var numVal = parseFloat(singleUnitMatch[1]);
            var u = singleUnitMatch[2];
            var mins = u.charAt(0) === 'h' ? Math.round(numVal * 60) : Math.round(numVal);
            return (isFinite(mins) && mins >= 1 && mins <= 480) ? mins : null;
        }

        // Plain numeric value using selected unit
        if (/^\d+(?:\.\d+)?$/.test(text)) {
            var n = parseFloat(text);
            var computed = unit === 'hours' ? Math.round(n * 60) : Math.round(n);
            return (isFinite(computed) && computed >= 1 && computed <= 480) ? computed : null;
        }

        return null;
    }

    function syncBreakDurationPresetHighlight() {
        var valEl = document.getElementById('pk-break-duration-value');
        var unitEl = document.getElementById('pk-break-duration-unit');
        var curVal = valEl ? valEl.value.trim() : '';
        var curUnit = unitEl ? unitEl.value : 'minutes';
        document.querySelectorAll('#pk-break-dur-presets .pk-rchip').forEach(function (chip) {
            var match = chip.getAttribute('data-val') === curVal && chip.getAttribute('data-unit') === curUnit;
            chip.classList.toggle('is-sel', match);
        });
    }

    function clearBreakError() {
        var errEl = document.getElementById('pk-break-err');
        var valEl = document.getElementById('pk-break-duration-value');
        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        if (valEl) valEl.classList.remove('is-invalid');
        if (breakReasonInp) breakReasonInp.classList.remove('is-invalid');
    }

    document.querySelectorAll('#pk-break-dur-presets .pk-rchip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var valEl = document.getElementById('pk-break-duration-value');
            var unitEl = document.getElementById('pk-break-duration-unit');
            if (valEl) valEl.value = chip.getAttribute('data-val') || '15';
            if (unitEl) unitEl.value = chip.getAttribute('data-unit') || 'minutes';
            syncBreakDurationPresetHighlight();
            clearBreakError();
        });
    });

    var breakDurValEl = document.getElementById('pk-break-duration-value');
    var breakDurUnitEl = document.getElementById('pk-break-duration-unit');
    if (breakDurValEl) {
        breakDurValEl.addEventListener('input', function () {
            syncBreakDurationPresetHighlight();
            clearBreakError();
        });
    }
    if (breakDurUnitEl) {
        breakDurUnitEl.addEventListener('change', function () {
            syncBreakDurationPresetHighlight();
            clearBreakError();
        });
    }

    window.pkOpenBreakReasonModal = function (targetStatus, onDone) {
        pendingBreakStatus = { status: 'on_break', onDone: onDone };
        var overlay = document.getElementById('pk-break-reason-overlay');
        var badge = document.getElementById('pk-break-status-badge');
        var note = document.getElementById('pk-break-note');
        if (badge) badge.textContent = 'On Break';
        if (breakDdEl) breakDdEl.setAttribute('data-selected-cat', '');
        if (breakReasonInp) breakReasonInp.value = '';
        closeBreakReasonDd();
        if (breakDurValEl) breakDurValEl.value = '15';
        if (breakDurUnitEl) breakDurUnitEl.value = 'minutes';
        syncBreakDurationPresetHighlight();
        clearBreakError();
        if (note) note.value = '';
        if (overlay) overlay.classList.add('is-open');
        if (breakReasonInp) {
            setTimeout(function () { breakReasonInp.focus(); }, 30);
        }
    };

    var breakCancel = document.getElementById('pk-break-cancel-btn');
    if (breakCancel) {
        breakCancel.addEventListener('click', function () {
            closeBreakReasonDd();
            var overlay = document.getElementById('pk-break-reason-overlay');
            if (overlay) overlay.classList.remove('is-open');
            pendingBreakStatus = null;
        });
    }

    var breakConfirm = document.getElementById('pk-break-confirm-btn');
    if (breakConfirm) {
        breakConfirm.addEventListener('click', function () {
            if (!pendingBreakStatus) return;
            var cat = breakDdEl ? (breakDdEl.getAttribute('data-selected-cat') || '') : '';
            var note = (document.getElementById('pk-break-note') || {}).value || '';
            var rawDur = breakDurValEl ? breakDurValEl.value : '';
            var durUnit = breakDurUnitEl ? breakDurUnitEl.value : 'minutes';
            var expected = parseBreakDurationMinutes(rawDur, durUnit);
            var errEl = document.getElementById('pk-break-err');

            clearBreakError();
            if (!cat) {
                if (breakReasonInp) {
                    breakReasonInp.classList.add('is-invalid');
                    breakReasonInp.focus();
                }
                openBreakReasonDd('');
                if (errEl) {
                    errEl.textContent = 'Please select a break reason.';
                    errEl.style.display = 'block';
                }
                return;
            }
            if (!expected) {
                if (breakDurValEl) {
                    breakDurValEl.classList.add('is-invalid');
                    breakDurValEl.focus();
                }
                if (errEl) {
                    errEl.textContent = 'Enter a valid break duration between 1 minute and 8 hours (e.g. 20 min, 1.5 hours, or 1h 30m).';
                    errEl.style.display = 'block';
                }
                return;
            }

            var status = pendingBreakStatus.status;
            var cb = pendingBreakStatus.onDone;

            breakConfirm.disabled = true;
            $.ajax({
                url: STATUS_URL,
                type: 'POST',
                dataType: 'json',
                data: {
                    status: status,
                    reason_category: cat,
                    reason_note: note.trim(),
                    expected_minutes: expected
                },
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function (response) {
                    breakConfirm.disabled = false;
                    var overlay = document.getElementById('pk-break-reason-overlay');
                    if (overlay) overlay.classList.remove('is-open');
                    if (response.data && window.pkUpdateStaffPresenceUI) {
                        window.pkUpdateStaffPresenceUI(response.data);
                    }
                    if (typeof cb === 'function') cb(response);
                    pendingBreakStatus = null;
                },
                error: function (xhr) {
                    breakConfirm.disabled = false;
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not update status. Please try again.';
                    if (errEl) {
                        errEl.textContent = msg;
                        errEl.style.display = 'block';
                    }
                }
            });
        });
    }
})();
</script>
@endif
