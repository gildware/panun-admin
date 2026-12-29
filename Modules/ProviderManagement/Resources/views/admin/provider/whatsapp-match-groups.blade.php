@extends('adminmodule::layouts.master')

@section('title', translate('Manage_Data'))

@push('css_or_js')
    <style>
        .wg-page-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .75rem 1rem;
            margin-bottom: 1rem;
        }
        .wg-page-header h4 {
            margin: 0 0 .2rem;
            font-size: 1.2rem;
            font-weight: 650;
        }
        .wg-page-header p {
            margin: 0;
            color: #667085;
            font-size: .875rem;
        }
        .wg-header-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .5rem;
            margin-left: auto;
        }
        .wg-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: .65rem 1rem;
            align-items: center;
            justify-content: space-between;
            margin-bottom: .85rem;
            padding: .7rem .85rem;
            background: #fff;
            border: 1px solid #e4e7ec;
            border-radius: .55rem;
        }
        .wg-toolbar input[type="search"] {
            flex: 1 1 14rem;
            min-width: 12rem;
            max-width: 22rem;
            height: 2.25rem;
            border: 1px solid #d0d5dd;
            border-radius: .45rem;
            padding: 0 .75rem;
            font-size: .875rem;
        }
        .wg-toolbar .btn {
            white-space: nowrap;
            margin-left: auto;
        }
        .wg-toolbar input[type="search"]:focus {
            outline: none;
            border-color: #0f766e;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, .12);
        }
        .wg-table-wrap {
            overflow: auto;
            border: 1px solid #e4e7ec;
            border-radius: .65rem;
            background: #fff;
            box-shadow: 0 1px 2px rgba(16, 24, 40, .04);
        }
        .wg-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: .84rem;
            margin: 0;
        }
        .wg-table th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: #1d2939;
            color: #fff;
            text-align: left;
            padding: .7rem .75rem;
            white-space: nowrap;
            font-weight: 600;
            font-size: .78rem;
        }
        .wg-table td {
            padding: .7rem .75rem;
            border-bottom: 1px solid #f2f4f7;
            vertical-align: middle;
            line-height: 1.35;
        }
        .wg-table tbody tr:hover td {
            background: #f8fafc;
        }
        .wg-table tbody tr.is-focus td {
            background: #f0fdf9;
        }
        .wg-group-name {
            font-weight: 650;
            color: #101828;
        }
        .wg-color-swatch {
            display: inline-block;
            width: .85rem;
            height: .85rem;
            border-radius: 999px;
            margin-right: .45rem;
            border: 1px solid rgba(16, 24, 40, .14);
            vertical-align: -0.1rem;
        }
        #wg-table tbody tr[data-color] td {
            background-color: var(--wg-row-bg);
        }
        .wg-count {
            font-variant-numeric: tabular-nums;
            font-weight: 650;
            color: #0f766e;
        }
        .wg-preview {
            color: #667085;
            font-size: .8rem;
            max-width: 32rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .wg-actions {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
            justify-content: flex-end;
            white-space: nowrap;
        }
        .wg-actions .btn {
            font-size: .8rem;
            padding: .28rem .7rem;
        }
        .wg-actions form {
            margin: 0;
            display: inline;
        }
        .wg-empty {
            text-align: center;
            color: #667085;
            padding: 2rem 1rem;
        }
        .wg-note {
            margin-top: .85rem;
            color: #667085;
            font-size: .8rem;
        }
        #wgGroupModal .modal-dialog {
            max-width: min(84rem, 96vw);
        }
        #wgGroupModal .modal-dialog.modal-dialog-scrollable {
            height: auto;
            max-height: calc(100vh - 2rem);
        }
        #wgGroupModal .modal-dialog-scrollable .modal-content {
            max-height: calc(100vh - 2rem);
            overflow: hidden;
        }
        #wgGroupModal .modal-content > form {
            display: flex;
            flex-direction: column;
            min-height: 0;
            max-height: calc(100vh - 2rem);
            overflow: hidden;
        }
        #wgGroupModal .modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
        }
        #wgGroupModal .modal-header {
            border-bottom: 1px solid #f2f4f7;
        }
        #wgGroupModal .modal-title {
            font-size: 1.05rem;
            font-weight: 650;
        }
        #wgGroupModal label {
            display: block;
            font-size: .8rem;
            font-weight: 600;
            color: #344054;
            margin-bottom: .3rem;
        }
        #wgGroupModal .form-control {
            border: 1px solid #d0d5dd;
            border-radius: .5rem;
            padding: .55rem .75rem;
            font-size: .875rem;
        }
        #wgGroupModal .form-control:focus {
            border-color: #0f766e;
            box-shadow: 0 0 0 3px rgba(15, 118, 110, .12);
        }
        #wgGroupModal .form-hint {
            margin: .35rem 0 0;
            color: #667085;
            font-size: .78rem;
        }
        #wgGroupModal .modal-footer {
            border-top: 1px solid #f2f4f7;
        }
        .wg-contacts-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            margin-bottom: .55rem;
        }
        .wg-contacts-head label {
            margin: 0;
        }
        .wg-contacts-table {
            --wg-cols: 1.75rem minmax(7.5rem, 9.5rem) minmax(9rem, 1.35fr) minmax(0, .95fr) minmax(0, .75fr) minmax(0, .95fr) 1.9rem;
            border: 1px solid #e4e7ec;
            border-radius: .55rem;
            overflow: hidden;
            background: #fff;
        }
        .wg-contacts-thead,
        .wg-contact-row {
            display: grid;
            grid-template-columns: var(--wg-cols);
            gap: .5rem;
            align-items: center;
            padding: .35rem .6rem;
        }
        .wg-contacts-thead {
            background: #f2f4f7;
            border-bottom: 1px solid #e4e7ec;
            font-size: .7rem;
            font-weight: 650;
            color: #475467;
            text-transform: uppercase;
            letter-spacing: .02em;
        }
        .wg-contacts-thead .wg-required {
            color: #d92d20;
        }
        .wg-contacts-list {
            counter-reset: wgrow;
        }
        .wg-contact-row {
            counter-increment: wgrow;
            border-bottom: 1px solid #f2f4f7;
        }
        .wg-contact-row:last-child {
            border-bottom: 0;
        }
        .wg-contact-row:hover {
            background: #fcfcfd;
        }
        .wg-contact-row > * {
            min-width: 0;
        }
        .wg-cell-idx {
            color: #98a2b3;
            font-size: .75rem;
            font-variant-numeric: tabular-nums;
            text-align: right;
        }
        .wg-cell-idx::before {
            content: counter(wgrow);
        }
        #wgGroupModal .wg-contact-row .form-control {
            padding: .32rem .55rem;
            font-size: .84rem;
            border-radius: .4rem;
        }
        .wg-name-link {
            display: block;
            padding: .32rem 0;
            font-size: .86rem;
            font-weight: 650;
            color: var(--wg-text, #05603a);
            text-decoration: none;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .wg-name-link[href]:hover {
            text-decoration: underline;
            color: var(--wg-text, #05603a);
        }
        .wg-name-link[href]::after {
            content: " \2197";
            font-size: .72rem;
            opacity: .7;
        }
        .wg-remove-contact {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.6rem;
            height: 1.6rem;
            padding: 0;
            border: 1.5px solid #d92d20;
            border-radius: 50%;
            background: #fff;
            color: #d92d20;
            font-size: 1.05rem;
            font-weight: 600;
            line-height: 1;
        }
        .wg-remove-contact:hover,
        .wg-remove-contact:focus-visible {
            color: #fff;
            background: #d92d20;
            border-color: #d92d20;
        }
        .wg-cell-district,
        .wg-cell-zones {
            font-size: .78rem;
            color: #344054;
            line-height: 1.35;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            word-break: break-word;
        }
        .wg-cell-district:empty::before,
        .wg-cell-zones:empty::before {
            content: "—";
            color: #98a2b3;
        }
        .wg-match-list {
            display: flex;
            flex-wrap: wrap;
            gap: .25rem;
        }
        .wg-match-list:empty {
            display: none;
        }
        .wg-match {
            --wg-bg: #ecfdf3;
            --wg-border: #a6f4c5;
            --wg-text: #05603a;
            display: inline-flex;
            align-items: center;
            gap: .25rem;
            max-width: 100%;
            padding: .12rem .5rem;
            border: 1px solid var(--wg-border);
            border-left-width: 3px;
            border-radius: 999px;
            background: var(--wg-bg);
            color: var(--wg-text);
            font-size: .72rem;
            font-weight: 600;
            line-height: 1.4;
            text-decoration: none;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        a.wg-match:hover {
            color: var(--wg-text);
            filter: brightness(.96);
            text-decoration: none;
        }
        .wg-match .wg-match-extra {
            font-weight: 500;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .wg-match--active { --wg-bg: #ecfdf3; --wg-border: #12b76a; --wg-text: #05603a; }
        .wg-match--off { --wg-bg: #f2f4f7; --wg-border: #98a2b3; --wg-text: #344054; }
        .wg-match--blacklisted { --wg-bg: #fef3f2; --wg-border: #b42318; --wg-text: #912018; }
        .wg-match--onboarding { --wg-bg: #eff8ff; --wg-border: #2e90fa; --wg-text: #175cd3; }
        .wg-match--denied { --wg-bg: #fff6ed; --wg-border: #f79009; --wg-text: #b54708; }
        .wg-match--lead { --wg-bg: #f4f3ff; --wg-border: #7a5af8; --wg-text: #5925dc; }
        .wg-match--none { --wg-bg: #fef3f2; --wg-border: #f04438; --wg-text: #b42318; }
        .wg-phone-suggest {
            position: fixed;
            z-index: 1070;
            min-width: 18rem;
            max-width: 26rem;
            max-height: 18rem;
            overflow-y: auto;
            padding: .25rem;
            background: #fff;
            border: 1px solid #d0d5dd;
            border-radius: .5rem;
            box-shadow: 0 10px 24px rgba(16, 24, 40, .14);
        }
        .wg-phone-suggest[hidden] {
            display: none;
        }
        .wg-phone-suggest__item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            width: 100%;
            padding: .4rem .55rem;
            border: 0;
            border-radius: .35rem;
            background: transparent;
            text-align: left;
            cursor: pointer;
        }
        .wg-phone-suggest__item:hover,
        .wg-phone-suggest__item.is-active {
            background: #f2f4f7;
        }
        .wg-phone-suggest__main {
            min-width: 0;
        }
        .wg-phone-suggest__name {
            display: block;
            font-size: .84rem;
            font-weight: 650;
            color: #101828;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .wg-phone-suggest__meta {
            display: block;
            font-size: .74rem;
            color: #667085;
            font-variant-numeric: tabular-nums;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .wg-phone-suggest__meta mark {
            padding: 0;
            background: #fef08a;
            color: inherit;
        }
        .wg-phone-suggest__empty {
            padding: .5rem .6rem;
            font-size: .78rem;
            color: #667085;
        }
        .wg-row-note {
            grid-column: 2 / -1;
            font-size: .73rem;
            font-weight: 600;
            color: #d92d20;
            line-height: 1.3;
            margin-top: -.15rem;
        }
        .wg-row-note:empty {
            display: none;
        }
        .wg-legend {
            display: flex;
            flex-wrap: wrap;
            gap: .35rem .75rem;
            margin-top: .45rem;
            font-size: .72rem;
            color: #475467;
        }
        .wg-legend span {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
        }
        .wg-legend i {
            display: inline-block;
            width: .7rem;
            height: .7rem;
            border-radius: .2rem;
            background: var(--wg-bg);
            border: 1px solid var(--wg-border);
            border-left-width: 3px;
        }
        .wg-lookup-status {
            display: block;
            font-size: .72rem;
            color: #667085;
        }
        .wg-match-list:not(:empty) + .wg-lookup-status {
            margin-top: .2rem;
        }
        .wg-lookup-status:empty {
            display: none;
        }
        .wg-lookup-status.is-warning {
            color: #d92d20;
            font-weight: 600;
            line-height: 1.3;
        }
        .wg-contact-row.wg-no-provider,
        .wg-contact-row.wg-no-provider:hover {
            background: #fef3f2;
            box-shadow: inset 3px 0 0 #f04438;
        }
        .wg-contact-row.wg-no-provider .wg-name-input {
            border-color: #fda29b;
        }
        .wg-contacts-empty {
            color: #667085;
            font-size: .82rem;
            padding: .65rem .2rem;
        }
        @media (max-width: 767.98px) {
            .wg-contacts-thead {
                display: none;
            }
            .wg-contact-row {
                grid-template-columns: 1.5rem minmax(0, 1fr) 2.1rem;
                padding: .55rem .5rem;
            }
            .wg-contact-row > .wg-cell-name,
            .wg-contact-row > .wg-cell-found,
            .wg-contact-row > .wg-cell-district,
            .wg-contact-row > .wg-cell-zones,
            .wg-contact-row > .wg-row-note {
                grid-column: 2 / 3;
            }
            .wg-contact-row > .wg-cell-district:empty,
            .wg-contact-row > .wg-cell-zones:empty {
                display: none;
            }
            .wg-contact-row > .wg-cell-district::before {
                content: attr(data-label) ": ";
                color: #667085;
            }
            .wg-contact-row > .wg-cell-zones::before {
                content: attr(data-label) ": ";
                color: #667085;
            }
            .wg-contact-row > .wg-cell-remove {
                grid-column: 3;
                grid-row: 1;
            }
        }
    </style>
@endpush

@section('content')
    @php
        $focus = (string) request()->query('focus', '');
        $openModal = (string) session('open_group_modal', '');
        if ($openModal === '' && old('group_name') !== null) {
            $openModal = old('original_name') ? 'edit' : 'create';
        }
        $oldContacts = old('contacts');
        if (!is_array($oldContacts)) {
            $oldContacts = null;
        }
    @endphp

    <div class="main-content">
        <div class="container-fluid">
            <div class="wg-page-header">
                <div>
                    <h4>{{ translate('Manage_Data') }}</h4>
                    <p>{{ translate('Add_edit_or_remove_WhatsApp_group_names_and_phone_numbers') }}</p>
                </div>
                @include('providermanagement::admin.provider.partials._whatsapp-match-nav', ['active' => 'groups'])
            </div>

            <div class="wg-toolbar">
                <input type="search" id="wg-q" placeholder="{{ translate('Search_group_or_phone') }}">
                <button type="button" class="btn btn--primary" id="wg-add-btn">
                    {{ translate('Add_WhatsApp_group') }}
                </button>
            </div>

            <div class="wg-table-wrap">
                <table class="wg-table" id="wg-table">
                    <thead>
                        <tr>
                            <th style="width: 2.5rem;">#</th>
                            <th>{{ translate('WhatsApp_group_name') }}</th>
                            <th>{{ translate('Contacts') }}</th>
                            <th>{{ translate('Preview') }}</th>
                            <th style="text-align: right;">{{ translate('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($groups as $groupName => $contacts)
                            @php
                                $previewParts = [];
                                foreach (array_slice($contacts, 0, 4) as $contact) {
                                    $label = trim(($contact['name'] ?? '') !== ''
                                        ? ($contact['name'].' ('.$contact['phone'].')')
                                        : ($contact['phone'] ?? ''));
                                    if ($label !== '') {
                                        $previewParts[] = $label;
                                    }
                                }
                                $preview = implode(', ', $previewParts);
                                if (count($contacts) > 4) {
                                    $preview .= '…';
                                }
                                $searchBits = [$groupName];
                                foreach ($contacts as $contact) {
                                    $searchBits[] = $contact['phone'] ?? '';
                                    $searchBits[] = $contact['name'] ?? '';
                                }
                                $groupColor = $colors[$groupName] ?? '#F2F4F7';
                            @endphp
                            <tr
                                class="{{ $focus === $groupName ? 'is-focus' : '' }}"
                                data-group="{{ $groupName }}"
                                data-contacts='@json($contacts)'
                                data-search="{{ strtolower(implode(' ', $searchBits)) }}"
                                data-color="{{ $groupColor }}"
                                style="--wg-row-bg: {{ $groupColor }};"
                                id="group-{{ md5($groupName) }}"
                            >
                                <td>{{ $loop->iteration }}</td>
                                <td class="wg-group-name">
                                    <span class="wg-color-swatch" style="background: {{ $groupColor }};" title="{{ $groupColor }}"></span>{{ $groupName }}
                                </td>
                                <td><span class="wg-count">{{ count($contacts) }}</span></td>
                                <td><div class="wg-preview" title="{{ $preview }}">{{ $preview !== '' ? $preview : '—' }}</div></td>
                                <td>
                                    <div class="wg-actions">
                                        <button
                                            type="button"
                                            class="btn btn-outline-primary wg-edit-btn"
                                            data-group="{{ $groupName }}"
                                        >
                                            {{ translate('Edit') }}
                                        </button>
                                        <form
                                            method="POST"
                                            action="{{ route('admin.provider.whatsapp-match.groups.destroy') }}"
                                            data-confirm-message="{{ translate('Confirm_delete_WhatsApp_group') }}"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="group_name" value="{{ $groupName }}">
                                            <button type="submit" class="btn btn-outline-danger">{{ translate('Delete') }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="wg-empty">
                                    {{ translate('No_WhatsApp_provider_numbers_configured') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="wg-note">
                {{ translate('Phone_match_uses_last_10_digits') }}.
                {{ translate('Contact_name_is_required_and_auto_filled_from_provider_profile') }}.
            </p>
        </div>
    </div>

    <div class="modal fade" id="wgGroupModal" tabindex="-1" aria-labelledby="wgGroupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form method="POST" id="wg-group-form" action="{{ route('admin.provider.whatsapp-match.groups.store') }}">
                    @csrf
                    <input type="hidden" name="original_name" id="wg-original-name" value="{{ old('original_name') }}">

                    <div class="modal-header">
                        <h5 class="modal-title" id="wgGroupModalLabel">{{ translate('Add_WhatsApp_group') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="wg-group-name">{{ translate('WhatsApp_group_name') }}</label>
                            <input
                                type="text"
                                class="form-control"
                                id="wg-group-name"
                                name="group_name"
                                value="{{ old('group_name') }}"
                                placeholder="{{ translate('Enter_WhatsApp_group_name') }}"
                                required
                                maxlength="120"
                            >
                        </div>

                        <div class="wg-contacts-head">
                            <label>{{ translate('Contacts') }}</label>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="wg-add-contact">
                                {{ translate('Add_contact') }}
                            </button>
                        </div>
                        <div class="wg-contacts-table">
                            <div class="wg-contacts-thead" aria-hidden="true">
                                <span>#</span>
                                <span>{{ translate('Phone_number') }} <span class="wg-required">*</span></span>
                                <span>{{ translate('Name') }} <span class="wg-required">*</span></span>
                                <span>{{ translate('Found_in') }}</span>
                                <span>{{ translate('District') }}</span>
                                <span>{{ translate('Zones') }}</span>
                                <span></span>
                            </div>
                            <div id="wg-contacts-list" class="wg-contacts-list" aria-live="polite"></div>
                        </div>
                        <p class="form-hint">{{ translate('Enter_phone_first_provider_name_fills_automatically_otherwise_type_a_name') }}</p>
                        <div class="wg-legend">
                            <span class="wg-match--active"><i></i>{{ translate('Active_provider') }}</span>
                            <span class="wg-match--off"><i></i>{{ translate('Provider_off_or_suspended') }}</span>
                            <span class="wg-match--blacklisted"><i></i>{{ translate('Blacklisted_provider') }}</span>
                            <span class="wg-match--onboarding"><i></i>{{ translate('Onboarding') }}</span>
                            <span class="wg-match--denied"><i></i>{{ translate('Onboarding_denied') }}</span>
                            <span class="wg-match--lead"><i></i>{{ translate('Lead') }}</span>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                        <button type="submit" class="btn btn--primary" id="wg-group-submit">
                            {{ translate('Save_WhatsApp_group') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('script')
    <script>
        (function () {
            const storeUrl = @json(route('admin.provider.whatsapp-match.groups.store'));
            const updateUrl = @json(route('admin.provider.whatsapp-match.groups.update'));
            const providerLookupUrl = @json(route('admin.provider.whatsapp-match.groups.provider-lookup'));
            const providerSearchUrl = @json(route('admin.provider.whatsapp-match.groups.provider-search'));
            const labels = {
                addTitle: @json(translate('Add_WhatsApp_group')),
                editTitle: @json(translate('Edit_WhatsApp_group')),
                save: @json(translate('Save_WhatsApp_group')),
                name: @json(translate('Name')),
                enterName: @json(translate('Enter_contact_name')),
                checking: @json(translate('Checking_provider')),
                noMatch: @json(translate('No_match')),
                notProvider: @json(translate('No_provider_has_this_number_as_primary_or_other_phone_are_you_sure_you_want_to_add_it')),
                confirmUnmatched: @json(translate('These_numbers_are_not_linked_to_any_provider_as_primary_or_other_phone_add_them_anyway')),
                openProfile: @json(translate('Open_in_new_tab')),
                noName: @json(translate('No_name_on_record')),
                phone: @json(translate('Phone_number')),
                remove: @json(translate('Remove')),
                cancel: @json(translate('Cancel')),
                district: @json(translate('District')),
                zones: @json(translate('Zones')),
                more: @json(translate('more')),
                searching: @json(translate('Searching')),
                noProvidersFound: @json(translate('No_providers_found')),
                phonePlaceholder: @json(translate('Search_provider_or_type_number')),
                areYouSure: @json(translate('are_you_sure') . '?'),
                confirmRemove: @json(translate('Remove_this_contact_from_the_WhatsApp_group')),
                empty: @json(translate('No_contacts_yet_add_one_below')),
                needPhone: @json(translate('Each_contact_needs_a_phone_number')),
            };

            const modalEl = document.getElementById('wgGroupModal');
            const form = document.getElementById('wg-group-form');
            const titleEl = document.getElementById('wgGroupModalLabel');
            const nameInput = document.getElementById('wg-group-name');
            const originalInput = document.getElementById('wg-original-name');
            const contactsList = document.getElementById('wg-contacts-list');
            const addContactBtn = document.getElementById('wg-add-contact');
            const search = document.getElementById('wg-q');
            const rows = [...document.querySelectorAll('#wg-table tbody tr[data-group]')];
            const openMode = @json($openModal);
            const focusName = @json($focus);
            const oldContacts = @json($oldContacts);

            if (!modalEl || !form || !contactsList || typeof bootstrap === 'undefined') return;

            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            let contactIndex = 0;

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function confirmRemoveContact(row) {
                const phone = (row.querySelector('input[name$="[phone]"]')?.value || '').trim();
                const name = (row.querySelector('.wg-name-input')?.value || '').trim()
                    || (row.querySelector('.wg-name-link')?.textContent || '').trim();
                const detail = [name, phone].filter(Boolean).join(' · ');
                const text = labels.confirmRemove + (detail ? '\n\n' + detail : '');

                if (typeof Swal === 'undefined') {
                    return typeof window.adminConfirm === 'function'
                        ? window.adminConfirm(text, { danger: true })
                        : Promise.resolve(false);
                }
                return Swal.fire({
                    title: labels.areYouSure,
                    html: '<div>' + escapeHtml(labels.confirmRemove) + '</div>'
                        + (detail ? '<div class="mt-2 fw-semibold">' + escapeHtml(detail) + '</div>' : ''),
                    type: 'warning',
                    icon: 'warning',
                    showCancelButton: true,
                    cancelButtonColor: 'var(--bs-secondary)',
                    confirmButtonColor: 'var(--bs-danger)',
                    cancelButtonText: labels.cancel,
                    confirmButtonText: labels.remove,
                    reverseButtons: true,
                    focusCancel: true
                }).then(result => !!(result && (result.value || result.isConfirmed)));
            }

            function syncEmptyState() {
                const hasRows = contactsList.querySelectorAll('.wg-contact-row').length > 0;
                let empty = contactsList.querySelector('.wg-contacts-empty');
                if (hasRows) {
                    empty?.remove();
                    return;
                }
                if (!empty) {
                    empty = document.createElement('div');
                    empty.className = 'wg-contacts-empty';
                    empty.textContent = labels.empty;
                    contactsList.appendChild(empty);
                }
            }

            function addContactRow(contact = {}) {
                contactsList.querySelector('.wg-contacts-empty')?.remove();
                const index = contactIndex++;
                const row = document.createElement('div');
                row.className = 'wg-contact-row';
                row.dataset.contactRow = '1';
                row.innerHTML = `
                    <div class="wg-cell-idx" aria-hidden="true"></div>
                    <div class="wg-cell-phone">
                        <label class="visually-hidden" for="wg-contact-phone-${index}">${escapeHtml(labels.phone)}</label>
                        <input
                            type="text"
                            class="form-control"
                            id="wg-contact-phone-${index}"
                            name="contacts[${index}][phone]"
                            value="${escapeHtml(contact.phone || '')}"
                            required
                            maxlength="32"
                            placeholder="${escapeHtml(labels.phonePlaceholder)}"
                            autocomplete="off"
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded="false"
                        >
                    </div>
                    <div class="wg-cell-name">
                        <label class="visually-hidden" for="wg-contact-name-${index}">${escapeHtml(labels.name)}</label>
                        <input
                            type="text"
                            class="form-control wg-name-input"
                            id="wg-contact-name-${index}"
                            name="contacts[${index}][name]"
                            value="${escapeHtml(contact.name || '')}"
                            required
                            maxlength="120"
                            placeholder="${escapeHtml(labels.enterName)}"
                            autocomplete="off"
                        >
                        <a class="wg-name-link d-none" target="_blank" rel="noopener" title="${escapeHtml(labels.openProfile)}"></a>
                    </div>
                    <div class="wg-cell-found">
                        <div class="wg-match-list"></div>
                        <small class="wg-lookup-status"></small>
                    </div>
                    <div class="wg-cell-district" data-label="${escapeHtml(labels.district)}"></div>
                    <div class="wg-cell-zones" data-label="${escapeHtml(labels.zones)}"></div>
                    <div class="wg-cell-remove">
                        <button type="button" class="wg-remove-contact" title="${escapeHtml(labels.remove)}" aria-label="${escapeHtml(labels.remove)}">&times;</button>
                    </div>
                    <small class="wg-row-note"></small>
                `;
                row.querySelector('.wg-remove-contact')?.addEventListener('click', () => {
                    const removeRow = () => {
                        row.remove();
                        syncEmptyState();
                    };
                    const hasData = [...row.querySelectorAll('input')].some(input => (input.value || '').trim() !== '');
                    if (!hasData) {
                        removeRow();
                        return;
                    }
                    confirmRemoveContact(row).then(confirmed => {
                        if (confirmed) removeRow();
                    });
                });

                const phoneInput = row.querySelector('input[name$="[phone]"]');
                const nameInput = row.querySelector('.wg-name-input');
                row.dataset.manualName = contact.name || '';
                row.dataset.initialPhone = last10(contact.phone || '');
                row.dataset.lookupState = '';
                // Remember which number a typed/saved name belongs to, so it is dropped when the number changes.
                if (contact.name) {
                    row.dataset.nameFor = row.dataset.initialPhone;
                }
                nameInput.addEventListener('input', () => {
                    row.dataset.manualName = nameInput.value;
                    row.dataset.nameFor = last10(phoneInput.value);
                });

                phoneSuggest.attach(phoneInput);

                let debounce = null;
                phoneInput.addEventListener('input', () => {
                    clearTimeout(debounce);
                    const phone = last10(phoneInput.value);
                    if (!phone) {
                        applyMatches(row, [], '');
                        return;
                    }
                    row.dataset.lookupState = 'checking';
                    row.classList.remove('wg-no-provider');
                    setLookupStatus(row, labels.checking);
                    setRowNote(row, '');
                    debounce = setTimeout(() => resolveRow(row), 400);
                });

                contactsList.appendChild(row);
                return row;
            }

            // Shared provider search dropdown for the phone inputs.
            const phoneSuggest = (() => {
                modalEl.querySelectorAll('.wg-phone-suggest').forEach(el => el.remove());
                const box = document.createElement('div');
                box.className = 'wg-phone-suggest';
                box.setAttribute('role', 'listbox');
                box.hidden = true;
                modalEl.appendChild(box);

                let input = null;
                let items = [];
                let active = -1;
                let timer = null;
                let requestId = 0;
                const cache = new Map();

                function position() {
                    if (!input) return;
                    const rect = input.getBoundingClientRect();
                    box.style.left = rect.left + 'px';
                    box.style.top = (rect.bottom + 4) + 'px';
                    box.style.minWidth = Math.max(rect.width, 288) + 'px';
                }

                function close() {
                    box.hidden = true;
                    items = [];
                    active = -1;
                    input?.setAttribute('aria-expanded', 'false');
                }

                function highlight(text, query) {
                    const safe = escapeHtml(text);
                    if (!query) return safe;
                    const idx = text.indexOf(query);
                    if (idx < 0) return safe;
                    return escapeHtml(text.slice(0, idx)) + '<mark>' + escapeHtml(query) + '</mark>' + escapeHtml(text.slice(idx + query.length));
                }

                function setActive(index) {
                    active = index;
                    [...box.querySelectorAll('.wg-phone-suggest__item')].forEach((el, i) => el.classList.toggle('is-active', i === index));
                    box.querySelectorAll('.wg-phone-suggest__item')[index]?.scrollIntoView({ block: 'nearest' });
                }

                function render(results, query, message = '') {
                    items = results;
                    active = -1;
                    const digits = query.replace(/\D+/g, '');
                    if (results.length === 0) {
                        box.innerHTML = `<div class="wg-phone-suggest__empty">${escapeHtml(message || labels.noProvidersFound)}</div>`;
                    } else {
                        box.innerHTML = results.map((p, i) => {
                            const place = (p.districts || []).join(', ');
                            return `
                                <button type="button" class="wg-phone-suggest__item" role="option" data-index="${i}">
                                    <span class="wg-phone-suggest__main">
                                        <span class="wg-phone-suggest__name">${escapeHtml(p.name || labels.noName)}</span>
                                        <span class="wg-phone-suggest__meta">${highlight(p.phone, digits)}${place ? ' · ' + escapeHtml(place) : ''}</span>
                                    </span>
                                    <span class="wg-match wg-match--${categoryOf(p)}">${escapeHtml(p.label || '')}</span>
                                </button>`;
                        }).join('');
                    }
                    position();
                    box.hidden = false;
                    input?.setAttribute('aria-expanded', 'true');
                }

                async function search(query) {
                    const id = ++requestId;
                    if (cache.has(query)) {
                        render(cache.get(query), query);
                        return;
                    }
                    render([], query, labels.searching);
                    try {
                        const response = await fetch(`${providerSearchUrl}?q=${encodeURIComponent(query)}`, {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!response.ok) throw new Error('search failed');
                        const data = await response.json();
                        const results = Array.isArray(data?.providers) ? data.providers : [];
                        cache.set(query, results);
                        if (id === requestId && input && input.value.trim() === query) {
                            render(results, query);
                        }
                    } catch (e) {
                        if (id === requestId) close();
                    }
                }

                function choose(index) {
                    const picked = items[index];
                    if (!picked || !input) return;
                    const target = input;
                    close();
                    target.value = picked.phone;
                    target.dispatchEvent(new Event('input', { bubbles: true }));
                    target.closest('.wg-contact-row')?.querySelector('.wg-name-input')?.blur();
                }

                function onInput(event) {
                    input = event.target;
                    clearTimeout(timer);
                    const query = input.value.trim();
                    const digits = query.replace(/\D+/g, '');
                    // A full number is handled by the exact lookup; only suggest while it is partial.
                    const isPartialNumber = digits.length >= 2 && digits.length < 10;
                    const isName = /\p{L}/u.test(query) && query.length >= 2;
                    if (!isPartialNumber && !isName) {
                        close();
                        return;
                    }
                    timer = setTimeout(() => search(query), 250);
                }

                function onKeydown(event) {
                    if (box.hidden) return;
                    const count = items.length;
                    if (event.key === 'ArrowDown' && count) {
                        event.preventDefault();
                        setActive((active + 1) % count);
                    } else if (event.key === 'ArrowUp' && count) {
                        event.preventDefault();
                        setActive((active - 1 + count) % count);
                    } else if (event.key === 'Enter') {
                        event.preventDefault();
                        if (active >= 0) choose(active);
                        else if (count === 1) choose(0);
                    } else if (event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }
                }

                // Pick on mousedown so the input blur does not close the list first.
                box.addEventListener('mousedown', (event) => {
                    const btn = event.target.closest('.wg-phone-suggest__item');
                    event.preventDefault();
                    if (btn) choose(Number(btn.dataset.index));
                });

                contactsList.addEventListener('scroll', () => { if (!box.hidden) position(); });
                window.addEventListener('resize', () => { if (!box.hidden) position(); });
                modalEl.addEventListener('hide.bs.modal', close);

                return {
                    attach(phoneInput) {
                        phoneInput.addEventListener('input', onInput);
                        phoneInput.addEventListener('keydown', onKeydown);
                        phoneInput.addEventListener('focus', () => { input = phoneInput; });
                        phoneInput.addEventListener('blur', () => setTimeout(() => {
                            if (input === phoneInput) close();
                        }, 120));
                    },
                };
            })();

            const matchCache = new Map();
            const matchCategories = ['active', 'off', 'blacklisted', 'onboarding', 'denied', 'lead'];

            function last10(value) {
                const digits = String(value || '').replace(/\D+/g, '');
                return digits.length >= 10 ? digits.slice(-10) : '';
            }

            function setLookupStatus(row, text, warning = false) {
                const status = row.querySelector('.wg-lookup-status');
                if (!status) return;
                status.textContent = text || '';
                status.classList.toggle('is-warning', !!warning && !!text);
            }

            function setRowNote(row, text) {
                const note = row.querySelector('.wg-row-note');
                if (note) note.textContent = text || '';
            }

            function categoryOf(match) {
                return matchCategories.includes(match?.category) ? match.category : 'lead';
            }

            function buildMatchChip(match, shownName) {
                const chip = document.createElement(match.url ? 'a' : 'span');
                chip.className = `wg-match wg-match--${categoryOf(match)}`;
                chip.title = (match.name || labels.noName) + (match.url ? ' — ' + labels.openProfile : '');
                if (match.url) {
                    chip.href = match.url;
                    chip.target = '_blank';
                    chip.rel = 'noopener';
                }
                chip.append(document.createTextNode(match.label || ''));
                if (match.name && match.name !== shownName) {
                    const extra = document.createElement('span');
                    extra.className = 'wg-match-extra';
                    extra.textContent = '· ' + match.name;
                    chip.append(extra);
                }
                return chip;
            }

            function applyProviderLocation(row, items) {
                const districtCell = row.querySelector('.wg-cell-district');
                const zonesCell = row.querySelector('.wg-cell-zones');
                if (!districtCell || !zonesCell) return;
                const providers = items.filter(match => match.kind === 'provider');
                const unique = values => [...new Set(values.map(v => String(v || '').trim()).filter(Boolean))];
                const districts = unique(providers.flatMap(match => match.districts || []));
                const zones = unique(providers.flatMap(match => match.zones || []));
                const maxShown = 3;
                const shortList = list => list.length > maxShown
                    ? list.slice(0, maxShown).join(', ') + ' +' + (list.length - maxShown) + ' ' + String(labels.more).toLowerCase()
                    : list.join(', ');
                districtCell.textContent = shortList(districts);
                districtCell.title = districts.join(', ');
                zonesCell.textContent = shortList(zones);
                zonesCell.title = zones.join(', ');
            }

            // Keep a name only if it was typed/saved for the number currently in the row; otherwise clear it
            // (e.g. an old provider name autofilled for a previous number).
            function restoreOwnName(row, nameInput) {
                const phone = last10(row.querySelector('input[name$="[phone]"]')?.value);
                const nameFor = row.dataset.nameFor;
                const keep = nameFor !== undefined && (nameFor === phone || nameFor === '') && !!row.dataset.manualName;
                if (!keep) {
                    row.dataset.manualName = '';
                    delete row.dataset.nameFor;
                }
                nameInput.value = keep ? row.dataset.manualName : '';
            }

            // state: 'found' (matches given), 'none' (looked up, nothing found), '' (nothing to show)
            function applyMatches(row, matches, state) {
                const nameInput = row.querySelector('.wg-name-input');
                const nameLink = row.querySelector('.wg-name-link');
                const list = row.querySelector('.wg-match-list');
                if (!nameInput || !nameLink || !list) return;

                const items = Array.isArray(matches) ? matches : [];
                list.innerHTML = '';
                applyProviderLocation(row, items);
                nameLink.classList.add('d-none');
                nameLink.className = 'wg-name-link d-none';
                nameLink.removeAttribute('href');
                row.dataset.lookupState = items.length > 0 ? 'found' : (state || '');
                row.classList.toggle('wg-no-provider', row.dataset.lookupState === 'none');

                if (items.length > 0) {
                    const named = items.find(match => match.name);
                    items.forEach(match => list.appendChild(buildMatchChip(match, named?.name)));
                    if (named) {
                        nameInput.value = named.name;
                        nameInput.classList.add('d-none');
                        nameLink.textContent = named.name;
                        nameLink.classList.add(`wg-match--${categoryOf(named)}`);
                        if (named.url) {
                            nameLink.href = named.url;
                            nameLink.title = labels.openProfile;
                        } else {
                            nameLink.removeAttribute('title');
                        }
                        nameLink.classList.remove('d-none');
                    } else {
                        nameInput.classList.remove('d-none');
                        restoreOwnName(row, nameInput);
                    }
                    setLookupStatus(row, '');
                    setRowNote(row, '');
                    return;
                }

                nameInput.classList.remove('d-none');
                restoreOwnName(row, nameInput);
                setLookupStatus(row, '');
                if (state === 'none') {
                    const chip = document.createElement('span');
                    chip.className = 'wg-match wg-match--none';
                    chip.textContent = labels.noMatch;
                    list.appendChild(chip);
                    setRowNote(row, labels.notProvider);
                } else {
                    setRowNote(row, '');
                }
            }

            async function fetchMatches(phones) {
                const missing = phones.filter(phone => !matchCache.has(phone));
                if (missing.length > 0) {
                    const params = new URLSearchParams();
                    missing.forEach(phone => params.append('phones[]', phone));
                    const response = await fetch(`${providerLookupUrl}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) throw new Error('lookup failed');
                    const data = await response.json();
                    const matches = data?.matches || {};
                    missing.forEach(phone => matchCache.set(phone, matches[phone] || []));
                }
                const out = {};
                phones.forEach(phone => { out[phone] = matchCache.get(phone) || []; });
                return out;
            }

            async function resolveRows(targetRows) {
                const byPhone = new Map();
                targetRows.forEach(row => {
                    const phone = last10(row.querySelector('input[name$="[phone]"]')?.value);
                    row.dataset.lookupPhone = phone;
                    if (phone) {
                        byPhone.set(row, phone);
                        row.dataset.lookupState = 'checking';
                        row.classList.remove('wg-no-provider');
                        setLookupStatus(row, labels.checking);
                        setRowNote(row, '');
                    }
                });
                if (byPhone.size === 0) return;

                let found = {};
                try {
                    found = await fetchMatches([...new Set(byPhone.values())]);
                } catch (e) {
                    byPhone.forEach((_, row) => {
                        row.dataset.lookupState = '';
                        setLookupStatus(row, '');
                    });
                    return;
                }

                byPhone.forEach((phone, row) => {
                    if (!row.isConnected || row.dataset.lookupPhone !== phone) return;
                    const matches = found[phone] || [];
                    applyMatches(row, matches, matches.length > 0 ? 'found' : 'none');
                });
            }

            function resolveRow(row) {
                return resolveRows([row]);
            }

            function setContacts(contacts) {
                contactsList.innerHTML = '';
                contactIndex = 0;
                const list = Array.isArray(contacts) ? contacts : [];
                if (list.length === 0) {
                    addContactRow();
                } else {
                    list.forEach(contact => addContactRow(contact || {}));
                }
                syncEmptyState();
                resolveRows([...contactsList.querySelectorAll('.wg-contact-row')]);
            }

            function openCreate(seedContacts = null) {
                form.action = storeUrl;
                titleEl.textContent = labels.addTitle;
                originalInput.value = '';
                nameInput.value = '';
                setContacts(seedContacts);
                modal.show();
                setTimeout(() => nameInput.focus(), 200);
            }

            function openEdit(groupName, contacts) {
                form.action = updateUrl;
                titleEl.textContent = labels.editTitle;
                originalInput.value = groupName || '';
                nameInput.value = groupName || '';
                setContacts(contacts);
                modal.show();
                setTimeout(() => nameInput.focus(), 200);
            }

            document.getElementById('wg-add-btn')?.addEventListener('click', () => openCreate());
            addContactBtn?.addEventListener('click', () => {
                const row = addContactRow();
                row.querySelector('input[name$="[phone]"]')?.focus();
            });

            form.addEventListener('submit', (event) => {
                const phones = [...contactsList.querySelectorAll('input[name$="[phone]"]')]
                    .map(input => (input.value || '').trim())
                    .filter(Boolean);
                if (phones.length === 0) {
                    event.preventDefault();
                    if (contactsList.querySelectorAll('.wg-contact-row').length === 0) {
                        addContactRow();
                    }
                    if (typeof window.adminAlert === 'function') {
                        window.adminAlert(labels.needPhone);
                    }
                    contactsList.querySelector('input[name$="[phone]"]')?.focus();
                    return;
                }

                // Already confirmed by the admin on the previous pass: let it through.
                if (form.dataset.confirmed === '1') {
                    delete form.dataset.confirmed;
                    return;
                }

                event.preventDefault();
                confirmUnmatchedThenSubmit();
            });

            async function confirmUnmatchedThenSubmit() {
                // Let the current submit event finish; browsers ignore requestSubmit() fired inside it.
                await new Promise(resolve => setTimeout(resolve, 0));

                const rowsNow = [...contactsList.querySelectorAll('.wg-contact-row')];

                // Make sure every number has been checked (typing may still be debouncing).
                const unchecked = rowsNow.filter(row => {
                    const state = row.dataset.lookupState || '';
                    return last10(row.querySelector('input[name$="[phone]"]')?.value) && (state === '' || state === 'checking');
                });
                if (unchecked.length > 0) {
                    await resolveRows(unchecked);
                }

                // Only ask about numbers that are new or were changed in this session.
                const unmatched = rowsNow.filter(row => {
                    const phone = last10(row.querySelector('input[name$="[phone]"]')?.value);
                    return phone && row.dataset.lookupState === 'none' && phone !== (row.dataset.initialPhone || '');
                });

                if (unmatched.length > 0) {
                    const list = unmatched
                        .map(row => '• ' + (row.querySelector('input[name$="[phone]"]')?.value || '').trim())
                        .join('\n');
                    const unmatchedOk = typeof window.adminConfirm === 'function'
                        ? await window.adminConfirm(labels.confirmUnmatched + '\n\n' + list)
                        : false;
                    if (!unmatchedOk) {
                        unmatched[0].querySelector('input[name$="[phone]"]')?.focus();
                        return;
                    }
                }

                form.dataset.confirmed = '1';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.dataset.confirmed = '';
                    form.submit();
                }
            }

            document.querySelectorAll('.wg-edit-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const row = btn.closest('tr');
                    let contacts = [];
                    try {
                        contacts = JSON.parse(row?.dataset.contacts || '[]');
                    } catch (e) {
                        contacts = [];
                    }
                    openEdit(row?.dataset.group || btn.dataset.group || '', contacts);
                });
            });

            search?.addEventListener('input', () => {
                const term = (search.value || '').trim().toLowerCase();
                rows.forEach(row => {
                    const hay = row.dataset.search || '';
                    row.style.display = !term || hay.includes(term) ? '' : 'none';
                });
            });

            if (openMode === 'create') {
                form.action = storeUrl;
                titleEl.textContent = labels.addTitle;
                setContacts(oldContacts);
                modal.show();
            } else if (openMode === 'edit') {
                form.action = updateUrl;
                titleEl.textContent = labels.editTitle;
                if (!originalInput.value && focusName) {
                    originalInput.value = focusName;
                }
                if (oldContacts) {
                    setContacts(oldContacts);
                } else if (focusName) {
                    const focusRow = document.querySelector(`#wg-table tbody tr[data-group="${CSS.escape(focusName)}"]`);
                    let contacts = [];
                    try {
                        contacts = JSON.parse(focusRow?.dataset.contacts || '[]');
                    } catch (e) {
                        contacts = [];
                    }
                    setContacts(contacts);
                } else {
                    setContacts([]);
                }
                modal.show();
            }

            const focusRow = document.querySelector('#wg-table tbody tr.is-focus');
            if (focusRow) {
                focusRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        })();
    </script>
@endpush
