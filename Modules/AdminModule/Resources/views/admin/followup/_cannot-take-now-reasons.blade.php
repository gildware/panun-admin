@php
    $target = $target ?? '';
    $groupId = $groupId ?? ('cannot-take-now-reasons-'.$target);
    $visible = (bool) ($visible ?? false);
    $dropdownParent = $dropdownParent ?? '';
    $selectId = 'cannot-take-now-select-'.$target;
@endphp
@once
    <style>
        .cannot-take-now { margin: 0 0 .55rem; }
        .cannot-take-now[hidden] { display: none !important; }
        .cannot-take-now .select2-container { width: 100% !important; }
        .cannot-take-now .select2-container .select2-selection--single {
            min-height: 38px;
            border-radius: 8px;
        }
        .modal-body.cannot-take-now-room {
            padding-bottom: 16rem;
        }
        .select2-container--open .select2-dropdown .select2-search--dropdown {
            display: block !important;
        }
        .select2-container--open .select2-dropdown .select2-search__field {
            display: block;
            width: 100%;
            min-height: 35px;
        }
    </style>
@endonce
<div class="cannot-take-now" id="{{ $groupId }}" data-cannot-take-now data-target="{{ $target }}" @if(!$visible) hidden @endif>
    <select id="{{ $selectId }}"
            class="form-control js-select js-select-manual"
            data-cannot-take-select
            data-placeholder="{{ translate('Pick_why_you_cannot_take_this_follow_up_now') }}"
            @if($dropdownParent !== '') data-dropdown-parent="{{ $dropdownParent }}" @endif
            aria-label="{{ translate('Why_I_cannot_take_this_now') }}">
        <option value=""></option>
        @foreach(\Modules\AdminModule\Support\FollowupCannotTakeNowCatalog::reasons() as $key => $label)
            <option value="{{ $key }}" data-cannot-take-text="{{ $key === \Modules\AdminModule\Support\FollowupCannotTakeNowCatalog::OTHER ? '' : $label }}">{{ $label }}</option>
        @endforeach
    </select>
</div>
