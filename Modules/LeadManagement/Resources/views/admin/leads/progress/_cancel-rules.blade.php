@php
    $cp = $leadProgress['progress'];
    $cf = $leadProgress['facts'];
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $cancelStep = $cp->step === 'closed' ? $cp->closed_from_step : $cp->step;
    $providersTried = (int) ($cf['providers_tried'] ?? 0);
    $cancelFlows = $cancellationReasons->mapWithKeys(function ($reason) use ($C, $providersTried, $cancelStep) {
        $flows = ['' => $C::cancelNeeds($reason->code, null, $providersTried, $cancelStep)];
        foreach ($reason->options ?? [] as $option) {
            $flows[$option->name] = $C::cancelNeeds($reason->code, $option->name, $providersTried, $cancelStep);
        }

        return [(string) $reason->id => $flows];
    });
    $answers = is_array($cp->cancel_answers ?? null) ? $cp->cancel_answers : [];
    $existingAttempts = collect($leadProgress['attempts'] ?? [])->map(fn ($a) => [
        'id' => $a->id,
        'provider_id' => $a->provider_id,
        'provider_name' => $a->provider_name,
        'response' => $a->response,
        'note' => $a->note,
        'next_available_at' => $a->next_available_at ? $a->next_available_at->format('Y-m-d\TH:i') : '',
    ])->values();
    $ruleData = [
        'facts' => [
            'proof' => $cf['proof'],
            'attempts' => $cf['customer_attempts'],
            'providers' => $providersTried,
            'connected' => (bool) ($cf['connected_customer'] ?? false),
            'booking' => (bool) app(\Modules\LeadManagement\Services\LeadProgressService::class)->linkedBookingId($lead),
        ],
        'minAttempts' => (int) config('leadmanagement.progress.min_customer_attempts', 3),
        'minRemark' => (int) config('leadmanagement.progress.min_remark_chars', 20),
        'reasons' => $cancellationReasons->mapWithKeys(fn ($r) => [(string) $r->id => ['code' => $r->code, 'description' => $r->description]]),
        'flows' => $cancelFlows,
        'hours' => $cp->hours_to_first_contact ?? (($cf['first_contact_at'] ?? null) && ($lead->date_time_of_lead_received ?? $lead->created_at) ? round(\Carbon\Carbon::parse($lead->date_time_of_lead_received ?? $lead->created_at)->diffInMinutes($cf['first_contact_at'], true) / 60, 2) : null),
        'callBack' => $C::OPTION_CALL_BACK,
        'notOffered' => $C::OPTION_NOT_OFFERED,
        'cheaperLocal' => $C::OPTION_CHEAPER_LOCAL,
        'who' => $C::OPTION_WHO,
        'competitor' => $C::OPTION_COMPETITOR,
        'existingAttempts' => $existingAttempts,
        'responses' => $C::PROVIDER_RESPONSES,
        'legacyResponses' => $C::PROVIDER_RESPONSE_LEGACY,
        'nextAvailable' => $C::PROVIDER_NEXT_AVAILABLE,
        'providerSearch' => route('admin.lead.search-providers'),
        'stepLabel' => $C::stepLabel($cancelStep),
        'discussionLabels' => $C::DISCUSSION_MODES,
        'quotedByLabels' => $C::QUOTED_BY,
    ];
    $neededAt = $cp->customer_needed_at ? $cp->customer_needed_at->format('Y-m-d\TH:i') : '';
    $slotAt = $cp->slot_offered_at ? $cp->slot_offered_at->format('Y-m-d\TH:i') : '';
    $answer = fn (string $key) => $answers[$key] ?? '';
@endphp
<style>
    #customerCancelModal .lp-when { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr); gap: .4rem; }
    #customerCancelModal .lp-date {
        position: relative; display: flex; align-items: center; gap: .4rem; height: 38px; margin: 0;
        padding: 0 .65rem; border-radius: 9px; border: 1px solid #dce0ea; background: #fbfcfe;
        font-size: .83rem; color: #1f2937; cursor: pointer;
    }
    #customerCancelModal .lp-date input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    #customerCancelModal .lp-date span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #customerCancelModal .lp-date .material-icons { font-size: 18px; color: #5e6472; }
    #customerCancelModal .lp-date:focus-within { background: #fff; border-color: #25274D; box-shadow: 0 0 0 3px rgba(37, 39, 77, .12); }
</style>
<div id="lp-cancel-followups" class="d-none">
    <div id="lp-cancel-saved-recap" class="lp-saved-recap d-none"></div>
    <div id="lp-cancel-done-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-done-by">Who completed the job?</label>
        <select id="lp-cancel-done-by" class="form-control js-select" data-dropdown-parent="#customerCancelModal" data-cancel-answer="done_by">
            <option value="">Select</option>
            @foreach($C::DONE_BY as $k => $v)<option value="{{ $k }}" @selected(($answers['done_by'] ?? '') === $k)>{{ $v }}</option>@endforeach
        </select>
    </div>
    <div id="lp-cancel-buying-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-buying">What is the customer buying instead?</label>
        <input id="lp-cancel-buying" class="form-control" maxlength="255" value="{{ $answer('buying_what') }}" data-cancel-answer="buying_what" placeholder="Name the item">
    </div>
    <div id="lp-cancel-solved-wrap" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-solved-by">Who solved the problem?</label>
            <select id="lp-cancel-solved-by" class="form-control js-select" data-dropdown-parent="#customerCancelModal" data-cancel-answer="solved_by">
                <option value="">Select</option>
                @foreach($C::SOLVED_BY as $k => $v)<option value="{{ $k }}" @selected(($answers['solved_by'] ?? '') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-6">
            <label class="form-label" for="lp-cancel-solved-how">What was done to solve it?</label>
            <input id="lp-cancel-solved-how" class="form-control" maxlength="255" value="{{ $answer('solved_how') }}" data-cancel-answer="solved_how" placeholder="What fixed the problem">
        </div>
    </div>
    <div id="lp-cancel-parts-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-parts">Which parts were not available?</label>
        <input id="lp-cancel-parts" class="form-control" maxlength="255" value="{{ $cp->cancel_detail ?? '' }}" placeholder="Name the missing part">
    </div>
    <div id="lp-cancel-service-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-service">Which service did they ask for?</label>
        <input id="lp-cancel-service" class="form-control" maxlength="255" value="{{ $answer('requested_service') }}" data-cancel-answer="requested_service" placeholder="Name the service">
    </div>
    <div id="lp-cancel-timing" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-needed-at">When did the customer need the job?</label>
            <input type="datetime-local" id="lp-cancel-needed-at" class="form-control" value="{{ $neededAt }}">
        </div>
        <div class="col-6">
            <label class="form-label" for="lp-cancel-slot-at">When could we offer a slot?</label>
            <input type="datetime-local" id="lp-cancel-slot-at" class="form-control" value="{{ $slotAt }}">
        </div>
    </div>
    <div id="lp-cancel-other-slot-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-other-slot">When could the other person do the job?</label>
        <input type="datetime-local" id="lp-cancel-other-slot" class="form-control" value="{{ $answer('other_slot_at') }}" data-cancel-answer="other_slot_at">
    </div>
    <div id="lp-cancel-area-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-area">Which area is the job in?</label>
        <input id="lp-cancel-area" class="form-control" maxlength="255" value="{{ $answer('job_area') }}" data-cancel-answer="job_area" placeholder="Area or locality">
    </div>
    <div id="lp-cancel-providers-wrap" class="mb-3 d-none">
        <div class="form-label mb-1" id="lp-cancel-providers-label">Which providers did you try?</div>
        <p class="lead-status-modal__help mb-2" id="lp-cancel-providers-help">Record any providers you tried. Leave this empty if no provider was available.</p>
        <div id="lp-cancel-provider-existing"></div>
        <div id="lp-cancel-provider-rows"></div>
        <button type="button" class="lead-status-modal__pill" id="lp-cancel-add-provider">Add a provider</button>
        <div class="small text-muted mt-2" id="lp-cancel-provider-count"></div>
    </div>
    <div id="lp-cancel-due-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-provider-due">When was the provider due?</label>
        <input type="datetime-local" id="lp-cancel-provider-due" class="form-control" value="{{ $answer('provider_due_at') }}" data-cancel-answer="provider_due_at">
    </div>
    <div id="lp-cancel-last-provider-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-last-provider">When did we last reach the provider?</label>
        <input type="datetime-local" id="lp-cancel-last-provider" class="form-control" value="{{ $answer('last_provider_contact_at') }}" data-cancel-answer="last_provider_contact_at">
    </div>
    <div id="lp-cancel-misquote" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-misquote-quoted">How much did the provider quote? (₹)</label>
            <input type="number" min="0" id="lp-cancel-misquote-quoted" class="form-control" value="{{ $cp->quoted_price ? (float) $cp->quoted_price : '' }}">
        </div>
        <div class="col-6">
            <label class="form-label" for="lp-cancel-correct-quote">What was the correct amount? (₹)</label>
            <input type="number" min="0" id="lp-cancel-correct-quote" class="form-control" value="{{ $answer('correct_quote') }}" data-cancel-answer="correct_quote">
        </div>
    </div>
    <div id="lp-cancel-direct-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-direct">What made you think the customer went direct?</label>
        <input id="lp-cancel-direct" class="form-control" maxlength="255" value="{{ $answer('direct_detail') }}" data-cancel-answer="direct_detail" placeholder="What the customer or provider said">
    </div>
    <div id="lp-cancel-provider" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-discussion">How did the customer and provider talk about the job?</label>
            <select id="lp-cancel-discussion" class="form-control js-select" data-dropdown-parent="#customerCancelModal">
                <option value="">Select</option>
                @foreach($C::DISCUSSION_MODES as $k => $v)<option value="{{ $k }}" @selected($cp->discussion_mode === $k)>{{ $v }}</option>@endforeach
            </select>
            <div class="small text-muted mt-1">Staff passed messages, conference call, direct call, site visit, or discussion was not needed.</div>
        </div>
        <div class="col-6" id="lp-cancel-second-provider-wrap">
            <label class="form-label" for="lp-cancel-second-provider">Did you check a second provider?</label>
            <select id="lp-cancel-second-provider" class="form-control js-select" data-dropdown-parent="#customerCancelModal">
                <option value="">Select</option>
                <option value="1" @selected($cp->second_provider_checked === true)>Yes</option>
                <option value="0" @selected($cp->second_provider_checked === false)>No</option>
            </select>
        </div>
    </div>
    <div id="lp-cancel-price" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-quote" id="lp-cancel-quote-label">How much did we offer? (₹)</label>
            <input type="number" min="0" id="lp-cancel-quote" class="form-control" value="{{ $cp->quoted_price ? (float) $cp->quoted_price : '' }}">
        </div>
        <div class="col-6">
            <label class="form-label" for="lp-cancel-budget" id="lp-cancel-budget-label">How much did the customer say they can pay? (₹)</label>
            <input type="number" min="0" id="lp-cancel-budget" class="form-control" value="{{ $cp->customer_budget ? (float) $cp->customer_budget : '' }}">
        </div>
        <div class="col-6">
            <label class="form-label" for="lp-cancel-quoted-by">Who gave this price?</label>
            <select id="lp-cancel-quoted-by" class="form-control js-select" data-dropdown-parent="#customerCancelModal">
                <option value="">Select</option>
                @foreach($C::QUOTED_BY as $k => $v)<option value="{{ $k }}" @selected($cp->quoted_by === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-12">
            <label class="small"><input type="checkbox" class="form-check-input me-1" id="lp-cancel-budget-unknown" @checked($cp->budget_unknown)> Customer only said it was out of budget</label>
        </div>
    </div>
    <div id="lp-cancel-fee" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="lp-cancel-fee-type" id="lp-cancel-fee-type-label">Which payment did the customer refuse?</label>
            <select id="lp-cancel-fee-type" class="form-control js-select" data-dropdown-parent="#customerCancelModal">
                <option value="">Select</option>
                @foreach($C::FEE_TYPES as $k => $v)<option value="{{ $k }}" @selected($cp->fee_type === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-6">
            <label class="form-label small mb-1" for="lp-cancel-fee-amount" id="lp-cancel-fee-amount-label">How much did we ask them to pay? (₹)</label>
            <input type="number" min="0" id="lp-cancel-fee-amount" class="form-control" value="{{ $cp->fee_amount ? (float) $cp->fee_amount : '' }}">
        </div>
        <div class="col-6 d-none" id="lp-cancel-correct-fee-wrap">
            <label class="form-label" for="lp-cancel-correct-fee">What was the correct amount? (₹)</label>
            <input type="number" min="0" id="lp-cancel-correct-fee" class="form-control" value="{{ $answer('correct_fee_amount') }}" data-cancel-answer="correct_fee_amount">
        </div>
    </div>
    <div id="lp-cancel-last-customer-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-last-customer">When did the customer last answer?</label>
        <input type="datetime-local" id="lp-cancel-last-customer" class="form-control" value="{{ $answer('last_customer_reply_at') }}" data-cancel-answer="last_customer_reply_at">
    </div>
    <div id="lp-cancel-competitor-wrap" class="mb-3 d-none">
        <label class="form-label" for="lp-cancel-competitor" id="lp-cancel-who-label">Who did the customer use instead?</label>
        <input id="lp-cancel-competitor" class="form-control" maxlength="120" value="{{ $cp->competitor_name }}" placeholder="Name of the worker or company">
    </div>
</div>
@push('script')
<script>
(function () {
    var d = @json($ruleData);
    var $r = $('#customer-cancel-reason-id'), $o = $('#customer-cancel-reason-id-option');
    var $save = $('#customer-cancel-save-btn');
    var newProviderRows = [];
    var providerMinKey = '';
    function filled(id) {
        var el = document.getElementById(id);
        return !!(el && String(el.value || '').trim());
    }
    function optionName() {
        return $o.val() ? $.trim($o.find('option:selected').text()) : '';
    }
    function optionReady() {
        var wrap = document.getElementById('customer-cancel-reason-id-option-wrap');
        var needsOption = wrap && !wrap.classList.contains('d-none') && !$o.prop('disabled');
        return !needsOption || !!$o.val();
    }
    function currentFlow() {
        var reasonId = ($r.val() || '').toString();
        var flows = (d.flows || {})[reasonId] || {};
        var option = optionName();
        return flows[option] || flows[''] || {};
    }
    function reasonCode() {
        return ((d.reasons[$r.val()] || {}).code || '');
    }
    function inList(list, value) {
        return (list || []).indexOf(value) !== -1;
    }
    function wrapVisible(id) {
        var el = document.getElementById(id);
        return !!(el && !el.classList.contains('d-none'));
    }
    function whoLabel(option) {
        if (wrapVisible('lp-cancel-done-wrap') && $('#lp-cancel-done-by').val() === 'someone_else') return 'Who completed the job?';
        if (wrapVisible('lp-cancel-solved-wrap') && $('#lp-cancel-solved-by').val() === 'other') return 'Who solved the problem?';
        if (inList(d.competitor, option) || option.indexOf('another company') !== -1) return 'Which company did the customer use?';
        if (option.indexOf('known or regular') !== -1) return 'Who was the known or regular worker?';
        if (option.indexOf('cheaper local') !== -1) return 'Who offered the cheaper price?';
        if (option.indexOf('come sooner') !== -1 || option.indexOf('someone faster') !== -1 || option.indexOf('sooner than we could') !== -1) return 'Who did the customer hire instead?';
        return 'Who did the customer use instead?';
    }
    function remarksReady() {
        return (($('#customer-cancel-remarks').val() || '').toString().trim().length) >= (d.minRemark || 20);
    }
    function extraWhoNeeded() {
        return (wrapVisible('lp-cancel-done-wrap') && $('#lp-cancel-done-by').val() === 'someone_else')
            || (wrapVisible('lp-cancel-solved-wrap') && $('#lp-cancel-solved-by').val() === 'other');
    }
    function providerName(row) {
        return String(row.provider_name || '').trim().toLowerCase();
    }
    function selectedProviderData($select) {
        if (!$select || !$select.length) return {};
        if (window.jQuery && jQuery.fn.select2 && $select.hasClass('select2-hidden-accessible')) {
            try {
                var data = $select.select2('data');
                return (data && data[0]) ? data[0] : {};
            } catch (e) {
                return {};
            }
        }
        return {};
    }
    function collectedProviders() {
        var rows = [];
        $('#lp-cancel-provider-existing .lp-cancel-provider-row, #lp-cancel-provider-rows .lp-cancel-provider-row').each(function () {
            var $row = $(this);
            var $select = $row.find('[data-provider-select]');
            var name = ($row.find('[data-provider-name]').val() || $row.data('name') || '').toString().trim();
            var selected = selectedProviderData($select);
            if (!name && selected.text) name = String(selected.name || selected.text || '').trim();
            var id = ($row.data('id') || '').toString();
            var providerId = ($select.val() || $row.data('provider-id') || '').toString();
            rows.push({
                id: id || null,
                provider_id: providerId && providerId !== name ? providerId : null,
                provider_name: name,
                response: ($row.find('[data-provider-response]').val() || '').toString(),
                note: ($row.find('[data-provider-note]').val() || '').toString().trim(),
                next_available_at: ($row.find('[data-provider-next-available]').val() || '').toString()
            });
        });
        return rows;
    }
    function completeProviderCount() {
        var names = {};
        collectedProviders().forEach(function (row) {
            if (row.provider_name && row.response && row.note && providerNextReady(row)) names[row.provider_name.toLowerCase()] = true;
        });
        return Object.keys(names).length;
    }
    function providersNeeded(needs) {
        if (needs.providers) return true;
        var mode = ($('#lp-cancel-discussion').val() || '').toString();
        return !!(needs.discussion && d.facts.providers < 1 && mode && mode !== 'not_needed');
    }
    function providerMin(needs) {
        if (!providersNeeded(needs)) return 0;
        if (reasonCode() === 'provider_unavailable') return 0;
        return 1;
    }
    function providersReady(needs) {
        if (!providersNeeded(needs)) return true;
        if (completeProviderCount() < providerMin(needs)) return false;
        return collectedProviders().every(function (row) {
            return !row.provider_name || (row.response && row.note && providerNextReady(row));
        });
    }
    function questionsReady(needs) {
        if (needs.timing && (!filled('lp-cancel-needed-at') || !filled('lp-cancel-slot-at'))) return false;
        if (needs.parts && !filled('lp-cancel-parts')) return false;
        if (needs.service && !filled('lp-cancel-service')) return false;
        if (needs.discussion && !filled('lp-cancel-discussion')) return false;
        if (needs.second_provider && $('#lp-cancel-second-provider').val() === '') return false;
        if (needs.price && document.getElementById('customerCancelModal')?.getAttribute('data-quote-not-needed') !== '1') {
            if (!filled('lp-cancel-quote') || !filled('lp-cancel-quoted-by')) return false;
            var savedNote = (document.getElementById('customerCancelModal')?.getAttribute('data-customer-note') || '').toString().trim();
            if (!$('#lp-cancel-budget-unknown').is(':checked') && !filled('lp-cancel-budget') && !savedNote) return false;
        }
        if (needs.fee && (!filled('lp-cancel-fee-type') || !filled('lp-cancel-fee-amount'))) return false;
        if (needs.correct_fee && !filled('lp-cancel-correct-fee')) return false;
        if ((needs.who || needs.competitor || extraWhoNeeded()) && !filled('lp-cancel-competitor')) return false;
        if (needs.done_by && !filled('lp-cancel-done-by')) return false;
        if (needs.buying && !filled('lp-cancel-buying')) return false;
        if (needs.solved && (!filled('lp-cancel-solved-by') || !filled('lp-cancel-solved-how'))) return false;
        if (needs.area && !filled('lp-cancel-area')) return false;
        if (needs.other_slot && !filled('lp-cancel-other-slot')) return false;
        if (needs.provider_due && !filled('lp-cancel-provider-due')) return false;
        if (needs.last_provider && !filled('lp-cancel-last-provider')) return false;
        if (needs.correct_quote && (!filled('lp-cancel-misquote-quoted') || !filled('lp-cancel-correct-quote'))) return false;
        if (needs.last_customer && !filled('lp-cancel-last-customer')) return false;
        if (needs.direct_detail && !filled('lp-cancel-direct')) return false;
        if (!providersReady(needs)) return false;
        return true;
    }
    function attemptsReady(needs) {
        return !(needs.attempts && d.facts.attempts < d.minAttempts);
    }
    function formReady(needs) {
        if (!$r.val() || !optionReady()) return false;
        if (!remarksReady()) return false;
        if (!d.facts.proof || !d.facts.connected || d.facts.booking) return false;
        return questionsReady(needs) && attemptsReady(needs);
    }
    function leaveCancelThen(openFn) {
        var modal = document.getElementById('customerCancelModal');
        if (!modal || !window.bootstrap) {
            openFn();
            return;
        }
        var inst = bootstrap.Modal.getInstance(modal) || bootstrap.Modal.getOrCreateInstance(modal);
        modal.addEventListener('hidden.bs.modal', function once() {
            modal.removeEventListener('hidden.bs.modal', once);
            openFn();
        });
        inst.hide();
    }
    function showModal(id) {
        var el = document.getElementById(id);
        if (!el || !window.bootstrap) return;
        bootstrap.Modal.getOrCreateInstance(el).show();
    }
    function openOtherContact() {
        var root = document.getElementById('lead-activity');
        var pill = document.querySelector('[data-activity-filter="proof"]');
        if (pill) pill.click();
        var target = document.getElementById('lead-activity-proof') || document.getElementById('lead-proof-form');
        if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var who = document.getElementById('lead-proof-who');
        if (who) who.focus();
        if (root) root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function renderActions() {
        var $box = $('#lp-cancel-actions').empty();
        var show = false;
        if (!d.facts.proof) {
            show = true;
            $box.append($('<button type="button" class="lead-status-modal__pill">').text('Add call log').on('click', function () {
                leaveCancelThen(function () { showModal('addCallLogModal'); });
            }));
            $box.append($('<button type="button" class="lead-status-modal__pill">').text('Add other contact').on('click', function () {
                leaveCancelThen(openOtherContact);
            }));
        }
        if (!d.facts.connected) {
            show = true;
            $box.append($('<button type="button" class="lead-status-modal__pill lead-status-modal__pill--warn">').text('Mark as Non-Responsive').on('click', function () {
                leaveCancelThen(function () { showModal('leadNonResponsiveModal'); });
            }));
        }
        $box.toggleClass('d-none', !show);
    }
    function initSelect($el, extra) {
        if (!window.jQuery || !jQuery.fn.select2 || !$el.length) return;
        if ($el.data('select2')) $el.select2('destroy');
        $el.select2($.extend({
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownParent: $('#customerCancelModal')
        }, extra || {}));
    }
    function responseOptions(selected) {
        var html = '<option value="">Select</option>';
        var map = Object.assign({}, d.responses || {});
        if (selected && d.legacyResponses && d.legacyResponses[selected]) {
            map = Object.assign({}, d.legacyResponses, map);
        }
        Object.keys(map).forEach(function (key) {
            if (d.legacyResponses && d.legacyResponses[key] && selected !== key) return;
            html += '<option value="' + key + '"' + (selected === key ? ' selected' : '') + '>' + map[key] + '</option>';
        });
        return html;
    }
    function nextAvailableMeta(response) {
        return (d.nextAvailable || {})[response] || null;
    }
    function providerNextReady(row) {
        var meta = nextAvailableMeta(row.response);
        return !meta || !meta.required || !!(row.next_available_at || '').toString().trim();
    }
    function formatLeadDate(ymd) {
        if (!ymd) return 'Pick a date';
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var parts = String(ymd).split('-');
        if (parts.length !== 3) return ymd;
        return String(parseInt(parts[2], 10)) + ' ' + months[parseInt(parts[1], 10) - 1] + ' ' + parts[0];
    }
    function cancelTimeOptions(selected) {
        var slots = [];
        for (var h = 8; h <= 21; h++) {
            slots.push(('0' + h).slice(-2) + ':00');
            slots.push(('0' + h).slice(-2) + ':30');
        }
        if (selected && slots.indexOf(selected) === -1) {
            slots.push(selected);
            slots.sort();
        }
        var html = '<option value="">Time</option>';
        slots.forEach(function (slot) {
            var parts = slot.split(':');
            var hour = parseInt(parts[0], 10);
            var suffix = hour >= 12 ? 'PM' : 'AM';
            var display = ((hour % 12) || 12) + ':' + parts[1] + ' ' + suffix;
            html += '<option value="' + slot + '"' + (slot === selected ? ' selected' : '') + '>' + display + '</option>';
        });
        return html;
    }
    function syncCancelNextValue($row) {
        var date = ($row.find('[data-provider-next-date]').val() || '').toString();
        var time = ($row.find('[data-provider-next-time]').val() || '').toString();
        $row.find('[data-provider-next-date-label]').text(formatLeadDate(date));
        $row.find('[data-provider-next-available]').val(date && time ? date + 'T' + time : '');
    }
    function syncCancelNextAvailable($row) {
        var response = ($row.find('[data-provider-response]').val() || '').toString();
        var meta = nextAvailableMeta(response);
        var $wrap = $row.find('[data-provider-next-wrap]');
        $wrap.toggleClass('d-none', !meta);
        $wrap.find('[data-provider-next-label]').text(meta ? meta.label : 'Next available time');
        $wrap.find('[data-provider-next-available], [data-provider-next-date], [data-provider-next-time]').prop('disabled', !meta);
        if (!meta) {
            $wrap.find('[data-provider-next-available], [data-provider-next-date]').val('');
            $wrap.find('[data-provider-next-time]').val('');
            $wrap.find('[data-provider-next-date-label]').text('Pick a date');
        } else {
            var $time = $wrap.find('[data-provider-next-time]');
            if ($time.length && !$time.hasClass('select2-hidden-accessible')) initSelect($time);
            syncCancelNextValue($row);
        }
    }
    function bindProviderRow($row) {
        var $select = $row.find('[data-provider-select]');
        if ($select.length) {
            initSelect($select, {
                placeholder: 'Search or type a provider',
                tags: true,
                createTag: function (params) {
                    var term = $.trim(params.term || '');
                    return term ? { id: term, text: term, name: term, newTag: true } : null;
                },
                ajax: {
                    url: d.providerSearch,
                    dataType: 'json',
                    delay: 200,
                    data: function (params) { return { q: params.term || '' }; },
                    processResults: function (data) {
                        return { results: (data.results || []).map(function (r) { return { id: r.id, text: r.text, name: r.name || r.text }; }) };
                    }
                }
            });
            $select.on('change select2:select', function () {
                var picked = $select.select2('data')[0] || {};
                $row.find('[data-provider-name]').val(picked.name || picked.text || $select.val() || '');
                render();
            });
        }
        initSelect($row.find('[data-provider-response]'));
        $row.find('[data-provider-response], [data-provider-note], [data-provider-next-date], [data-provider-next-time]').on('change input', function () {
            syncCancelNextValue($row);
            render();
        });
        $row.find('[data-provider-next-time]').on('select2:select select2:clear', function () {
            syncCancelNextValue($row);
            render();
        });
        $row.find('[data-provider-response]').on('change select2:select select2:clear', function () {
            syncCancelNextAvailable($row);
            render();
        });
        syncCancelNextAvailable($row);
    }
    function providerRowHtml(row, existing) {
        var name = row.provider_name || '';
        var nextAt = (row.next_available_at || '').toString();
        var nextDate = nextAt.length >= 10 ? nextAt.slice(0, 10) : '';
        var nextTime = nextAt.length >= 16 ? nextAt.slice(11, 16) : '';
        return '<div class="lp-cancel-provider-row" data-id="' + (row.id || '') + '" data-name="' + $('<div>').text(name).html() + '" data-provider-id="' + (row.provider_id || '') + '">'
            + '<div class="row g-2">'
            + '<div class="col-md-5"><label class="form-label">Provider</label>'
            + (existing
                ? '<input class="form-control" data-provider-name value="' + $('<div>').text(name).html() + '" readonly>'
                : '<input type="hidden" data-provider-name value="' + $('<div>').text(name).html() + '"><select class="form-control js-select js-select-manual" data-provider-select data-dropdown-parent="#customerCancelModal"><option value=""></option></select>')
            + '</div>'
            + '<div class="col-md-3"><label class="form-label">Response</label><select class="form-control js-select" data-provider-response data-dropdown-parent="#customerCancelModal">' + responseOptions(row.response || '') + '</select></div>'
            + '<div class="col-md-4"><label class="form-label">What they said</label><input class="form-control" data-provider-note maxlength="500" value="' + $('<div>').text(row.note || '').html() + '" placeholder="What the provider said"></div>'
            + '</div>'
            + '<div class="row g-2 mt-1 d-none" data-provider-next-wrap>'
            + '<div class="col-md-8"><label class="form-label" data-provider-next-label>Next available time</label>'
            + '<input type="hidden" data-provider-next-available value="' + $('<div>').text(nextAt).html() + '">'
            + '<div class="lp-when">'
            + '<label class="lp-date"><input type="date" data-provider-next-date value="' + $('<div>').text(nextDate).html() + '"><span data-provider-next-date-label>' + $('<div>').text(formatLeadDate(nextDate)).html() + '</span><i class="material-icons">event</i></label>'
            + '<select class="form-control js-select" data-provider-next-time data-dropdown-parent="#customerCancelModal">' + cancelTimeOptions(nextTime) + '</select>'
            + '</div></div>'
            + '</div></div>';
    }
    function ensureProviderRows(needs) {
        if (!providersNeeded(needs)) return;
        var $existing = $('#lp-cancel-provider-existing');
        if (!$existing.data('ready')) {
            (d.existingAttempts || []).forEach(function (row) {
                $existing.append(providerRowHtml(row, true));
            });
            $existing.find('.lp-cancel-provider-row').each(function () { bindProviderRow($(this)); });
            $existing.data('ready', 1);
        }
        var min = providerMin(needs);
        var key = reasonCode() + ':' + min;
        if (providerMinKey !== key) {
            var filled = newProviderRows.some(function (row) { return row.provider_name || row.response || row.note; });
            if (!filled) newProviderRows = [];
            providerMinKey = key;
            $('#lp-cancel-provider-rows').empty();
        }
        var have = (d.existingAttempts || []).length + newProviderRows.length;
        while (have < min) {
            newProviderRows.push({ provider_name: '', response: '', note: '' });
            have++;
        }
        var $rows = $('#lp-cancel-provider-rows');
        if ($rows.children().length !== newProviderRows.length) {
            $rows.empty();
            newProviderRows.forEach(function (row) { $rows.append(providerRowHtml(row, false)); });
            $rows.find('.lp-cancel-provider-row').each(function () { bindProviderRow($(this)); });
        }
        var count = completeProviderCount();
        $('#lp-cancel-provider-count').text('Providers recorded: ' + count);
        $('#lp-cancel-providers-label').text(reasonCode() === 'provider_failed' ? 'Which provider was involved?' : 'Which providers did you try?');
        $('#lp-cancel-add-provider').text(have > 0 ? 'Add another provider' : 'Add a provider');
        $('#lp-cancel-providers-help').text(reasonCode() === 'provider_unavailable'
            ? 'Record any providers you tried. Leave this empty if no provider was available.'
            : 'Record each provider, what they said, and their response.');
    }
    function collectAnswers() {
        var answers = {};
        $('#lp-cancel-followups [data-cancel-answer]').each(function () {
            var $el = $(this);
            if (followupFieldHidden($el)) return;
            var key = $el.data('cancel-answer');
            var val = ($el.val() || '').toString().trim();
            if (key && val) answers[key] = val;
        });
        return answers;
    }
    function destroyRowSelects($scope) {
        $scope.find('select').each(function () {
            var $el = $(this);
            if ($el.data('select2')) $el.select2('destroy');
        });
    }
    function snapshotCancelForm() {
        $('#lp-cancel-followups').find('input, select, textarea').each(function () {
            var $el = $(this);
            if ($el.is(':checkbox')) $el.attr('data-cancel-default', $el.is(':checked') ? '1' : '0');
            else $el.attr('data-cancel-default', ($el.val() || '').toString());
        });
    }
    function restoreCancelForm() {
        $('#lp-cancel-followups').find('input, select, textarea').each(function () {
            var $el = $(this);
            var saved = $el.attr('data-cancel-default');
            if (typeof saved === 'undefined') return;
            if ($el.is(':checkbox')) $el.prop('checked', saved === '1');
            else $el.val(saved);
            if ($el.data('select2')) $el.trigger('change.select2');
        });
        $('#lp-cancel-budget').prop('disabled', $('#lp-cancel-budget-unknown').is(':checked'));
    }
    function clearField($el) {
        if ($el.is(':checkbox')) $el.prop('checked', false);
        else $el.val('');
        if ($el.data('select2')) $el.trigger('change.select2');
    }
    function followupFieldHidden($el) {
        if ($el.closest('#lp-cancel-providers-wrap').length) return false;
        if ($('#lp-cancel-followups').hasClass('d-none')) return true;
        return $el.parents('.d-none').filter(function () {
            return this.id !== 'lp-cancel-followups';
        }).length > 0;
    }
    function clearHiddenFollowups() {
        $('#lp-cancel-followups').find('input, select, textarea').each(function () {
            var $el = $(this);
            if (followupFieldHidden($el)) clearField($el);
        });
        if ($('#lp-cancel-price').hasClass('d-none')) {
            $('#lp-cancel-budget').prop('disabled', false);
        }
    }
    var lastCancelFlow = '';
    function currentCancelFlow() {
        return String($r.val() || '') + '|' + String($o.val() || '');
    }
    function resetAnswersIfFlowChanged() {
        var next = currentCancelFlow();
        if (next === lastCancelFlow) return;
        lastCancelFlow = next;
        restoreCancelForm();
        resetProviderCapture();
    }
    function resetProviderCapture() {
        destroyRowSelects($('#lp-cancel-provider-existing, #lp-cancel-provider-rows'));
        $('#lp-cancel-provider-existing').empty().removeData('ready');
        $('#lp-cancel-provider-rows').empty();
        newProviderRows = [];
        providerMinKey = '';
        $('#lp-cancel-provider-count').text('');
    }
    window.resetCustomerCancelForm = function () {
        lastCancelFlow = '';
        restoreCancelForm();
        resetProviderCapture();
        $('#customer-cancel-remarks').val('');
        $save.prop('disabled', true);
    };
    window.collectCustomerCancelCapture = function () {
        var quote = $('#lp-cancel-misquote-quoted').is(':visible') ? ($('#lp-cancel-misquote-quoted').val() || null) : ($('#lp-cancel-quote').val() || null);
        return {
            progress_quoted_price: quote,
            progress_cancel_answers: JSON.stringify(collectAnswers()),
            progress_provider_attempts: JSON.stringify(collectedProviders())
        };
    };
    function syncSave(needs) {
        if ($save.length) $save.prop('disabled', !formReady(needs || {}));
    }
    window.syncCustomerCancelSave = function () {
        var ready = !!$r.val() && optionReady();
        syncSave(ready ? currentFlow() : {});
    };
    function quoteLabels(option) {
        if (option.indexOf('visit or inspection') !== -1) return ['How much visit or inspection fee did we offer? (₹)', 'How much did the customer say they can pay? (₹)'];
        if (option.indexOf('daily or per-unit') !== -1) return ['How much daily or per-unit rate did we offer? (₹)', 'How much did the customer say they can pay? (₹)'];
        if (option.indexOf('parts cost') !== -1) return ['How much parts cost did we offer? (₹)', 'How much did the customer say they can pay? (₹)'];
        if (inList(d.cheaperLocal, option)) return ['How much did we offer? (₹)', 'How much did the other person quote? (₹)'];
        return ['How much did we offer? (₹)', 'How much did the customer say they can pay? (₹)'];
    }
    function feeLabels(option, needs) {
        if (needs.correct_fee) return ['Which payment had the wrong amount?', 'How much did we quote by mistake? (₹)'];
        if (option.indexOf('booking confirmation') !== -1) return ['Which payment was on the link?', 'How much was the booking confirmation amount? (₹)'];
        if (option.indexOf('free visit') !== -1) return ['Which payment did the customer expect to be free?', 'How much did we ask them to pay? (₹)'];
        return ['Which payment did the customer refuse?', 'How much did we ask them to pay? (₹)'];
    }
    var rendering = false;
    function render() {
        if (rendering) return;
        rendering = true;
        try {
            renderCancelForm();
        } finally {
            rendering = false;
        }
    }
    function prefillSavedCancelFacts() {
        var modalEl = document.getElementById('customerCancelModal');
        if (!modalEl) return;
        var quote = (modalEl.getAttribute('data-quoted-price') || '').toString();
        var quotedBy = (modalEl.getAttribute('data-quoted-by') || '').toString();
        var discussion = (modalEl.getAttribute('data-discussion-mode') || '').toString();
        var second = (modalEl.getAttribute('data-second-provider') || '').toString();
        var tried = parseInt(modalEl.getAttribute('data-providers-tried') || '0', 10) || 0;
        if (quote && !filled('lp-cancel-quote')) $('#lp-cancel-quote').val(quote);
        if (quotedBy && !$('#lp-cancel-quoted-by').val()) {
            $('#lp-cancel-quoted-by').val(quotedBy);
            if ($('#lp-cancel-quoted-by').data('select2')) $('#lp-cancel-quoted-by').trigger('change.select2');
        }
        if (discussion && !$('#lp-cancel-discussion').val()) {
            $('#lp-cancel-discussion').val(discussion);
            if ($('#lp-cancel-discussion').data('select2')) $('#lp-cancel-discussion').trigger('change.select2');
        }
        if ($('#lp-cancel-second-provider').val() === '') {
            if (second === '1' || second === '0') $('#lp-cancel-second-provider').val(second);
            else if (tried >= 2) $('#lp-cancel-second-provider').val('1');
            if ($('#lp-cancel-second-provider').data('select2')) $('#lp-cancel-second-provider').trigger('change.select2');
        }
        if ((modalEl.getAttribute('data-customer-note') || '').toString().trim() && !$('#lp-cancel-budget').val()) {
            $('#lp-cancel-budget-unknown').prop('checked', true);
        }
    }
    function renderSavedCancelRecap() {
        var modalEl = document.getElementById('customerCancelModal');
        if (!modalEl) return;
        var $recap = $('#lp-cancel-saved-recap').empty();
        var chips = [];
        var quote = (modalEl.getAttribute('data-quoted-price') || '').toString();
        var note = (modalEl.getAttribute('data-customer-note') || '').toString().trim();
        var discussion = (modalEl.getAttribute('data-discussion-mode') || '').toString();
        var quotedBy = (modalEl.getAttribute('data-quoted-by') || '').toString();
        if (quote) chips.push(['Quoted price', '₹' + quote]);
        if (note) chips.push(['Customer said', note]);
        if (discussion) chips.push(['Discussion', (d.discussionLabels || {})[discussion] || discussion.replace(/_/g, ' ')]);
        if (quote && quotedBy) chips.push(['Who quoted', (d.quotedByLabels || {})[quotedBy] || quotedBy.replace(/_/g, ' ')]);
        chips.forEach(function (chip) {
            var $item = $('<div class="lp-saved-recap__item"></div>');
            $item.append($('<span></span>').text(chip[0]));
            $item.append($('<strong></strong>').text(chip[1]));
            $recap.append($item);
        });
        $recap.toggleClass('d-none', !chips.length);
        if (quote && filled('lp-cancel-quote')) {
            $('#lp-cancel-quote').closest('.col-6').addClass('d-none');
        }
        if (quotedBy && filled('lp-cancel-quoted-by')) {
            $('#lp-cancel-quoted-by').closest('.col-6').addClass('d-none');
        }
        if (note) {
            $('#lp-cancel-budget').closest('.col-6').addClass('d-none');
            $('#lp-cancel-budget-unknown').closest('.col-12').addClass('d-none');
        }
        if (discussion && filled('lp-cancel-discussion')) {
            $('#lp-cancel-discussion').closest('.col-6').addClass('d-none');
        }
        var discussionVisible = !$('#lp-cancel-discussion').closest('.col-6').hasClass('d-none');
        var secondVisible = !$('#lp-cancel-second-provider-wrap').hasClass('d-none');
        $('#lp-cancel-provider').toggleClass('d-none', !discussionVisible && !secondVisible);
        var priceVisible = $('#lp-cancel-price .col-6, #lp-cancel-price .col-12').filter(function () {
            return !this.classList.contains('d-none');
        }).length > 0;
        if ($('#lp-cancel-price').hasClass('d-none') === false && !priceVisible) {
            $('#lp-cancel-price').addClass('d-none');
        }
    }
    function renderCancelForm() {
        var reason = d.reasons[$r.val()] || {};
        var option = optionName();
        var ready = !!$r.val() && optionReady();
        var needs = ready ? currentFlow() : {};
        resetAnswersIfFlowChanged();
        $('#lp-cancel-followups').toggleClass('d-none', !ready);
        $('#lp-cancel-remarks-wrap').toggleClass('d-none', !ready);
        $('#lp-cancel-close-panel').toggleClass('d-none', !ready);
        $('#lp-cancel-desc').text(reason.description || '').toggleClass('d-none', !reason.description);
        var $list = $('#lp-cancel-checks').empty();
        if (!ready) {
            clearHiddenFollowups();
            $('#lp-cancel-actions').addClass('d-none').empty();
            syncSave({});
            return;
        }
        ensureProviderRows(needs);
        prefillSavedCancelFacts();
        $('#lp-cancel-done-wrap').toggleClass('d-none', !needs.done_by);
        $('#lp-cancel-buying-wrap').toggleClass('d-none', !needs.buying);
        $('#lp-cancel-solved-wrap').toggleClass('d-none', !needs.solved);
        $('#lp-cancel-timing').toggleClass('d-none', !needs.timing);
        $('#lp-cancel-parts-wrap').toggleClass('d-none', !needs.parts);
        $('#lp-cancel-service-wrap').toggleClass('d-none', !needs.service);
        $('#lp-cancel-other-slot-wrap').toggleClass('d-none', !needs.other_slot);
        $('#lp-cancel-area-wrap').toggleClass('d-none', !needs.area);
        $('#lp-cancel-providers-wrap').toggleClass('d-none', !providersNeeded(needs));
        $('#lp-cancel-due-wrap').toggleClass('d-none', !needs.provider_due);
        $('#lp-cancel-last-provider-wrap').toggleClass('d-none', !needs.last_provider);
        $('#lp-cancel-misquote').toggleClass('d-none', !needs.correct_quote);
        $('#lp-cancel-direct-wrap').toggleClass('d-none', !needs.direct_detail);
        $('#lp-cancel-provider').toggleClass('d-none', !needs.discussion && !needs.second_provider);
        $('#lp-cancel-discussion').closest('.col-6').toggleClass('d-none', !needs.discussion);
        $('#lp-cancel-second-provider-wrap').toggleClass('d-none', !needs.second_provider);
        var quoteNotNeeded = document.getElementById('customerCancelModal')?.getAttribute('data-quote-not-needed') === '1';
        $('#lp-cancel-price').toggleClass('d-none', !needs.price || quoteNotNeeded);
        $('#lp-cancel-quote').closest('.col-6').removeClass('d-none');
        $('#lp-cancel-quoted-by').closest('.col-6').removeClass('d-none');
        $('#lp-cancel-budget').closest('.col-6').removeClass('d-none');
        $('#lp-cancel-budget-unknown').closest('.col-12').removeClass('d-none');
        renderSavedCancelRecap();
        $('#lp-cancel-fee').toggleClass('d-none', !needs.fee);
        $('#lp-cancel-correct-fee-wrap').toggleClass('d-none', !needs.correct_fee);
        $('#lp-cancel-last-customer-wrap').toggleClass('d-none', !needs.last_customer);
        var showWho = needs.who || needs.competitor || extraWhoNeeded();
        $('#lp-cancel-competitor-wrap').toggleClass('d-none', !showWho);
        $('#lp-cancel-who-label').text(whoLabel(option));
        clearHiddenFollowups();
        prefillSavedCancelFacts();
        renderSavedCancelRecap();
        showWho = needs.who || needs.competitor || extraWhoNeeded();
        $('#lp-cancel-competitor-wrap').toggleClass('d-none', !showWho);
        $('#lp-cancel-who-label').text(whoLabel(option));
        var missing = [];
        if (!d.facts.proof) missing.push('Add a call log or other contact so we know we reached the customer.');
        if (!d.facts.connected) missing.push('Cancelled is only for customers we spoke with. Mark this lead Non-Responsive instead.');
        if (d.facts.booking) missing.push('This lead already has a booking. Cancel the booking instead.');
        if (!questionsReady(needs)) missing.push('Answer the remaining questions above.');
        if (needs.attempts && d.facts.attempts < d.minAttempts) missing.push('Contact the customer at least ' + d.minAttempts + ' times. Recorded: ' + d.facts.attempts + ' of ' + d.minAttempts + '.');
        if ((d.callBack || []).indexOf(option) !== -1) missing.push('Use Future Customer and set a follow-up date.');
        if (!remarksReady()) missing.push('Write what happened, at least ' + (d.minRemark || 20) + ' characters.');
        if (missing.length) {
            missing.forEach(function (text) {
                $list.append($('<li class="text-danger">').text(text));
            });
            $('#lp-cancel-still').text('Still needed');
        } else {
            $list.append($('<li class="text-success">').text('Ready to cancel.'));
            $('#lp-cancel-still').text('Checks');
        }
        var prices = quoteLabels(option);
        $('#lp-cancel-quote-label').text(prices[0]);
        $('#lp-cancel-budget-label').text(prices[1]);
        var fees = feeLabels(option, needs);
        $('#lp-cancel-fee-type-label').text(fees[0]);
        $('#lp-cancel-fee-amount-label').text(fees[1]);
        $('#lp-cancel-delay').toggleClass('d-none', d.hours == null).text(d.hours == null ? '' : ('First contact took ' + d.hours + ' hours.'));
        renderActions();
        syncSave(needs);
        setTimeout(function () {
            $('#lp-cancel-followups .select2-container, #customerCancelModal .select2-container').css('width', '100%');
        }, 0);
    }
    $('#lp-cancel-add-provider').on('click', function () {
        newProviderRows.push({ provider_name: '', response: '', note: '' });
        $('#lp-cancel-provider-rows').empty();
        render();
    });
    $r.on('change select2:select', function () { setTimeout(render, 0); });
    $o.on('change select2:select', render);
    $('#lp-cancel-discussion, #lp-cancel-second-provider, #lp-cancel-quoted-by, #lp-cancel-fee-type, #lp-cancel-done-by, #lp-cancel-solved-by').on('change select2:select', render);
    $('#lp-cancel-followups').on('input change', 'input, textarea, select', render);
    $('#customer-cancel-remarks').on('input change', render);
    $('#customerCancelModal').on('shown.bs.modal', function () {
        $save.prop('disabled', true);
        setTimeout(render, 0);
    });
    snapshotCancelForm();
    $('#lp-cancel-budget-unknown').on('change', function () {
        $('#lp-cancel-budget').prop('disabled', this.checked);
        if (this.checked) $('#lp-cancel-budget').val('');
        render();
    }).trigger('change');
    $save.prop('disabled', true);
    render();
})();
</script>
@endpush
