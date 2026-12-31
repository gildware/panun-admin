@php
    $dueDate = $defaultDue->format('Y-m-d');
    $dueTime = $defaultDue->format('H:i');
    $waiting = $ai['waiting_on'] ?? $p->waiting_on ?? 'staff';
    $timeSlots = [];
    for ($h = 8; $h <= 21; $h++) {
        foreach ([0, 30] as $m) {
            $timeSlots[] = sprintf('%02d:%02d', $h, $m);
        }
    }
    if (! in_array($dueTime, $timeSlots, true)) {
        $timeSlots[] = $dueTime;
        sort($timeSlots);
    }
@endphp
<form class="lp-form" id="lp-next" data-lp-form="next" action="{{ route('admin.lead.progress.next-step', $lead->id) }}">
    <div class="lp-kicker mb-2">Follow-up reminder</div>
    <div class="lp-grid lp-grid--2">
        <div>
            <label class="form-label">Next step</label>
            <select name="next_action" class="form-select js-select" required data-lp-next-action data-dropdown-parent="#lead-progress">
                @foreach($C::NEXT_ACTIONS as $k => $v)
                    <option value="{{ $k }}" @selected($k === $defaultAction)>{{ $v }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label">When?</label>
            <input type="hidden" name="due_at" value="{{ $defaultDue->format('Y-m-d\TH:i') }}" data-lp-due>
            <div class="lp-when">
                <label class="lp-date">
                    <input type="date" value="{{ $dueDate }}" min="{{ now()->format('Y-m-d') }}" required data-lp-due-date>
                    <span data-lp-due-date-label>{{ \Carbon\Carbon::parse($dueDate)->format('d M Y') }}</span>
                    <i class="material-icons">event</i>
                </label>
                <select class="form-select js-select" required data-lp-due-time data-dropdown-parent="#lead-progress">
                    @foreach($timeSlots as $slot)
                        <option value="{{ $slot }}" @selected($slot === $dueTime)>{{ \Carbon\Carbon::createFromFormat('H:i', $slot)->format('h:i A') }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="lp-presets" role="group" aria-label="Quick times">
        <button type="button" class="lp-pill" data-lp-preset="2h">In 2 hours</button>
        <button type="button" class="lp-pill" data-lp-preset="tomorrow_11">Tomorrow 11 AM</button>
        <button type="button" class="lp-pill" data-lp-preset="tomorrow_16">Tomorrow 4 PM</button>
    </div>
    <div class="lp-field">
        <div class="form-label">Waiting on</div>
        <div class="lp-pills">
            @foreach($C::WAITING_ON as $k => $v)
                <label class="lp-pill"><input type="radio" name="waiting_on" value="{{ $k }}" @checked($k === $waiting)> <span>{{ $v }}</span></label>
            @endforeach
        </div>
    </div>
    <div class="lp-field">
        <label class="form-label">Note</label>
        <input name="note" class="form-control" maxlength="500" placeholder="Optional, unless next step is Other">
    </div>
    <div class="lp-actions">
        <span class="lp-sub me-auto">A call wrap-up already saves this. Change it here only if needed.</span>
        <button class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">event</span>Save next step</button>
    </div>
</form>
