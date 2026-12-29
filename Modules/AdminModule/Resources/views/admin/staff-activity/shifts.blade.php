@extends('adminmodule::layouts.new-master')

@section('title', 'Employee Shift Roster')

@section('content')
@include('adminmodule::admin.staff-activity._styles')

<style>
/* Shift Roster Page Styles (extends sa-scope) */
.sr-coverage-grid{display:grid;grid-template-columns:1.35fr 1fr .9fr;gap:12px}
.sr-cov-box{background:#f8fafc;border:1px solid var(--sa-border);border-radius:10px;padding:10px 12px}
.sr-cov-box.is-online{background:#f0fdf4;border-color:#bbf7d0}
.sr-cov-box.is-upcoming{background:#f0f9ff;border-color:#bae6fd}
.sr-cov-box.is-off{background:#fff1f2;border-color:#fecdd3}
.sr-cov-head{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:8px}
.sr-cov-head b{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--sa-dark)}
.sr-cov-list{display:flex;flex-wrap:wrap;gap:6px}
.sr-cov-chip{display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid var(--sa-border);border-radius:8px;padding:4px 9px;font-size:12px;color:var(--sa-ink);text-decoration:none;transition:border-color .12s,box-shadow .12s}
.sr-cov-chip:hover{border-color:var(--sa-brand);color:var(--sa-dark);text-decoration:none;box-shadow:0 2px 6px rgba(15,23,42,.06)}
.sr-cov-chip.is-missing{border-color:#fca5a5;background:#fef2f2}
.sr-cov-chip b{font-weight:700;color:var(--sa-dark)}
.sr-cov-chip small{color:var(--sa-muted);font-size:11px;font-weight:500}
.sr-cov-empty{font-size:12px;color:var(--sa-muted);font-style:italic}

/* My Shift Strip */
.sr-my-strip{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid var(--sa-border);border-left:4px solid var(--sa-brand);border-radius:10px;padding:10px 14px}
.sr-my-days{display:flex;align-items:center;gap:5px;flex-wrap:wrap}
.sr-my-day{display:inline-flex;flex-direction:column;align-items:center;border:1px solid var(--sa-border);border-radius:7px;padding:3px 8px;background:#f8fafc;min-width:58px}
.sr-my-day.is-off{background:#fff1f2;border-color:#fecdd3}
.sr-my-day.is-today{border-color:var(--sa-brand);background:var(--sa-aisoft)}
.sr-my-day span{font-size:10px;font-weight:700;text-transform:uppercase;color:var(--sa-muted)}
.sr-my-day b{font-size:10.5px;color:var(--sa-dark);white-space:nowrap}
.sr-my-day.is-off b{color:#be123c}

/* Tabs & Toolbar */
.sr-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 14px;background:#f8fafc;border-bottom:1px solid var(--sa-border);border-radius:13px 13px 0 0}
.sr-tabs{display:inline-flex;background:#e2e8f0;padding:3px;border-radius:9px;gap:3px}
.sr-tab{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:7px;font-size:12.5px;font-weight:700;color:var(--sa-slate);text-decoration:none;transition:all .15s}
.sr-tab:hover{color:var(--sa-dark);text-decoration:none}
.sr-tab.is-active{background:#fff;color:var(--sa-dark);box-shadow:0 1px 3px rgba(15,23,42,.1)}

/* Monthly Spreadsheet Matrix */
.sr-sheet-wrap{overflow:auto;max-height:74vh;border-radius:0 0 13px 13px}
.sr-sheet{width:100%;border-collapse:separate;border-spacing:0;font-size:12.5px}
.sr-sheet thead th{
  position:sticky;top:0;z-index:4;
  background:#1e293b;color:#fff;
  font-size:12px;font-weight:700;text-align:center;
  padding:10px 12px;border-right:1px solid rgba(255,255,255,.12);
  border-bottom:2px solid #0f172a;white-space:nowrap;
}
.sr-sheet thead th.col-date{left:0;z-index:6;text-align:left;min-width:86px}
.sr-sheet thead th.col-day{left:86px;z-index:6;text-align:left;min-width:102px;box-shadow:2px 0 6px rgba(15,23,42,.18)}
.sr-sheet thead th.is-me{background:#312e81}
.sr-sheet thead th .sr-th-sub{display:block;font-size:10px;font-weight:500;color:#cbd5e1;margin-top:2px}
.sr-sheet thead th.is-me .sr-th-sub{color:#c7d2fe}

.sr-sheet tbody td{
  padding:7px 10px;border-right:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;
  text-align:center;vertical-align:middle;background:#fff;white-space:nowrap;
  transition:background .1s,box-shadow .1s;
}
.sr-sheet tbody tr.sr-week-alt td{background:#fefce8}
.sr-sheet tbody td.col-date{
  position:sticky;left:0;z-index:2;text-align:left;font-weight:700;color:var(--sa-dark);
  min-width:86px;
}
.sr-sheet tbody td.col-day{
  position:sticky;left:86px;z-index:2;text-align:left;color:var(--sa-slate);font-weight:500;
  min-width:102px;box-shadow:2px 0 5px rgba(15,23,42,.06);
}
.sr-sheet tbody tr.sr-row-today td.col-date{box-shadow:inset 4px 0 0 var(--sa-ai);color:var(--sa-ai)}
.sr-sheet tbody tr.sr-row-today td{border-top:1.5px solid #a5b4fc;border-bottom:1.5px solid #a5b4fc}
.sr-today-tag{display:inline-block;margin-left:5px;font-size:9.5px;font-weight:800;text-transform:uppercase;background:var(--sa-ai);color:#fff;padding:1px 5px;border-radius:4px;vertical-align:middle}

/* Shift Cells */
.sr-cell{position:relative;min-width:175px}
.sr-cell.is-editable{cursor:pointer}
.sr-cell.is-editable:hover{box-shadow:inset 0 0 0 2px var(--sa-brand);z-index:1}
.sr-cell.is-off{background:#fce7f3 !important;color:#9d174d;font-weight:700}
.sr-cell.is-holiday{background:#e0f2fe !important;color:#0369a1;font-weight:700}
.sr-cell.is-leave{background:#ffedd5 !important;color:#c2410c;font-weight:700}
.sr-cell.is-override{background:#fef3c7 !important}
.sr-cell.is-override.is-off{background:#fbcfe8 !important}
.sr-cell.is-me-col:not(.is-off):not(.is-holiday):not(.is-leave):not(.is-override){background:#f5f3ff}
.sr-sheet tbody tr.sr-week-alt td.sr-cell.is-me-col:not(.is-off):not(.is-holiday):not(.is-leave):not(.is-override){background:#f3f0ff}

.sr-cell-main{font-weight:600;color:var(--sa-ink);line-height:1.3;display:block}
.sr-cell.is-off .sr-cell-main{color:#9d174d;letter-spacing:.03em}
.sr-cell.is-holiday .sr-cell-main{color:#0369a1}
.sr-cell.is-leave .sr-cell-main{color:#c2410c}
.sr-cell-meta{display:flex;align-items:center;justify-content:center;gap:5px;margin-top:2px;font-size:10px;color:var(--sa-muted)}
.sr-ov-dot{display:inline-flex;align-items:center;gap:3px;font-size:9.5px;font-weight:700;color:#92400e;background:#fde68a;border-radius:4px;padding:0 5px;line-height:1.45}
.sr-cell-edit-hint{position:absolute;top:3px;right:4px;font-size:10px;color:var(--sa-brand);opacity:0;transition:opacity .12s;pointer-events:none}
.sr-cell.is-editable:hover .sr-cell-edit-hint{opacity:.85}

/* Legend Row */
.sr-legend{display:flex;align-items:center;gap:14px;flex-wrap:wrap;padding:8px 14px;background:#fff;border-bottom:1px solid var(--sa-border);font-size:11.5px;color:var(--sa-muted)}
.sr-legend span{display:inline-flex;align-items:center;gap:5px}
.sr-leg-sw{width:13px;height:13px;border-radius:3px;border:1px solid #cbd5e1;display:inline-block}

/* Weekly Recurring Schedule Cards */
.sr-weekly-grid{display:flex;flex-direction:column;gap:14px;padding:16px}
.sr-emp-card{background:#fff;border:1px solid var(--sa-border);border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(15,23,42,.03)}
.sr-emp-card-head{background:#f8fafc;border-bottom:1px solid var(--sa-border);padding:10px 14px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.sr-emp-quickbar{background:#fafbff;border-bottom:1px solid var(--sa-border);padding:9px 14px;display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12px}
.sr-emp-quickbar label{font-size:11px;font-weight:700;color:var(--sa-muted);text-transform:uppercase;margin:0}
.sr-weekly-tbl{width:100%;border-collapse:collapse;font-size:12.5px}
.sr-weekly-tbl th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:var(--sa-muted);padding:7px 12px;border-bottom:1px solid var(--sa-border);background:#fff}
.sr-weekly-tbl td{padding:7px 12px;border-bottom:1px solid #f1f5f9;vertical-align:middle}
.sr-weekly-tbl tbody tr:last-child td{border-bottom:none}
.sr-weekly-tbl tr.is-off-row td{background:#fff5f7}
.sr-weekly-tbl tr.is-off-row .sr-slot-inputs{opacity:.38;pointer-events:none}
.sr-time-pair{display:inline-flex;align-items:center;gap:5px}
.sr-time-inp{border:1px solid var(--sa-border);border-radius:6px;padding:4px 7px;font-size:12px;color:var(--sa-ink);background:#fff;width:112px}
.sr-time-inp:focus{outline:none;border-color:var(--sa-brand)}

/* Modal */
.sr-modal-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.52);z-index:10050;display:none;align-items:center;justify-content:center;padding:16px}
.sr-modal-backdrop.is-open{display:flex}
.sr-modal{background:#fff;border-radius:14px;width:100%;max-width:520px;box-shadow:0 20px 50px rgba(15,23,42,.25);overflow:hidden;border:1px solid var(--sa-border)}
.sr-modal .sa-grid2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.sr-modal-head{background:#f8fafc;border-bottom:1px solid var(--sa-border);padding:13px 16px;display:flex;align-items:center;justify-content:space-between;gap:10px}
.sr-modal-head h3{margin:0;font-size:15px;font-weight:800;color:var(--sa-dark)}
.sr-modal-close{border:none;background:transparent;font-size:20px;line-height:1;color:var(--sa-muted);cursor:pointer;padding:2px 6px;border-radius:6px}
.sr-modal-close:hover{background:#e2e8f0;color:var(--sa-dark)}
.sr-modal-body{padding:16px;display:flex;flex-direction:column;gap:12px;max-height:76vh;overflow-y:auto}
.sr-modal-foot{background:#f8fafc;border-top:1px solid var(--sa-border);padding:11px 16px;display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.sr-seg-toggle{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.sr-seg-btn{border:1.5px solid var(--sa-border);background:#fff;border-radius:9px;padding:8px 10px;font-size:13px;font-weight:700;color:var(--sa-slate);cursor:pointer;text-align:center}
.sr-seg-btn.is-active-work{border-color:var(--sa-ok);background:var(--sa-oksoft);color:var(--sa-ok)}
.sr-seg-btn.is-active-off{border-color:#ec4899;background:#fce7f3;color:#9d174d}
.sr-slot-row{display:flex;align-items:center;gap:8px;padding:7px 10px;background:#f8fafc;border:1px solid var(--sa-border);border-radius:8px}
.sr-slot-row .sr-slot-lbl{font-size:11.5px;font-weight:700;color:var(--sa-muted);min-width:48px}
.sr-ref-banner{font-size:12px;color:var(--sa-slate);background:#f1f5f9;border-radius:8px;padding:7px 10px;border:1px solid var(--sa-border)}

/* Custom Month & Date Pickers (replaces native browser inputs) */
.sr-picker-wrap{position:relative;display:inline-flex;align-items:center}
.sr-picker-wrap.is-block{display:flex;width:100%}
.sr-date-btn{display:inline-flex;align-items:center;justify-content:space-between;gap:8px;background:#fff;border:1px solid var(--sa-border);border-radius:8px;padding:6px 10px;font-size:12.5px;font-weight:600;color:var(--sa-dark);cursor:pointer;transition:border-color .15s,box-shadow .15s;min-height:34px;text-align:left}
.sr-picker-wrap.is-block .sr-date-btn{width:100%}
.sr-date-btn:hover,.sr-date-btn.is-open{border-color:var(--sa-brand);box-shadow:0 0 0 3px rgba(67,70,110,.09)}
.sr-date-btn .sr-date-ph{color:#94a3b8;font-weight:500}
.sr-date-btn-right{display:inline-flex;align-items:center;gap:4px;flex-shrink:0}
.sr-date-clear{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:#e2e8f0;color:#475569;font-size:12px;line-height:1;font-weight:700}
.sr-date-clear:hover{background:#cbd5e1;color:#0f172a}
.sr-cal-pop{position:absolute;top:calc(100% + 6px);left:0;z-index:10150;background:#fff;border:1px solid var(--sa-border);border-radius:12px;box-shadow:0 16px 38px rgba(15,23,42,.18);padding:11px;width:274px;display:none}
.sr-cal-pop.is-open{display:block}
.sr-cal-pop.is-fixed{position:fixed;top:0;left:0}
.sr-cal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;gap:6px}
.sr-cal-title{font-size:13px;font-weight:800;color:var(--sa-dark)}
.sr-cal-nav{border:1px solid var(--sa-border);background:#f8fafc;color:var(--sa-dark);width:26px;height:26px;border-radius:7px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;line-height:1}
.sr-cal-nav:hover{background:#e2e8f0}
.sr-cal-quick{display:flex;flex-wrap:wrap;gap:4px;margin-bottom:8px;padding-bottom:8px;border-bottom:1px solid #f1f5f9}
.sr-cal-chip{border:1px solid var(--sa-border);background:#f8fafc;color:var(--sa-slate);border-radius:999px;padding:2px 8px;font-size:11px;font-weight:600;cursor:pointer}
.sr-cal-chip:hover{border-color:var(--sa-brand);color:var(--sa-brand);background:#eef2ff}
.sr-cal-weekdays{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;margin-bottom:4px;text-align:center;font-size:10.5px;font-weight:700;color:var(--sa-muted)}
.sr-cal-days{display:grid;grid-template-columns:repeat(7,1fr);gap:2px}
.sr-cal-day{border:none;background:transparent;border-radius:7px;height:30px;font-size:12px;font-weight:600;color:var(--sa-ink);cursor:pointer;display:flex;align-items:center;justify-content:center}
.sr-cal-day:hover:not(:disabled){background:#eef2ff;color:var(--sa-brand)}
.sr-cal-day.is-start{background:#e0e7ff;color:#3730a3;font-weight:800}
.sr-cal-day.is-in-range{background:#eef2ff;color:#3730a3;border-radius:4px}
.sr-cal-day.is-end{background:var(--sa-brand);color:#fff !important;font-weight:800}
.sr-cal-day:disabled{color:#cbd5e1;cursor:not-allowed}
.sr-cal-months{display:grid;grid-template-columns:repeat(3,1fr);gap:6px}
.sr-cal-mon{border:1px solid var(--sa-border);background:#fff;border-radius:8px;padding:7px 4px;font-size:12px;font-weight:700;color:var(--sa-ink);cursor:pointer;text-align:center}
.sr-cal-mon:hover{border-color:var(--sa-brand);background:#eef2ff;color:var(--sa-brand)}
.sr-cal-mon.is-active{background:var(--sa-brand);border-color:var(--sa-brand);color:#fff}
.sr-cal-foot{display:flex;justify-content:space-between;align-items:center;margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9}

@media(max-width:1024px){
  .sr-coverage-grid{grid-template-columns:1fr}
}
</style>

@php
    $actorId = $actor ? (string) $actor->id : '';
    $avatarColors = ['#43466e', '#059669', '#d97706', '#6d5dfc', '#0284c7', '#be123c', '#0f766e'];
    $monthStr = $roster['month'];
@endphp

<div class="main-content">
    <div class="container-fluid sa-scope py-3">
        {{-- Page Header --}}
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <h2 class="h5 mb-0 fw-bold" style="color:var(--sa-dark)">
                    {{ $canManage ? 'Employee Shift Roster' : 'Team & My Shift Roster' }}
                </h2>
                <div style="font-size:12.5px;color:var(--sa-muted)">
                    @if($canManage)
                        Maintain recurring split shifts, manage reusable templates, and override any specific date or day off.
                    @else
                        View your scheduled shifts, upcoming off days, and the monthly team shift sheet.
                    @endif
                </div>
            </div>
            <div class="sa-tools">
                @if($canManage)
                    <a href="{{ route('admin.staff-activity.index') }}" class="sa-btn-outline">&larr; Live Shift Board</a>
                    <a href="{{ route('admin.staff-activity.settings') }}" class="sa-btn-outline">Activity Settings</a>
                @elseif($actorId)
                    <a href="{{ route('admin.staff-activity.timeline', ['user' => $actorId]) }}" class="sa-btn-outline">My Day Timeline</a>
                @endif
            </div>
        </div>

        {{-- Main Roster Card (Monthly Matrix + Weekly Recurring Schedule Editor + Templates) --}}
        <div class="sa-mock">
            <div class="sr-toolbar">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="sr-tabs" role="tablist">
                        <a href="{{ route('admin.staff-activity.shifts', ['month' => $monthStr, 'tab' => 'monthly', 'employee' => $filterEmployee ?: null]) }}"
                           class="sr-tab {{ $activeTab === 'monthly' ? 'is-active' : '' }}">
                            Monthly Shift Sheet
                        </a>
                        @if($canManage)
                            <a href="{{ route('admin.staff-activity.shifts', ['month' => $monthStr, 'tab' => 'weekly']) }}"
                               class="sr-tab {{ $activeTab === 'weekly' ? 'is-active' : '' }}">
                                Weekly Default Schedules
                            </a>
                            <a href="{{ route('admin.staff-activity.shifts', ['month' => $monthStr, 'tab' => 'templates']) }}"
                               class="sr-tab {{ $activeTab === 'templates' ? 'is-active' : '' }}">
                                Shift Templates ({{ $templates->count() }})
                            </a>
                        @endif
                    </div>
                </div>

                @if($activeTab === 'monthly')
                    <div class="sa-tools">
                        <a href="{{ route('admin.staff-activity.shifts', ['month' => $roster['prev_month'], 'tab' => 'monthly', 'employee' => $filterEmployee ?: null]) }}" class="sa-btn-outline">&lsaquo; Prev</a>
                        <form method="GET" action="{{ route('admin.staff-activity.shifts') }}" id="sr-month-filter-form" class="d-inline-flex align-items-center gap-2 mb-0">
                            <input type="hidden" name="tab" value="monthly">
                            <input type="hidden" name="month" id="sr-month-value" value="{{ $monthStr }}">
                            <div class="sr-picker-wrap" id="sr-month-picker-wrap">
                                <button type="button" class="sr-date-btn" id="sr-month-picker-btn" aria-haspopup="dialog" aria-expanded="false">
                                    <span id="sr-month-picker-label">{{ $roster['month_label'] }}</span>
                                    <span class="material-icons" style="font-size:16px;color:var(--sa-muted)">calendar_month</span>
                                </button>
                                <div class="sr-cal-pop" id="sr-month-pop" style="width:246px">
                                    <div class="sr-cal-head">
                                        <button type="button" class="sr-cal-nav" id="sr-mp-prev-yr" aria-label="Previous year">&lsaquo;</button>
                                        <span class="sr-cal-title" id="sr-mp-year"></span>
                                        <button type="button" class="sr-cal-nav" id="sr-mp-next-yr" aria-label="Next year">&rsaquo;</button>
                                    </div>
                                    <div class="sr-cal-months" id="sr-mp-grid"></div>
                                    <div class="sr-cal-foot">
                                        <button type="button" class="sr-cal-chip" id="sr-mp-this">This Month</button>
                                        <span style="font-size:11px;color:var(--sa-muted)">Pick a month</span>
                                    </div>
                                </div>
                            </div>
                            <select name="employee" class="sa-input js-select" style="padding:4px 8px" onchange="this.form.submit()" aria-label="Filter employee">
                                <option value="">All Staff ({{ $allStaff->count() }})</option>
                                @if($actorId)
                                    <option value="{{ $actorId }}" @selected($filterEmployee === $actorId)>My Shifts Only</option>
                                @endif
                                @foreach($allStaff as $stf)
                                    @if((string) $stf->id !== $actorId)
                                        <option value="{{ $stf->id }}" @selected($filterEmployee === (string) $stf->id)>
                                            {{ trim($stf->first_name.' '.$stf->last_name) ?: $stf->email }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </form>
                        <a href="{{ route('admin.staff-activity.shifts', ['month' => $roster['next_month'], 'tab' => 'monthly', 'employee' => $filterEmployee ?: null]) }}" class="sa-btn-outline">Next &rsaquo;</a>
                        @if($monthStr !== $currentMonthStr)
                            <a href="{{ route('admin.staff-activity.shifts', ['month' => $currentMonthStr, 'tab' => 'monthly', 'employee' => $filterEmployee ?: null]) }}" class="sa-btn-outline">This Month</a>
                        @endif
                    </div>
                @elseif($activeTab === 'weekly')
                    <div class="sa-tools">
                        <input type="search" id="sr-weekly-search" class="sa-input" placeholder="Filter employee..." style="width:190px;padding:5px 9px">
                    </div>
                @endif
            </div>

            @if($activeTab === 'monthly')
                {{-- Legend --}}
                <div class="sr-legend">
                    <span><i class="sr-leg-sw" style="background:#fce7f3;border-color:#f9a8d4"></i> OFF</span>
                    <span><i class="sr-leg-sw" style="background:#fef3c7;border-color:#fcd34d"></i> Date Override</span>
                    <span><i class="sr-leg-sw" style="background:#e0f2fe;border-color:#7dd3fc"></i> Holiday</span>
                    <span><i class="sr-leg-sw" style="background:#ffedd5;border-color:#fdba74"></i> Approved Leave</span>
                    <span><i class="sr-leg-sw" style="background:#fefce8;border-color:#fde047"></i> Alternating Week</span>
                    @if($canManage)
                        <span style="margin-left:auto;color:var(--sa-brand);font-weight:600">Click any cell to override shift or mark OFF</span>
                    @endif
                </div>

                {{-- Monthly Date × Employee Spreadsheet Table --}}
                <div class="sr-sheet-wrap">
                    <table class="sr-sheet" id="sr-monthly-table">
                        <thead>
                            <tr>
                                <th class="col-date">Date</th>
                                <th class="col-day">Day</th>
                                @foreach($visibleStaff as $stf)
                                    @php
                                        $sid = (string) $stf->id;
                                        $stfName = trim($stf->first_name.' '.$stf->last_name) ?: $stf->email;
                                        $stat = $roster['employee_stats'][$sid] ?? ['working_days' => 0, 'off_days' => 0, 'total_hours_label' => '0h'];
                                    @endphp
                                    <th class="{{ $sid === $actorId ? 'is-me' : '' }}">
                                        {{ $stfName }}
                                        <span class="sr-th-sub">{{ $stat['working_days'] }}d · {{ $stat['total_hours_label'] }} · {{ $stat['off_days'] }} off</span>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($roster['days'] as $dayRow)
                                <tr class="{{ $dayRow['week_parity'] === 1 ? 'sr-week-alt' : '' }} {{ $dayRow['is_today'] ? 'sr-row-today' : '' }}">
                                    <td class="col-date">
                                        {{ $dayRow['date_label'] }}
                                        @if($dayRow['is_today'])
                                            <span class="sr-today-tag">Today</span>
                                        @endif
                                    </td>
                                    <td class="col-day">{{ $dayRow['day_name'] }}</td>
                                    @foreach($visibleStaff as $stf)
                                        @php
                                            $sid = (string) $stf->id;
                                            $stfName = trim($stf->first_name.' '.$stf->last_name) ?: $stf->email;
                                            $cell = $dayRow['cells'][$sid];
                                            $weeklyRef = $weeklyMatrix[$sid]['days'][$dayRow['day_key']] ?? ['is_off' => false, 'human_label' => 'Default', 'slots' => []];
                                            $cellClasses = ['sr-cell'];
                                            if ($canManage) $cellClasses[] = 'is-editable';
                                            if ($sid === $actorId) $cellClasses[] = 'is-me-col';
                                            if (! $cell['is_scheduled']) {
                                                if ($cell['day_status'] === 'holiday') {
                                                    $cellClasses[] = 'is-holiday';
                                                } elseif ($cell['day_status'] === 'on_leave') {
                                                    $cellClasses[] = 'is-leave';
                                                } else {
                                                    $cellClasses[] = 'is-off';
                                                }
                                            }
                                            if (! empty($cell['is_override'])) {
                                                $cellClasses[] = 'is-override';
                                            }
                                            $displayText = $cell['is_scheduled']
                                                ? ($cell['human_window_label'] ?? $cell['window_label'])
                                                : ($cell['day_status'] === 'week_off' ? 'OFF' : $cell['day_status_label']);
                                            $cellTitle = implode(' · ', array_filter([
                                                $stfName.' — '.$dayRow['date_label'].' ('.$dayRow['day_name'].')',
                                                $cell['is_scheduled'] ? $displayText.' ('.$cell['total_hours_label'].')' : $cell['day_status_label'],
                                                ! empty($cell['is_override']) ? 'Manual override' : null,
                                                $cell['override_note'] ?? null,
                                            ]));
                                        @endphp
                                        <td class="{{ implode(' ', $cellClasses) }}"
                                            title="{{ $cellTitle }}"
                                            data-user-id="{{ $sid }}"
                                            data-user-name="{{ $stfName }}"
                                            data-date="{{ $dayRow['date'] }}"
                                            data-date-label="{{ $dayRow['date_label'] }}"
                                            data-day-name="{{ $dayRow['day_name'] }}"
                                            data-is-scheduled="{{ $cell['is_scheduled'] ? '1' : '0' }}"
                                            data-is-override="{{ !empty($cell['is_override']) ? '1' : '0' }}"
                                            data-note="{{ $cell['override_note'] ?? '' }}"
                                            data-slots='@json($cell['raw_slots'] ?? [])'
                                            data-weekly-label="{{ $weeklyRef['human_label'] }}"
                                            data-weekly-off="{{ !empty($weeklyRef['is_off']) ? '1' : '0' }}"
                                            data-weekly-slots='@json($weeklyRef['slots'] ?? [])'>
                                            @if($canManage)
                                                <span class="sr-cell-edit-hint">&#9998;</span>
                                            @endif
                                            <span class="sr-cell-main">{{ $displayText }}</span>
                                            @if(! empty($cell['is_override']) || ! empty($cell['override_note']))
                                                <span class="sr-cell-meta">
                                                    @if(! empty($cell['is_override']))
                                                        <span class="sr-ov-dot">Override</span>
                                                    @endif
                                                    @if(! empty($cell['override_note']))
                                                        <span>{{ \Illuminate\Support\Str::limit($cell['override_note'], 22) }}</span>
                                                    @endif
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif($activeTab === 'weekly' && $canManage)
                {{-- Tab 2: Weekly Default Schedules (Admin / Manager Only) --}}
                <div class="sr-weekly-grid" id="sr-weekly-grid">
                    <div style="font-size:12.5px;color:var(--sa-slate);background:#f8fafc;border:1px solid var(--sa-border);border-radius:9px;padding:10px 13px">
                        <b>How Weekly Schedules Work:</b> Set each employee's regular Mon–Sun timings here (supports single shifts or 2-block split shifts like <code>8 AM–12 PM, 6 PM–10 PM</code>). Leave Slot 2 blank for a single continuous shift. Any date you override on the <b>Monthly Shift Sheet</b> automatically takes priority over this weekly rule.
                    </div>

                    @foreach($allStaff as $idx => $emp)
                        @php
                            $eid = (string) $emp->id;
                            $empName = trim($emp->first_name.' '.$emp->last_name) ?: $emp->email;
                            $initials = collect(explode(' ', $empName))->filter()->take(2)->map(fn ($p) => strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'ST';
                            $prof = $profiles->get($eid);
                            $empWeekly = $weeklyMatrix[$eid] ?? ['has_saved_weekly' => false, 'days' => []];
                            $firstWorkingDay = collect($empWeekly['days'])->first(fn ($d) => empty($d['is_off']) && !empty($d['slots']));
                            $quickSlot1 = $firstWorkingDay['slots'][0] ?? ['start' => '09:00', 'end' => '18:00'];
                            $quickSlot2 = $firstWorkingDay['slots'][1] ?? ['start' => '', 'end' => ''];
                        @endphp
                        <form method="POST"
                              action="{{ route('admin.staff-activity.shifts.weekly.save') }}"
                              class="sr-emp-card js-weekly-form"
                              data-emp-name="{{ strtolower($empName.' '.$emp->email) }}">
                            @csrf
                            <input type="hidden" name="user_id" value="{{ $eid }}">
                            <input type="hidden" name="month" value="{{ $monthStr }}">

                            <div class="sr-emp-card-head">
                                <div class="sa-emp">
                                    <span class="sa-ava" style="background:{{ $avatarColors[$idx % count($avatarColors)] }}">{{ $initials }}</span>
                                    <div>
                                        <b>
                                            {{ $empName }}
                                            @if($empWeekly['has_saved_weekly'])
                                                <span class="sa-pill sa-p-ok" style="margin-left:5px">Custom Weekly</span>
                                            @else
                                                <span class="sa-pill sa-p-slate" style="margin-left:5px">Using Fallback</span>
                                            @endif
                                            @if($prof && ! $prof->requiresTimesheet())
                                                <span class="sa-pill sa-p-slate" style="margin-left:4px" title="Employee does not fill a timesheet">Skips Timesheet</span>
                                            @endif
                                        </b>
                                        <small>
                                            {{ implode(' · ', array_filter([$prof?->department, $emp->email])) }}
                                            @if($emp->user_type === 'admin-employee')
                                                · <a href="{{ route('admin.employee.profile', $eid) }}" target="_blank" rel="noopener" style="color:#2563eb;text-decoration:none;font-weight:600">HR Profile</a>
                                            @endif
                                            · <a href="{{ route('admin.staff-activity.timeline', ['user' => $eid]) }}" target="_blank" rel="noopener" style="color:#2563eb;text-decoration:none;font-weight:600">Day Timeline</a>
                                        </small>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-3 flex-wrap">
                                    <label class="d-inline-flex align-items-center gap-1 mb-0" style="font-size:12px;cursor:pointer">
                                        <input type="hidden" name="require_panel_login" value="0">
                                        <input type="checkbox" name="require_panel_login" value="1" @checked(! $prof || $prof->requiresPanelLogin())>
                                        <span>Enforce Panel Login</span>
                                    </label>
                                    <label class="d-inline-flex align-items-center gap-1 mb-0" style="font-size:12px">
                                        <span style="color:var(--sa-muted)">Grace:</span>
                                        <input type="number" name="shift_grace_minutes" value="{{ $prof?->shift_grace_minutes ?? 10 }}" min="0" max="60" class="sa-input" style="width:62px;padding:3px 6px;font-size:12px">
                                        <span style="color:var(--sa-muted)">m</span>
                                    </label>
                                    <button type="submit" class="sa-btn-primary js-weekly-save-btn">Save Weekly Schedule</button>
                                </div>
                            </div>

                            {{-- Quick Apply Bar --}}
                            <div class="sr-emp-quickbar">
                                <label>Quick Fill:</label>
                                <span style="color:var(--sa-muted)">Slot 1</span>
                                <span class="sr-time-pair">
                                    <input type="time" class="sr-time-inp js-qf-s1" value="{{ $quickSlot1['start'] ?? '' }}">
                                    <span>–</span>
                                    <input type="time" class="sr-time-inp js-qf-e1" value="{{ $quickSlot1['end'] ?? '' }}">
                                </span>
                                <span style="color:var(--sa-muted);margin-left:6px">Slot 2 (optional)</span>
                                <span class="sr-time-pair">
                                    <input type="time" class="sr-time-inp js-qf-s2" value="{{ $quickSlot2['start'] ?? '' }}">
                                    <span>–</span>
                                    <input type="time" class="sr-time-inp js-qf-e2" value="{{ $quickSlot2['end'] ?? '' }}">
                                </span>
                                <button type="button" class="sa-btn-outline js-qf-apply">Apply to Working Days</button>
                                @if($templates->isNotEmpty())
                                    <select class="sa-input js-qf-tpl js-select" style="padding:3px 8px;font-size:12px;margin-left:auto">
                                        <option value="">Load Template...</option>
                                        @foreach($templates as $tpl)
                                            <option value='@json($tpl->resolvedSlots())'>{{ $tpl->name }} ({{ $tpl->windowLabel() }})</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>

                            <div class="sa-roster-wrap">
                                <table class="sr-weekly-tbl">
                                    <thead>
                                        <tr>
                                            <th style="width:120px">Day</th>
                                            <th style="width:85px">Day Off</th>
                                            <th>Shift Slot 1 (Start – End)</th>
                                            <th>Shift Slot 2 · Split (Optional)</th>
                                            <th style="width:95px;text-align:right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dayLabels as $dk => $dLabel)
                                            @php
                                                $dData = $empWeekly['days'][$dk] ?? ['is_off' => false, 'slots' => [], 'hours_label' => '0h'];
                                                $s1 = $dData['slots'][0] ?? ['start' => '', 'end' => ''];
                                                $s2 = $dData['slots'][1] ?? ['start' => '', 'end' => ''];
                                            @endphp
                                            <tr class="js-wday-row {{ $dData['is_off'] ? 'is-off-row' : '' }}" data-day="{{ $dk }}">
                                                <td><b>{{ $dLabel }}</b></td>
                                                <td>
                                                    <label class="d-inline-flex align-items-center gap-1 mb-0" style="cursor:pointer;font-size:12px;font-weight:700;color:#9d174d">
                                                        <input type="checkbox"
                                                               class="js-wday-off"
                                                               name="days[{{ $dk }}][is_off]"
                                                               value="1"
                                                               @checked($dData['is_off'])>
                                                        <span>OFF</span>
                                                    </label>
                                                </td>
                                                <td>
                                                    <div class="sr-slot-inputs sr-time-pair">
                                                        <input type="time" class="sr-time-inp js-s1-start" name="days[{{ $dk }}][slots][0][start]" value="{{ $s1['start'] }}">
                                                        <span>–</span>
                                                        <input type="time" class="sr-time-inp js-s1-end" name="days[{{ $dk }}][slots][0][end]" value="{{ $s1['end'] }}">
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="sr-slot-inputs sr-time-pair">
                                                        <input type="time" class="sr-time-inp js-s2-start" name="days[{{ $dk }}][slots][1][start]" value="{{ $s2['start'] }}">
                                                        <span>–</span>
                                                        <input type="time" class="sr-time-inp js-s2-end" name="days[{{ $dk }}][slots][1][end]" value="{{ $s2['end'] }}">
                                                    </div>
                                                </td>
                                                <td style="text-align:right">
                                                    <span class="sa-pill {{ $dData['is_off'] ? 'sa-p-bad' : 'sa-p-slate' }} js-wday-total">
                                                        {{ $dData['is_off'] ? 'OFF' : $dData['hours_label'] }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </form>
                    @endforeach
                </div>
            @elseif($activeTab === 'templates' && $canManage)
                {{-- Reusable Shift Templates Manager (supports single & split shifts) --}}
                <div class="sa-mock-body" style="padding:16px">
                    <div style="font-size:12.5px;color:var(--sa-muted);margin-bottom:12px">
                        Create reusable single-block or split-shift templates (e.g., <b>8 AM–12 PM, 6 PM–10 PM</b>). Templates can be applied with one click inside <b>Weekly Default Schedules</b> or the <b>Day Override</b> modal.
                    </div>

                    <form method="POST" action="{{ route('admin.staff-activity.templates.store') }}" class="d-flex flex-wrap gap-2 align-items-end mb-4 p-3" style="background:#f8fafc;border:1px solid var(--sa-border);border-radius:10px">
                        @csrf
                        <div class="sa-field mb-0" style="flex:1;min-width:160px">
                            <label>Template Name</label>
                            <input type="text" name="name" placeholder="e.g. Saima Split Shift" class="sa-input" required>
                        </div>
                        <div class="sa-field mb-0">
                            <label>Slot 1 Start</label>
                            <input type="time" name="start_time" value="09:00" class="sa-input" required>
                        </div>
                        <div class="sa-field mb-0">
                            <label>Slot 1 End</label>
                            <input type="time" name="end_time" value="13:00" class="sa-input" required>
                        </div>
                        <div class="sa-field mb-0">
                            <label>Slot 2 Start (opt.)</label>
                            <input type="time" name="start_time_2" class="sa-input">
                        </div>
                        <div class="sa-field mb-0">
                            <label>Slot 2 End (opt.)</label>
                            <input type="time" name="end_time_2" class="sa-input">
                        </div>
                        <div class="sa-field mb-0" style="width:82px">
                            <label>Grace (m)</label>
                            <input type="number" name="grace_minutes" value="10" min="0" max="60" class="sa-input" required>
                        </div>
                        <div class="sa-field mb-0" style="width:82px">
                            <label>Break (m)</label>
                            <input type="number" name="max_break_minutes" value="45" min="5" max="180" class="sa-input" required>
                        </div>
                        <button type="submit" class="sa-btn-primary" style="height:34px">Add Template</button>
                    </form>

                    @if($templates->isNotEmpty())
                        <div class="sa-roster-wrap">
                            <table class="sa-roster">
                                <thead>
                                    <tr>
                                        <th>Template Name</th>
                                        <th>Shift Timing</th>
                                        <th>Total Hours</th>
                                        <th>Grace</th>
                                        <th>Max Break</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($templates as $tpl)
                                        @php
                                            $tplSlots = $tpl->resolvedSlots();
                                            $tplS1 = $tplSlots[0] ?? ['start' => $tpl->start_time, 'end' => $tpl->end_time];
                                            $tplS2 = $tplSlots[1] ?? ['start' => '', 'end' => ''];
                                            $tplHuman = \Modules\AdminModule\Services\EmployeeShiftService::formatHumanSlots($tplSlots);
                                            $tplHours = \Modules\AdminModule\Services\EmployeeShiftService::formatHoursMinutes(\Modules\AdminModule\Services\EmployeeShiftService::slotsTotalMinutes($tplSlots));
                                        @endphp
                                        <tr>
                                            <td><b>{{ $tpl->name }}</b></td>
                                            <td>{{ $tplHuman }}</td>
                                            <td><span class="sa-pill sa-p-info">{{ $tplHours }}</span></td>
                                            <td>{{ $tpl->grace_minutes }}m</td>
                                            <td>{{ $tpl->max_break_minutes }}m</td>
                                            <td style="text-align:right;white-space:nowrap">
                                                <button type="button"
                                                        class="sa-btn-xs js-edit-template"
                                                        data-action="{{ route('admin.staff-activity.templates.update', $tpl->id) }}"
                                                        data-name="{{ $tpl->name }}"
                                                        data-s1-start="{{ $tplS1['start'] }}"
                                                        data-s1-end="{{ $tplS1['end'] }}"
                                                        data-s2-start="{{ $tplS2['start'] }}"
                                                        data-s2-end="{{ $tplS2['end'] }}"
                                                        data-grace="{{ $tpl->grace_minutes }}"
                                                        data-break="{{ $tpl->max_break_minutes }}">
                                                    Edit
                                                </button>
                                                <form method="POST" action="{{ route('admin.staff-activity.templates.destroy', $tpl->id) }}" class="d-inline" data-confirm-message="Delete this shift template?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="sa-btn-xs bad">Remove</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div style="font-size:12.5px;color:var(--sa-muted)">No shift templates saved yet. Add one above to reuse split or single shifts across staff.</div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Day Override Modal (Admin / Manager Only) --}}
@if($canManage)
<div class="sr-modal-backdrop sa-scope" id="sr-override-modal" role="dialog" aria-modal="true" aria-labelledby="sr-ov-title">
    <div class="sr-modal">
        <div class="sr-modal-head">
            <div>
                <h3 id="sr-ov-title">Edit Day Shift</h3>
                <div id="sr-ov-sub" style="font-size:12px;color:var(--sa-muted)"></div>
            </div>
            <button type="button" class="sr-modal-close" id="sr-ov-close" aria-label="Close">&times;</button>
        </div>
        <form id="sr-ov-form">
            @csrf
            <input type="hidden" id="sr-ov-user-id" name="user_id">
            <input type="hidden" id="sr-ov-date" name="shift_date">
            <div class="sr-modal-body">
                <div class="sr-ref-banner" id="sr-ov-weekly-ref"></div>

                <div class="sr-seg-toggle">
                    <button type="button" class="sr-seg-btn is-active-work" id="sr-ov-mode-work">Working Shift</button>
                    <button type="button" class="sr-seg-btn" id="sr-ov-mode-off">Day Off (OFF)</button>
                </div>

                <div id="sr-ov-slots-section">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span style="font-size:12px;font-weight:700;color:var(--sa-dark)">Shift Time Slots (supports split shifts)</span>
                        <span class="sa-pill sa-p-info" id="sr-ov-total-hrs">0h</span>
                    </div>
                    <div id="sr-ov-slots-list" class="d-flex flex-column gap-2"></div>
                    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mt-2">
                        <button type="button" class="sa-btn-outline" id="sr-ov-add-slot">+ Add Split Slot</button>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="sa-btn-outline" id="sr-ov-copy-weekly">Use Weekly Default</button>
                            @if($templates->isNotEmpty())
                                <select id="sr-ov-tpl-select" class="sa-input js-select" style="padding:4px 8px;font-size:12px">
                                    <option value="">Template...</option>
                                    @foreach($templates as $tpl)
                                        <option value='@json($tpl->resolvedSlots())'>{{ $tpl->name }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="sa-grid2" style="gap:10px">
                    <div class="sa-field mb-0">
                        <label for="sr-ov-date-end-btn">Apply Through Date (optional range)</label>
                        <input type="hidden" id="sr-ov-date-end" name="shift_date_end" value="">
                        <div class="sr-picker-wrap is-block" id="sr-ov-dp-wrap">
                            <button type="button" class="sr-date-btn" id="sr-ov-date-end-btn" aria-haspopup="dialog" aria-expanded="false">
                                <span id="sr-ov-date-end-text" class="sr-date-ph">Single day only</span>
                                <span class="sr-date-btn-right">
                                    <span class="sr-date-clear" id="sr-ov-date-end-clear" title="Clear end date" style="display:none">&times;</span>
                                    <span class="material-icons" style="font-size:16px;color:var(--sa-muted)">calendar_today</span>
                                </span>
                            </button>
                            <div class="sr-cal-pop is-up" id="sr-ov-dp-pop">
                                <div class="sr-cal-head">
                                    <button type="button" class="sr-cal-nav" id="sr-dp-prev" aria-label="Previous month">&lsaquo;</button>
                                    <span class="sr-cal-title" id="sr-dp-title"></span>
                                    <button type="button" class="sr-cal-nav" id="sr-dp-next" aria-label="Next month">&rsaquo;</button>
                                </div>
                                <div class="sr-cal-quick">
                                    <button type="button" class="sr-cal-chip" data-preset="single">Single day</button>
                                    <button type="button" class="sr-cal-chip" data-preset="plus1">+1 day</button>
                                    <button type="button" class="sr-cal-chip" data-preset="plus2">+2 days</button>
                                    <button type="button" class="sr-cal-chip" data-preset="week">End of week</button>
                                </div>
                                <div class="sr-cal-weekdays">
                                    <span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span>
                                </div>
                                <div class="sr-cal-days" id="sr-dp-days"></div>
                            </div>
                        </div>
                    </div>
                    <div class="sa-field mb-0">
                        <label for="sr-ov-note">Override Note (optional)</label>
                        <input type="text" id="sr-ov-note" name="note" maxlength="255" placeholder="e.g. Swapped off with Sun" class="sa-input">
                    </div>
                </div>

                <div id="sr-ov-error" style="display:none;color:var(--sa-bad);font-size:12.5px;font-weight:600"></div>
            </div>
            <div class="sr-modal-foot">
                <div>
                    <button type="button" class="sa-btn-xs bad" id="sr-ov-clear-btn" style="display:none">Revert to Weekly Schedule</button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="sa-btn-outline" id="sr-ov-cancel">Cancel</button>
                    <button type="submit" class="sa-btn-primary" id="sr-ov-save-btn">Save Override</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Edit Shift Template Modal (Admin / Manager Only) --}}
<div class="sr-modal-backdrop sa-scope" id="sr-tpl-modal" role="dialog" aria-modal="true" aria-labelledby="sr-tpl-modal-title">
    <div class="sr-modal">
        <div class="sr-modal-head">
            <div>
                <h3 id="sr-tpl-modal-title">Edit Shift Template</h3>
                <div style="font-size:12px;color:var(--sa-muted)">Update template name, split-shift slots, grace, or break allowance.</div>
            </div>
            <button type="button" class="sr-modal-close" id="sr-tpl-close" aria-label="Close">&times;</button>
        </div>
        <form id="sr-tpl-form" method="POST" action="">
            @csrf
            @method('PUT')
            <div class="sr-modal-body">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="sa-field mb-0" style="flex:1">
                        <label for="sr-tpl-name">Template Name</label>
                        <input type="text" id="sr-tpl-name" name="name" maxlength="80" class="sa-input" required>
                    </div>
                    <div style="padding-top:18px">
                        <span class="sa-pill sa-p-info" id="sr-tpl-total-hrs">0h</span>
                    </div>
                </div>

                <div class="sa-grid2" style="gap:10px">
                    <div class="sa-field mb-0">
                        <label for="sr-tpl-s1-start">Slot 1 Start</label>
                        <input type="time" id="sr-tpl-s1-start" name="start_time" class="sa-input" required>
                    </div>
                    <div class="sa-field mb-0">
                        <label for="sr-tpl-s1-end">Slot 1 End</label>
                        <input type="time" id="sr-tpl-s1-end" name="end_time" class="sa-input" required>
                    </div>
                </div>

                <div>
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span style="font-size:12px;font-weight:700;color:var(--sa-muted)">Slot 2 (optional split shift)</span>
                        <button type="button" class="sa-btn-xs" id="sr-tpl-clear-s2">Clear Slot 2</button>
                    </div>
                    <div class="sa-grid2" style="gap:10px">
                        <div class="sa-field mb-0">
                            <label for="sr-tpl-s2-start">Slot 2 Start</label>
                            <input type="time" id="sr-tpl-s2-start" name="start_time_2" class="sa-input">
                        </div>
                        <div class="sa-field mb-0">
                            <label for="sr-tpl-s2-end">Slot 2 End</label>
                            <input type="time" id="sr-tpl-s2-end" name="end_time_2" class="sa-input">
                        </div>
                    </div>
                </div>

                <div class="sa-grid2" style="gap:10px">
                    <div class="sa-field mb-0">
                        <label for="sr-tpl-grace">Grace Minutes</label>
                        <input type="number" id="sr-tpl-grace" name="grace_minutes" min="0" max="60" class="sa-input" required>
                    </div>
                    <div class="sa-field mb-0">
                        <label for="sr-tpl-break">Max Break Minutes</label>
                        <input type="number" id="sr-tpl-break" name="max_break_minutes" min="5" max="180" class="sa-input" required>
                    </div>
                </div>
            </div>
            <div class="sr-modal-foot">
                <div></div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="sa-btn-outline" id="sr-tpl-cancel">Cancel</button>
                    <button type="submit" class="sa-btn-primary">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('script')
<script>
(function () {
    'use strict';

    var PAGE_CSRF = @json(csrf_token());
    var CAN_MANAGE = @json($canManage);
    var SAVE_OVERRIDE_URL = @json(route('admin.staff-activity.shifts.override.save'));
    var CLEAR_OVERRIDE_URL = @json(route('admin.staff-activity.shifts.override.clear'));

    function syncCsrfEverywhere(token) {
        if (!token) return;
        PAGE_CSRF = token;
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', token);
        document.querySelectorAll('input[name="_token"]').forEach(function (inp) {
            inp.value = token;
        });
        if (window.$ && $.ajaxSetup) {
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': token } });
        }
    }

    // Keep shell meta tag & hidden _token inputs in sync (fixes stale token after partial nav)
    syncCsrfEverywhere(PAGE_CSRF);

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && meta.getAttribute('content')) || PAGE_CSRF || '';
    }

    function refreshCsrfToken() {
        return fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'text/html' }
        }).then(function (resp) {
            return resp.text();
        }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var meta = doc.querySelector('meta[name="csrf-token"]');
            var tok = meta ? meta.getAttribute('content') : '';
            if (!tok) {
                var inp = doc.querySelector('input[name="_token"]');
                tok = inp ? inp.value : '';
            }
            if (tok) {
                syncCsrfEverywhere(tok);
                return tok;
            }
            return null;
        }).catch(function () {
            return null;
        });
    }

    function ajaxWithCsrfRetry(opts) {
        var retried = false;

        function run() {
            var token = getCsrfToken();
            var payload = opts.buildData ? opts.buildData(token) : opts.data;
            if (typeof payload === 'object' && payload !== null && !(payload instanceof FormData)) {
                payload._token = token;
            }
            $.ajax({
                url: opts.url,
                type: opts.type || 'POST',
                dataType: 'json',
                data: payload,
                headers: { 'X-CSRF-TOKEN': token },
                success: function (res) {
                    if (opts.success) opts.success(res);
                    if (opts.complete) opts.complete();
                },
                error: function (xhr) {
                    if (xhr && xhr.status === 419 && !retried) {
                        retried = true;
                        refreshCsrfToken().then(function (fresh) {
                            if (fresh) {
                                run();
                            } else {
                                if (opts.error) opts.error(xhr);
                                if (opts.complete) opts.complete();
                            }
                        });
                        return;
                    }
                    if (opts.error) opts.error(xhr);
                    if (opts.complete) opts.complete();
                }
            });
        }

        run();
    }

    // ------------------------------------------------------------------
    // 0. Custom Month Picker (Monthly Shift Sheet Toolbar)
    // ------------------------------------------------------------------
    var MONTH_SHORT = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    var MONTH_FULL = ['January','February','March','April','May','June','July','August','September','October','November','December'];

    function pad2(n) { return n < 10 ? ('0' + n) : String(n); }
    function parseIsoDate(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
        var p = iso.split('-');
        return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
    }
    function toIsoDate(d) {
        return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
    }
    function fmtNiceDate(iso) {
        var d = parseIsoDate(iso);
        if (!d) return '';
        return pad2(d.getDate()) + ' ' + MONTH_SHORT[d.getMonth()] + ' ' + d.getFullYear();
    }

    (function initCustomMonthPicker() {
        var wrap = document.getElementById('sr-month-picker-wrap');
        var btn = document.getElementById('sr-month-picker-btn');
        var pop = document.getElementById('sr-month-pop');
        var valInp = document.getElementById('sr-month-value');
        var form = document.getElementById('sr-month-filter-form');
        var yrLbl = document.getElementById('sr-mp-year');
        var grid = document.getElementById('sr-mp-grid');
        var prevBtn = document.getElementById('sr-mp-prev-yr');
        var nextBtn = document.getElementById('sr-mp-next-yr');
        if (!wrap || !btn || !pop || !valInp || !form) return;

        var curParts = (valInp.value || '').split('-');
        var activeYr = parseInt(curParts[0], 10) || (new Date()).getFullYear();
        var activeMo = parseInt(curParts[1], 10) || ((new Date()).getMonth() + 1);
        var viewYr = activeYr;

        function renderMonthGrid() {
            yrLbl.textContent = String(viewYr);
            grid.innerHTML = '';
            for (var m = 1; m <= 12; m++) {
                (function (mo) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'sr-cal-mon' + ((viewYr === activeYr && mo === activeMo) ? ' is-active' : '');
                    b.textContent = MONTH_SHORT[mo - 1];
                    b.addEventListener('click', function () {
                        valInp.value = viewYr + '-' + pad2(mo);
                        pop.classList.remove('is-open');
                        btn.classList.remove('is-open');
                        btn.setAttribute('aria-expanded', 'false');
                        form.submit();
                    });
                    grid.appendChild(b);
                })(m);
            }
        }

        function closeMonthPop() {
            pop.classList.remove('is-open');
            btn.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
        }

        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var opening = !pop.classList.contains('is-open');
            if (opening) {
                viewYr = activeYr;
                renderMonthGrid();
                pop.classList.add('is-open');
                btn.classList.add('is-open');
                btn.setAttribute('aria-expanded', 'true');
            } else {
                closeMonthPop();
            }
        });
        prevBtn.addEventListener('click', function (ev) { ev.stopPropagation(); viewYr -= 1; renderMonthGrid(); });
        nextBtn.addEventListener('click', function (ev) { ev.stopPropagation(); viewYr += 1; renderMonthGrid(); });
        var thisBtn = document.getElementById('sr-mp-this');
        if (thisBtn) {
            thisBtn.addEventListener('click', function (ev) {
                ev.stopPropagation();
                var now = new Date();
                valInp.value = now.getFullYear() + '-' + pad2(now.getMonth() + 1);
                closeMonthPop();
                form.submit();
            });
        }
        pop.addEventListener('click', function (ev) { ev.stopPropagation(); });
        document.addEventListener('click', closeMonthPop);
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') closeMonthPop(); });
    })();

    function calcMinutes(start, end) {
        if (!start || !end) return 0;
        var sp = start.split(':'), ep = end.split(':');
        if (sp.length < 2 || ep.length < 2) return 0;
        var s = parseInt(sp[0], 10) * 60 + parseInt(sp[1], 10);
        var e = parseInt(ep[0], 10) * 60 + parseInt(ep[1], 10);
        if (isNaN(s) || isNaN(e) || s === e) return 0;
        if (e <= s) e += 1440;
        return e - s;
    }

    function fmtMins(mins) {
        if (mins <= 0) return '0h';
        var h = Math.floor(mins / 60), m = mins % 60;
        if (h > 0 && m > 0) return h + 'h ' + m + 'm';
        return h > 0 ? (h + 'h') : (m + 'm');
    }

    function escHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ------------------------------------------------------------------
    // 1. Weekly Schedule Editor Interactions (Admin / Manager)
    // ------------------------------------------------------------------
    var weeklySearch = document.getElementById('sr-weekly-search');
    if (weeklySearch) {
        weeklySearch.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll('.js-weekly-form').forEach(function (card) {
                var name = card.getAttribute('data-emp-name') || '';
                card.style.display = (!q || name.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    function updateWeeklyRowTotal(tr) {
        var isOff = tr.querySelector('.js-wday-off').checked;
        tr.classList.toggle('is-off-row', isOff);
        var pill = tr.querySelector('.js-wday-total');
        if (!pill) return;
        if (isOff) {
            pill.textContent = 'OFF';
            pill.className = 'sa-pill sa-p-bad js-wday-total';
            return;
        }
        var mins = calcMinutes(tr.querySelector('.js-s1-start').value, tr.querySelector('.js-s1-end').value)
            + calcMinutes(tr.querySelector('.js-s2-start').value, tr.querySelector('.js-s2-end').value);
        pill.textContent = fmtMins(mins);
        pill.className = 'sa-pill ' + (mins > 0 ? 'sa-p-ok' : 'sa-p-warn') + ' js-wday-total';
    }

    document.querySelectorAll('.js-weekly-form').forEach(function (form) {
        form.querySelectorAll('.js-wday-row').forEach(function (tr) {
            tr.querySelectorAll('input').forEach(function (inp) {
                inp.addEventListener('change', function () { updateWeeklyRowTotal(tr); });
            });
        });

        var qfApply = form.querySelector('.js-qf-apply');
        if (qfApply) {
            qfApply.addEventListener('click', function () {
                var s1 = form.querySelector('.js-qf-s1').value;
                var e1 = form.querySelector('.js-qf-e1').value;
                var s2 = form.querySelector('.js-qf-s2').value;
                var e2 = form.querySelector('.js-qf-e2').value;
                form.querySelectorAll('.js-wday-row').forEach(function (tr) {
                    if (tr.querySelector('.js-wday-off').checked) return;
                    tr.querySelector('.js-s1-start').value = s1;
                    tr.querySelector('.js-s1-end').value = e1;
                    tr.querySelector('.js-s2-start').value = s2;
                    tr.querySelector('.js-s2-end').value = e2;
                    updateWeeklyRowTotal(tr);
                });
            });
        }

        var qfTpl = form.querySelector('.js-qf-tpl');
        if (qfTpl) {
            qfTpl.addEventListener('change', function () {
                if (!this.value) return;
                try {
                    var slots = JSON.parse(this.value);
                    if (Array.isArray(slots) && slots.length) {
                        form.querySelector('.js-qf-s1').value = slots[0].start || '';
                        form.querySelector('.js-qf-e1').value = slots[0].end || '';
                        form.querySelector('.js-qf-s2').value = (slots[1] && slots[1].start) ? slots[1].start : '';
                        form.querySelector('.js-qf-e2').value = (slots[1] && slots[1].end) ? slots[1].end : '';
                    }
                } catch (e) {}
                this.value = '';
            });
        }

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var btn = form.querySelector('.js-weekly-save-btn');
            var origText = btn ? btn.textContent : 'Save Weekly Schedule';
            if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

            ajaxWithCsrfRetry({
                url: form.getAttribute('action'),
                type: 'POST',
                buildData: function (token) {
                    var tokInp = form.querySelector('input[name="_token"]');
                    if (tokInp) tokInp.value = token;
                    return $(form).serialize();
                },
                success: function (res) {
                    if (window.toastr) toastr.success((res && res.message) || 'Weekly schedule saved.');
                    var badge = form.querySelector('.sr-emp-card-head .sa-pill');
                    if (badge) {
                        badge.className = 'sa-pill sa-p-ok';
                        badge.textContent = 'Custom Weekly';
                    }
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save weekly schedule.';
                    if (window.toastr) toastr.error(msg); else if (typeof window.adminAlert === 'function') window.adminAlert(msg);
                },
                complete: function () {
                    if (btn) { btn.disabled = false; btn.textContent = origText; }
                }
            });
        });
    });

    // ------------------------------------------------------------------
    // 2. Monthly Cell Click -> Override Modal (Admin / Manager)
    // ------------------------------------------------------------------
    if (!CAN_MANAGE) return;

    var modal = document.getElementById('sr-override-modal');
    if (!modal) return;

    var titleEl = document.getElementById('sr-ov-title');
    var subEl = document.getElementById('sr-ov-sub');
    var weeklyRefEl = document.getElementById('sr-ov-weekly-ref');
    var userIdInp = document.getElementById('sr-ov-user-id');
    var dateInp = document.getElementById('sr-ov-date');
    var dateEndInp = document.getElementById('sr-ov-date-end');
    var noteInp = document.getElementById('sr-ov-note');
    var modeWorkBtn = document.getElementById('sr-ov-mode-work');
    var modeOffBtn = document.getElementById('sr-ov-mode-off');
    var slotsSection = document.getElementById('sr-ov-slots-section');
    var slotsList = document.getElementById('sr-ov-slots-list');
    var totalHrsEl = document.getElementById('sr-ov-total-hrs');
    var addSlotBtn = document.getElementById('sr-ov-add-slot');
    var copyWeeklyBtn = document.getElementById('sr-ov-copy-weekly');
    var tplSelect = document.getElementById('sr-ov-tpl-select');
    var clearBtn = document.getElementById('sr-ov-clear-btn');
    var saveBtn = document.getElementById('sr-ov-save-btn');
    var errEl = document.getElementById('sr-ov-error');
    var formEl = document.getElementById('sr-ov-form');

    var ovIsOff = false;
    var activeWeeklySlots = [];

    function updateModalTotal() {
        var mins = 0;
        slotsList.querySelectorAll('.sr-slot-row').forEach(function (row) {
            mins += calcMinutes(row.querySelector('.js-ms-start').value, row.querySelector('.js-ms-end').value);
        });
        totalHrsEl.textContent = fmtMins(mins);
        addSlotBtn.style.display = slotsList.querySelectorAll('.sr-slot-row').length >= 4 ? 'none' : '';
    }

    function renderSlotRows(slots) {
        slotsList.innerHTML = '';
        var list = (Array.isArray(slots) && slots.length) ? slots : [{ start: '09:00', end: '18:00' }];
        list.forEach(function (slot, idx) {
            appendSlotRow(slot.start || '', slot.end || '', idx);
        });
        updateModalTotal();
    }

    function appendSlotRow(startVal, endVal) {
        var idx = slotsList.querySelectorAll('.sr-slot-row').length;
        if (idx >= 4) return;
        var row = document.createElement('div');
        row.className = 'sr-slot-row';
        row.innerHTML = '<span class="sr-slot-lbl">Slot ' + (idx + 1) + '</span>'
            + '<input type="time" class="sr-time-inp js-ms-start" value="' + escHtml(startVal) + '">'
            + '<span>–</span>'
            + '<input type="time" class="sr-time-inp js-ms-end" value="' + escHtml(endVal) + '">'
            + '<button type="button" class="sa-btn-xs bad js-ms-del" style="margin-left:auto" title="Remove slot">&times;</button>';

        row.querySelectorAll('input').forEach(function (inp) {
            inp.addEventListener('change', updateModalTotal);
        });
        row.querySelector('.js-ms-del').addEventListener('click', function () {
            if (slotsList.querySelectorAll('.sr-slot-row').length <= 1) return;
            row.remove();
            slotsList.querySelectorAll('.sr-slot-row .sr-slot-lbl').forEach(function (lbl, i) {
                lbl.textContent = 'Slot ' + (i + 1);
            });
            updateModalTotal();
        });
        slotsList.appendChild(row);
        updateModalTotal();
    }

    function setOverrideMode(isOff) {
        ovIsOff = !!isOff;
        modeWorkBtn.classList.toggle('is-active-work', !ovIsOff);
        modeOffBtn.classList.toggle('is-active-off', ovIsOff);
        slotsSection.style.display = ovIsOff ? 'none' : 'block';
    }

    var dateEndBtn = document.getElementById('sr-ov-date-end-btn');
    var dateEndText = document.getElementById('sr-ov-date-end-text');
    var dateEndClear = document.getElementById('sr-ov-date-end-clear');
    var dpPop = document.getElementById('sr-ov-dp-pop');
    var dpTitle = document.getElementById('sr-dp-title');
    var dpDays = document.getElementById('sr-dp-days');
    var dpPrev = document.getElementById('sr-dp-prev');
    var dpNext = document.getElementById('sr-dp-next');

    var dpViewYr = (new Date()).getFullYear();
    var dpViewMo = (new Date()).getMonth(); // 0-indexed

    // Portal popover into modal backdrop so modal overflow never clips it
    if (dpPop && modal && dpPop.parentNode !== modal) {
        dpPop.classList.add('is-fixed');
        modal.appendChild(dpPop);
    }

    function setCustomEndDate(iso) {
        dateEndInp.value = iso || '';
        if (iso) {
            dateEndText.textContent = fmtNiceDate(iso);
            dateEndText.classList.remove('sr-date-ph');
            dateEndClear.style.display = 'inline-flex';
        } else {
            dateEndText.textContent = 'Single day only';
            dateEndText.classList.add('sr-date-ph');
            dateEndClear.style.display = 'none';
        }
    }

    function closeDatePop() {
        if (!dpPop) return;
        dpPop.classList.remove('is-open');
        if (dateEndBtn) {
            dateEndBtn.classList.remove('is-open');
            dateEndBtn.setAttribute('aria-expanded', 'false');
        }
    }

    function positionDatePop() {
        if (!dpPop || !dateEndBtn) return;
        var rect = dateEndBtn.getBoundingClientRect();
        var popW = 274;
        var popH = dpPop.offsetHeight || 310;
        var left = Math.min(Math.max(10, rect.left), window.innerWidth - popW - 10);
        var spaceBelow = window.innerHeight - rect.bottom;
        var top = (spaceBelow >= popH + 10)
            ? (rect.bottom + 6)
            : Math.max(10, rect.top - popH - 6);
        dpPop.style.left = left + 'px';
        dpPop.style.top = top + 'px';
    }

    function renderDatePicker() {
        if (!dpDays || !dpTitle) return;
        dpTitle.textContent = MONTH_FULL[dpViewMo] + ' ' + dpViewYr;
        dpDays.innerHTML = '';

        var startIso = dateInp.value || '';
        var endIso = dateEndInp.value || '';
        var startDt = parseIsoDate(startIso);
        var maxDt = startDt ? new Date(startDt.getFullYear(), startDt.getMonth(), startDt.getDate() + 30) : null;
        var maxIso = maxDt ? toIsoDate(maxDt) : '';

        var firstDay = new Date(dpViewYr, dpViewMo, 1);
        var startDow = (firstDay.getDay() + 6) % 7; // Mon=0..Sun=6
        var daysInMonth = new Date(dpViewYr, dpViewMo + 1, 0).getDate();

        for (var blank = 0; blank < startDow; blank++) {
            var sp = document.createElement('span');
            dpDays.appendChild(sp);
        }

        for (var day = 1; day <= daysInMonth; day++) {
            (function (dNum) {
                var iso = dpViewYr + '-' + pad2(dpViewMo + 1) + '-' + pad2(dNum);
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sr-cal-day';
                btn.textContent = String(dNum);

                var disabled = (startIso && iso < startIso) || (maxIso && iso > maxIso);
                btn.disabled = !!disabled;

                if (iso === startIso) btn.classList.add('is-start');
                if (endIso && iso === endIso) btn.classList.add('is-end');
                else if (startIso && endIso && iso > startIso && iso < endIso) btn.classList.add('is-in-range');

                btn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    if (iso === startIso) {
                        setCustomEndDate('');
                    } else {
                        setCustomEndDate(iso);
                    }
                    closeDatePop();
                });
                dpDays.appendChild(btn);
            })(day);
        }
    }

    if (dateEndBtn && dpPop) {
        dateEndBtn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            if (ev.target === dateEndClear) {
                setCustomEndDate('');
                closeDatePop();
                return;
            }
            var opening = !dpPop.classList.contains('is-open');
            if (opening) {
                var base = parseIsoDate(dateEndInp.value || dateInp.value) || new Date();
                dpViewYr = base.getFullYear();
                dpViewMo = base.getMonth();
                renderDatePicker();
                dpPop.classList.add('is-open');
                dateEndBtn.classList.add('is-open');
                dateEndBtn.setAttribute('aria-expanded', 'true');
                positionDatePop();
            } else {
                closeDatePop();
            }
        });
        dpPrev.addEventListener('click', function (ev) {
            ev.stopPropagation();
            dpViewMo -= 1;
            if (dpViewMo < 0) { dpViewMo = 11; dpViewYr -= 1; }
            renderDatePicker();
        });
        dpNext.addEventListener('click', function (ev) {
            ev.stopPropagation();
            dpViewMo += 1;
            if (dpViewMo > 11) { dpViewMo = 0; dpViewYr += 1; }
            renderDatePicker();
        });
        dpPop.querySelectorAll('.sr-cal-chip').forEach(function (chip) {
            chip.addEventListener('click', function (ev) {
                ev.stopPropagation();
                var preset = chip.getAttribute('data-preset');
                var base = parseIsoDate(dateInp.value);
                if (!base || preset === 'single') {
                    setCustomEndDate('');
                    closeDatePop();
                    return;
                }
                var target = new Date(base.getFullYear(), base.getMonth(), base.getDate());
                if (preset === 'plus1') target.setDate(target.getDate() + 1);
                else if (preset === 'plus2') target.setDate(target.getDate() + 2);
                else if (preset === 'week') {
                    var monIdx = (target.getDay() + 6) % 7; // Mon=0..Sun=6
                    target.setDate(target.getDate() + (6 - monIdx));
                }
                var targetIso = toIsoDate(target);
                setCustomEndDate(targetIso === dateInp.value ? '' : targetIso);
                closeDatePop();
            });
        });
        dpPop.addEventListener('click', function (ev) { ev.stopPropagation(); });
        document.addEventListener('click', closeDatePop);
        window.addEventListener('resize', function () {
            if (dpPop.classList.contains('is-open')) positionDatePop();
        });
    }

    function closeModal() {
        closeDatePop();
        modal.classList.remove('is-open');
    }

    function openModalForCell(td) {
        errEl.style.display = 'none';
        errEl.textContent = '';

        var uid = td.getAttribute('data-user-id') || '';
        var uName = td.getAttribute('data-user-name') || 'Employee';
        var dateStr = td.getAttribute('data-date') || '';
        var dateLbl = td.getAttribute('data-date-label') || dateStr;
        var dayName = td.getAttribute('data-day-name') || '';
        var isSched = td.getAttribute('data-is-scheduled') === '1';
        var isOv = td.getAttribute('data-is-override') === '1';
        var note = td.getAttribute('data-note') || '';
        var weeklyLbl = td.getAttribute('data-weekly-label') || 'Default';

        var slots = [];
        try { slots = JSON.parse(td.getAttribute('data-slots') || '[]'); } catch (e) {}
        activeWeeklySlots = [];
        try { activeWeeklySlots = JSON.parse(td.getAttribute('data-weekly-slots') || '[]'); } catch (e) {}

        titleEl.textContent = uName + ' · ' + dateLbl;
        subEl.textContent = dayName + ' (' + dateStr + ')';
        weeklyRefEl.innerHTML = 'Recurring weekly rule for <b>' + escHtml(dayName) + '</b>: <b>' + escHtml(weeklyLbl) + '</b>';

        userIdInp.value = uid;
        dateInp.value = dateStr;
        setCustomEndDate('');
        noteInp.value = note;
        clearBtn.style.display = isOv ? 'inline-flex' : 'none';

        setOverrideMode(!isSched);
        renderSlotRows(slots.length ? slots : (activeWeeklySlots.length ? activeWeeklySlots : [{ start: '09:00', end: '18:00' }]));

        modal.classList.add('is-open');
    }

    function applyUpdatedCellToDom(cellData) {
        if (!cellData) return;
        var td = document.querySelector('#sr-monthly-table td.sr-cell[data-user-id="' + cellData.user_id + '"][data-date="' + cellData.date + '"]');
        if (!td) return;

        td.classList.remove('is-off', 'is-holiday', 'is-leave', 'is-override');
        if (!cellData.is_scheduled) {
            if (cellData.day_status === 'holiday') td.classList.add('is-holiday');
            else if (cellData.day_status === 'on_leave') td.classList.add('is-leave');
            else td.classList.add('is-off');
        }
        if (cellData.is_override) {
            td.classList.add('is-override');
        }

        td.setAttribute('data-is-scheduled', cellData.is_scheduled ? '1' : '0');
        td.setAttribute('data-is-override', cellData.is_override ? '1' : '0');
        td.setAttribute('data-note', cellData.override_note || '');
        td.setAttribute('data-slots', JSON.stringify(cellData.raw_slots || []));

        var mainText = cellData.is_scheduled
            ? (cellData.human_window_label || cellData.window_label)
            : (cellData.day_status === 'week_off' ? 'OFF' : cellData.day_status_label);

        var metaHtml = '';
        if (cellData.is_override || cellData.override_note) {
            metaHtml = '<span class="sr-cell-meta">';
            if (cellData.is_override) metaHtml += '<span class="sr-ov-dot">Override</span>';
            if (cellData.override_note) {
                var nt = String(cellData.override_note);
                metaHtml += '<span>' + escHtml(nt.length > 22 ? nt.slice(0, 21) + '…' : nt) + '</span>';
            }
            metaHtml += '</span>';
        }

        td.innerHTML = '<span class="sr-cell-edit-hint">&#9998;</span>'
            + '<span class="sr-cell-main">' + escHtml(mainText) + '</span>'
            + metaHtml;
    }

    document.querySelectorAll('#sr-monthly-table td.sr-cell.is-editable').forEach(function (td) {
        td.addEventListener('click', function () {
            openModalForCell(td);
        });
    });

    modeWorkBtn.addEventListener('click', function () { setOverrideMode(false); });
    modeOffBtn.addEventListener('click', function () { setOverrideMode(true); });
    addSlotBtn.addEventListener('click', function () { appendSlotRow('', ''); });
    copyWeeklyBtn.addEventListener('click', function () {
        if (activeWeeklySlots.length) {
            setOverrideMode(false);
            renderSlotRows(activeWeeklySlots);
        }
    });
    if (tplSelect) {
        tplSelect.addEventListener('change', function () {
            if (!this.value) return;
            try {
                var slots = JSON.parse(this.value);
                if (Array.isArray(slots) && slots.length) {
                    setOverrideMode(false);
                    renderSlotRows(slots);
                }
            } catch (e) {}
            this.value = '';
        });
    }

    document.getElementById('sr-ov-close').addEventListener('click', closeModal);
    document.getElementById('sr-ov-cancel').addEventListener('click', closeModal);
    modal.addEventListener('click', function (ev) {
        if (ev.target === modal) closeModal();
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
    });

    formEl.addEventListener('submit', function (ev) {
        ev.preventDefault();
        errEl.style.display = 'none';
        errEl.textContent = '';

        var payload = {
            user_id: userIdInp.value,
            shift_date: dateInp.value,
            shift_date_end: dateEndInp.value || '',
            is_off: ovIsOff ? 1 : 0,
            note: noteInp.value.trim(),
            slots: []
        };

        if (!ovIsOff) {
            slotsList.querySelectorAll('.sr-slot-row').forEach(function (row) {
                var s = row.querySelector('.js-ms-start').value;
                var e = row.querySelector('.js-ms-end').value;
                if (s && e) payload.slots.push({ start: s, end: e });
            });
            if (!payload.slots.length) {
                errEl.textContent = 'Add at least one Start & End time, or switch to Day Off (OFF).';
                errEl.style.display = 'block';
                return;
            }
        }

        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        ajaxWithCsrfRetry({
            url: SAVE_OVERRIDE_URL,
            type: 'POST',
            data: payload,
            success: function (res) {
                if (res && res.data && Array.isArray(res.data.cells)) {
                    res.data.cells.forEach(applyUpdatedCellToDom);
                }
                closeModal();
                if (window.toastr) toastr.success((res && res.message) || 'Shift override saved.');
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not save override.';
                errEl.textContent = msg;
                errEl.style.display = 'block';
            },
            complete: function () {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Override';
            }
        });
    });

    clearBtn.addEventListener('click', function () {
        clearBtn.disabled = true;
        ajaxWithCsrfRetry({
            url: CLEAR_OVERRIDE_URL,
            type: 'DELETE',
            data: {
                user_id: userIdInp.value,
                shift_date: dateInp.value
            },
            success: function (res) {
                if (res && res.data && res.data.cell) {
                    applyUpdatedCellToDom(res.data.cell);
                }
                closeModal();
                if (window.toastr) toastr.success((res && res.message) || 'Reverted to weekly schedule.');
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Could not clear override.';
                errEl.textContent = msg;
                errEl.style.display = 'block';
            },
            complete: function () {
                clearBtn.disabled = false;
            }
        });
    });

    // ---- Edit Shift Template Modal ----
    var tplModal = document.getElementById('sr-tpl-modal');
    var tplForm = document.getElementById('sr-tpl-form');
    if (tplModal && tplForm) {
        var tplName = document.getElementById('sr-tpl-name');
        var tplS1S = document.getElementById('sr-tpl-s1-start');
        var tplS1E = document.getElementById('sr-tpl-s1-end');
        var tplS2S = document.getElementById('sr-tpl-s2-start');
        var tplS2E = document.getElementById('sr-tpl-s2-end');
        var tplGrace = document.getElementById('sr-tpl-grace');
        var tplBreak = document.getElementById('sr-tpl-break');
        var tplHoursBadge = document.getElementById('sr-tpl-total-hrs');

        function recalcTplHours() {
            var mins = 0;
            if (tplS1S.value && tplS1E.value) {
                mins += calcMinutes(tplS1S.value, tplS1E.value);
            }
            if (tplS2S.value && tplS2E.value) {
                mins += calcMinutes(tplS2S.value, tplS2E.value);
            }
            if (tplHoursBadge) tplHoursBadge.textContent = fmtMins(mins);
        }

        function closeTplModal() {
            tplModal.classList.remove('is-open');
        }

        [tplS1S, tplS1E, tplS2S, tplS2E].forEach(function (el) {
            if (el) el.addEventListener('change', recalcTplHours);
        });

        document.querySelectorAll('.js-edit-template').forEach(function (btn) {
            btn.addEventListener('click', function () {
                tplForm.setAttribute('action', btn.getAttribute('data-action') || '');
                tplName.value = btn.getAttribute('data-name') || '';
                tplS1S.value = btn.getAttribute('data-s1-start') || '';
                tplS1E.value = btn.getAttribute('data-s1-end') || '';
                tplS2S.value = btn.getAttribute('data-s2-start') || '';
                tplS2E.value = btn.getAttribute('data-s2-end') || '';
                tplGrace.value = btn.getAttribute('data-grace') || '10';
                tplBreak.value = btn.getAttribute('data-break') || '45';
                recalcTplHours();
                tplModal.classList.add('is-open');
                tplName.focus();
            });
        });

        var tplClearS2 = document.getElementById('sr-tpl-clear-s2');
        if (tplClearS2) {
            tplClearS2.addEventListener('click', function () {
                tplS2S.value = '';
                tplS2E.value = '';
                recalcTplHours();
            });
        }

        var tplCloseBtn = document.getElementById('sr-tpl-close');
        var tplCancelBtn = document.getElementById('sr-tpl-cancel');
        if (tplCloseBtn) tplCloseBtn.addEventListener('click', closeTplModal);
        if (tplCancelBtn) tplCancelBtn.addEventListener('click', closeTplModal);
        tplModal.addEventListener('click', function (e) {
            if (e.target === tplModal) closeTplModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && tplModal.classList.contains('is-open')) closeTplModal();
        });
    }
})();
</script>
@endpush
