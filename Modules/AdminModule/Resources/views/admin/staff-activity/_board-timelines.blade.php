@php
    $boardTracks = $boardTracks ?? ['rows' => [], 'axis' => [], 'axis_ticks' => [], 'is_today' => false, 'fit_shift' => null];
    $trackRows = $boardTracks['rows'] ?? [];
    $trackAxis = $boardTracks['axis'] ?? [];
    $trackTicks = $boardTracks['axis_ticks'] ?? [];
    $fitShift = $boardTracks['fit_shift'] ?? null;
@endphp

<div class="sa-mock mb-4" id="sa-board-timelines">
    <div class="sa-mock-bar">
        <div class="sa-mock-title">
            <span>Employee Timelines</span>
            <span class="sa-mock-badge" id="sa-board-tl-range">{{ ($trackAxis['start_label'] ?? '8:00 AM').' – '.($trackAxis['end_label'] ?? '10:00 PM') }}</span>
        </div>
        <div style="font-size:12px;color:var(--sa-muted)">Presence &amp; Shift Timeline and Work Engagement Track for every employee, aligned to the same clock.</div>
    </div>
    <div class="sa-mock-body">
        <div class="sa-zoom-bar" id="sa-board-zoom-bar">
            <div class="sa-zoom-controls">
                <div class="sa-zoom-stepper" role="group" aria-label="Timeline zoom controls">
                    <button type="button" class="sa-zoom-btn" id="sa-board-zoom-out" title="Zoom out (-)" aria-label="Zoom out" disabled>&minus;</button>
                    <button type="button" class="sa-zoom-level" id="sa-board-zoom-level" title="Click to reset zoom (0)">1&times;</button>
                    <button type="button" class="sa-zoom-btn" id="sa-board-zoom-in" title="Zoom in (+)" aria-label="Zoom in">+</button>
                </div>
                <div class="sa-zoom-presets" id="sa-board-zoom-presets">
                    <button type="button" class="sa-zoom-pill" data-zoom="2">2&times;</button>
                    <button type="button" class="sa-zoom-pill" data-zoom="4">4&times;</button>
                    <button type="button" class="sa-zoom-pill" data-zoom="8">8&times;</button>
                    <button type="button" class="sa-zoom-pill" data-zoom="16">16&times;</button>
                    <button type="button" class="sa-zoom-pill" data-zoom="32">32&times;</button>
                    <button type="button" class="sa-zoom-pill is-accent" id="sa-board-zoom-fit-shift" title="Zoom to scheduled shift windows" @if(empty($fitShift['width_pct'])) hidden @endif>Fit Shift</button>
                    <button type="button" class="sa-zoom-pill" id="sa-board-zoom-reset" style="display:none">Reset</button>
                </div>
            </div>
            <div class="sa-zoom-meta">
                <span class="sa-zoom-hint" id="sa-board-zoom-hint">Drag on timeline to zoom &middot; Ctrl/&#8984; + scroll</span>
                <span class="sa-zoom-range" id="sa-board-zoom-range">{{ $trackAxis['start_label'] ?? '8:00 AM' }} &ndash; {{ $trackAxis['end_label'] ?? '10:00 PM' }}</span>
            </div>
        </div>

        <div class="sa-track-head" style="padding:0 0 8px">
            <div class="sa-track-head-info">
                <div class="sa-track-head-title">
                    <span>Presence &amp; Shift Timeline</span>
                    <span class="sa-track-badge">Continuous</span>
                </div>
                <div class="sa-track-head-desc">Tracks online/active status, verified calls, idle time, background tabs, breaks, and shift gaps across the day.</div>
            </div>
            <div class="sa-track-legend">
                <span><i class="sa-sw" style="background:#10b981"></i>Active</span>
                <span><i class="sa-sw" style="background:#0d9488"></i>On Call</span>
                <span><i class="sa-sw" style="background:#f59e0b"></i>Idle</span>
                <span><i class="sa-sw" style="background:#64748b"></i>Background</span>
                <span><i class="sa-sw" style="background:#06b6d4"></i>Break</span>
                <span><i class="sa-sw" style="background:#dc2626"></i>On-Shift Offline</span>
                <span><i class="sa-sw seg-overtime"></i>Worked Extra</span>
                <span><i class="sa-sw sa-sw-shift"></i>Shift Window</span>
                @if(!empty($trackAxis['now_ts']))
                    <span><i class="sa-sw sa-sw-now"></i>Current Time</span>
                @endif
            </div>
        </div>
        <div class="sa-track-head" style="padding:0 0 10px">
            <div class="sa-track-head-info">
                <div class="sa-track-head-title">
                    <span>Work Engagement Track</span>
                    <span class="sa-track-badge">15-min slots</span>
                </div>
                <div class="sa-track-head-desc">Grades real work output vs. browsing, light activity, or fake-active (&ldquo;Ghost Online&rdquo;) windows. Numbers = work actions; ! = ghost.</div>
            </div>
            <div class="sa-track-legend">
                <span><i class="sa-sw" style="background:#059669"></i>Verified Work</span>
                <span><i class="sa-sw" style="background:#0284c7"></i>Browsing</span>
                <span><i class="sa-sw" style="background:#fcd34d"></i>Light</span>
                <span><i class="sa-sw" style="background:#dc2626"></i>Ghost Online</span>
                <span><i class="sa-sw sa-sw-shift"></i>Shift Window</span>
            </div>
        </div>

        <div class="sa-board-tl-split">
            <div class="sa-board-tl-names" id="sa-board-tl-names">
                @forelse($trackRows as $trackRow)
                    <a href="{{ $trackRow['timeline_url'] }}" class="sa-emp sa-board-tl-emp">
                        <span class="sa-ava" style="background:{{ $trackRow['avatar_color'] }}">{{ $trackRow['initials'] }}</span>
                        <div>
                            <b>{{ $trackRow['name'] }}</b>
                            <small>{{ $trackRow['shift_label'] }}</small>
                        </div>
                    </a>
                @empty
                    <div class="sa-feed-empty">No active staff found.</div>
                @endforelse
                <div class="sa-board-tl-names-axis" aria-hidden="true"></div>
            </div>

            <div class="sa-gantt-viewport sa-board-tl-viewport"
                 id="sa-board-tl-viewport"
                 tabindex="0"
                 aria-label="Zoomable all-employee daily timelines"
                 data-axis-start-sec="{{ $trackAxis['start_sec'] ?? (8 * 3600) }}"
                 data-axis-end-sec="{{ $trackAxis['end_sec'] ?? (22 * 3600) }}"
                 data-axis-start-ts="{{ $trackAxis['start_ts'] ?? 0 }}"
                 data-axis-end-ts="{{ $trackAxis['end_ts'] ?? 0 }}"
                 data-shift-left="{{ $fitShift['left_pct'] ?? '' }}"
                 data-shift-width="{{ $fitShift['width_pct'] ?? '' }}">
                <div class="sa-gantt-scroll-pad" id="sa-board-tl-scroll-pad">
                    <div class="sa-board-tl-canvas" id="sa-board-tl-canvas">
                        <div class="sa-gantt-gridlines sa-board-tl-gridlines" id="sa-board-tl-gridlines" aria-hidden="true"></div>
                        <div class="sa-zoom-select-box" id="sa-board-zoom-select-box" aria-hidden="true"><span></span></div>
                        <div class="sa-gantt-crosshair" id="sa-board-tl-crosshair" aria-hidden="true"><span></span></div>

                        <div id="sa-board-tl-rows">
                            @forelse($trackRows as $trackRow)
                                @php
                                    $brackets = $trackRow['shift_brackets'] ?? [];
                                @endphp
                                <div class="sa-board-tl-row">
                                    <div class="sa-board-tl-tracks" data-timeline-url="{{ $trackRow['timeline_url'] }}">
                                        @if(!empty($trackAxis['now_pct']))
                                            <div class="sa-board-tl-now" style="left:{{ $trackAxis['now_pct'] }}%" title="Now {{ $trackAxis['now_label'] ?? '' }}"></div>
                                        @endif
                                        @foreach($brackets as $brk)
                                            <div class="sa-board-tl-shift" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%" title="{{ $brk['label'] }}"></div>
                                        @endforeach
                                        <div class="sa-board-tl-presence-wrap{{ $brackets ? ' has-shifts' : '' }}">
                                            @foreach($brackets as $brk)
                                                <div class="sa-shift-bracket" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%">
                                                    <span>{{ $brk['label'] }}</span>
                                                </div>
                                            @endforeach
                                            <div class="sa-gantt-bar sa-board-tl-presence">
                                                @foreach(($trackRow['segments'] ?? []) as $seg)
                                                    <div class="sa-seg {{ $seg['css'] }}"
                                                         style="width:{{ $seg['width_pct'] }}%"
                                                         data-width-pct="{{ $seg['width_pct'] }}"
                                                         data-label-default="{{ $seg['short_text'] }}"
                                                         data-label-short="{{ $seg['zoom_label_short'] ?? $seg['short_text'] }}"
                                                         data-label-full="{{ $seg['zoom_label_full'] ?? $seg['short_text'] }}"
                                                         data-info="{{ $seg['info_html'] }}">{{ $seg['short_text'] }}</div>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="sa-board-tl-eng-wrap{{ $brackets ? ' has-shifts' : '' }}">
                                            @foreach($brackets as $brk)
                                                <div class="sa-shift-bracket" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%">
                                                    <span>{{ $brk['label'] }}</span>
                                                </div>
                                            @endforeach
                                            <div class="sa-eng-bar sa-board-tl-eng">
                                                @foreach($brackets as $brk)
                                                    <div class="sa-shift-bar-hl" style="left:{{ $brk['left_pct'] }}%;width:{{ $brk['width_pct'] }}%" aria-hidden="true"></div>
                                                @endforeach
                                                @foreach(($trackRow['engagement_slots'] ?? []) as $slot)
                                                    <div class="sa-eng-slot {{ $slot['css'] }}"
                                                         style="width:{{ $slot['width_pct'] }}%"
                                                         data-width-pct="{{ $slot['width_pct'] }}"
                                                         data-short-label="{{ $slot['short_text'] }}"
                                                         data-zoom-label="{{ $slot['zoom_label'] ?? $slot['short_text'] }}"
                                                         data-info="{{ $slot['info_html'] }}">{{ $slot['short_text'] }}</div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="sa-feed-empty">No active staff found.</div>
                            @endforelse
                        </div>

                        <div class="sa-gantt-axis is-fallback" id="sa-board-tl-axis">
                            @foreach($trackTicks as $tick)
                                <span>{{ $tick }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="sa-detail-banner" id="sa-board-tl-detail">
            <div id="sa-board-tl-detail-body">Hover a Presence or Work Engagement block to inspect that window.</div>
            <div class="sa-detail-actions">
                <a href="#" class="sa-btn-xs" id="sa-board-tl-open" hidden>Open Timeline</a>
            </div>
        </div>
    </div>
</div>
