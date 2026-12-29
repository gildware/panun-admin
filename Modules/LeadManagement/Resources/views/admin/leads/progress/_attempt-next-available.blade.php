@php
    $currentResponse = $currentResponse ?? '';
    $nextMeta = $C::providerNextAvailable($currentResponse);
    $nextAt = $nextAvailableAt ?? '';
    $nextDate = $nextAt !== '' ? substr($nextAt, 0, 10) : '';
    $nextTime = strlen($nextAt) >= 16 ? substr($nextAt, 11, 5) : '';
    $nextDateLabel = $nextDate !== '' ? \Carbon\Carbon::parse($nextDate)->format('j M Y') : 'Pick a date';
    $nextDropdownParent = $nextDropdownParent ?? '#lead-progress';
    $timeSlots = [];
    for ($h = 8; $h <= 21; $h++) {
        foreach ([0, 30] as $m) {
            $timeSlots[] = sprintf('%02d:%02d', $h, $m);
        }
    }
    if ($nextTime !== '' && ! in_array($nextTime, $timeSlots, true)) {
        $timeSlots[] = $nextTime;
        sort($timeSlots);
    }
@endphp
<div class="lp-field {{ $nextMeta ? '' : 'd-none' }}" data-lp-next-available>
    <label class="form-label" data-lp-next-available-label>{{ $nextMeta['label'] ?? 'Next available time' }}</label>
    <input type="hidden" name="next_available_at" data-lp-next-available-input value="{{ $nextAt }}" @disabled(! $nextMeta)>
    <div class="lp-when">
        <label class="lp-date">
            <input type="date" value="{{ $nextDate }}" data-lp-next-available-date @disabled(! $nextMeta) @required(! empty($nextMeta['required']))>
            <span data-lp-next-available-date-label>{{ $nextDateLabel }}</span>
            <i class="material-icons">event</i>
        </label>
        <select class="form-select js-select" data-lp-next-available-time data-dropdown-parent="{{ $nextDropdownParent }}" data-placeholder="Time" @disabled(! $nextMeta) @required(! empty($nextMeta['required']))>
            <option value="">Time</option>
            @foreach($timeSlots as $slot)
                <option value="{{ $slot }}" @selected($slot === $nextTime)>{{ \Carbon\Carbon::createFromFormat('H:i', $slot)->format('h:i A') }}</option>
            @endforeach
        </select>
    </div>
</div>
