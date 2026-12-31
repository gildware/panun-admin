@php
    $holdKind = $holdKind ?? 'customer';
    $isCustomerHold = $holdKind === 'customer';
    $holdReasons = $isCustomerHold ? ($holdReasons ?? collect()) : ($providerHoldReasons ?? collect());
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $holdFlows = $holdReasons->mapWithKeys(function ($reason) use ($C, $isCustomerHold) {
        $needs = $isCustomerHold
            ? fn (?string $option) => $C::holdNeeds($reason->code, $option)
            : fn (?string $option) => $C::providerHoldNeeds($reason->code, $option);
        $flows = ['' => $needs(null)];
        foreach ($reason->options ?? [] as $option) {
            $flows[$option->name] = $needs($option->name);
        }

        return [(string) $reason->id => $flows];
    });
    $facts = [];
    if ($isCustomerHold) {
        $facts = app(\Modules\LeadManagement\Services\LeadEvidenceService::class)->facts($lead);
    }
    $prefix = $isCustomerHold ? 'lp-hold' : 'lp-provider-hold';
    $modalId = $isCustomerHold ? 'customerHoldModal' : 'providerHoldModal';
    $ruleData = [
        'kind' => $holdKind,
        'prefix' => $prefix,
        'modal' => '#'.$modalId,
        'facts' => [
            'proof' => (bool) ($facts['proof'] ?? true),
            'connected' => (bool) ($facts['connected_customer'] ?? true),
            'attempts' => (int) ($facts['customer_attempts'] ?? 0),
        ],
        'minAttempts' => (int) config('leadmanagement.progress.min_customer_attempts', 3),
        'minRemark' => (int) config('leadmanagement.progress.min_remark_chars', 20),
        'reasons' => $holdReasons->mapWithKeys(fn ($r) => [(string) $r->id => ['code' => $r->code, 'description' => $r->description]]),
        'flows' => $holdFlows,
        'family' => $C::HOLD_OPTION_FAMILY,
        'quotes' => $C::HOLD_OPTION_QUOTES,
        'paymentTypes' => $C::HOLD_PAYMENT_TYPES,
        'quotedPrice' => $isCustomerHold ? (optional($leadProgress['progress'] ?? null)->quoted_price ? (float) $leadProgress['progress']->quoted_price : '') : '',
        'quoteNotNeeded' => $isCustomerHold && ! empty($leadProgress['progress'])
            && app(\Modules\LeadManagement\Services\LeadProgressService::class)->progressQuoteNotNeeded($leadProgress['progress']),
        'customerNote' => $isCustomerHold && ! empty($leadProgress['progress'])
            ? app(\Modules\LeadManagement\Services\LeadProgressService::class)->progressCustomerPriceNote($leadProgress['progress'])
            : '',
    ];
@endphp
<div id="{{ $prefix }}-followups" class="d-none">
    @if($isCustomerHold && (!empty($ruleData['quotedPrice']) || !empty($ruleData['customerNote'])))
        <div class="lp-saved-recap">
            @if(!empty($ruleData['quotedPrice']))
                <div class="lp-saved-recap__item">
                    <span>Quoted price</span>
                    <strong>₹{{ $ruleData['quotedPrice'] }}</strong>
                </div>
            @endif
            @if(!empty($ruleData['customerNote']))
                <div class="lp-saved-recap__item">
                    <span>Customer said</span>
                    <strong>{{ $ruleData['customerNote'] }}</strong>
                </div>
            @endif
        </div>
    @endif
    <div id="{{ $prefix }}-said-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-said" id="{{ $prefix }}-said-label">What did they say?</label>
        <input id="{{ $prefix }}-said" class="form-control" maxlength="255" data-hold-answer="said" placeholder="Write what was said">
    </div>
    <div id="{{ $prefix }}-waiting-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-waiting-on">What is the customer waiting on?</label>
        <input id="{{ $prefix }}-waiting-on" class="form-control" maxlength="255" data-hold-answer="waiting_on" placeholder="Decision, quote, family, or budget">
    </div>
    <div id="{{ $prefix }}-who-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-who" id="{{ $prefix }}-who-label">Who is deciding with the customer?</label>
        <input id="{{ $prefix }}-who" class="form-control" maxlength="255" data-hold-answer="who_deciding" placeholder="Name of the person or company">
    </div>
    <div id="{{ $prefix }}-price" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="{{ $prefix }}-quote">How much did we offer? (₹)</label>
            <input type="number" min="0" id="{{ $prefix }}-quote" class="form-control" data-hold-answer="quoted_price">
        </div>
        <div class="col-6">
            <label class="form-label" for="{{ $prefix }}-budget">How much did the customer say they can pay? (₹)</label>
            <input type="number" min="0" id="{{ $prefix }}-budget" class="form-control" data-hold-answer="customer_budget">
        </div>
        <div class="col-12">
            <label class="small"><input type="checkbox" class="form-check-input me-1" id="{{ $prefix }}-budget-unknown" data-hold-answer="budget_unknown" value="1"> Customer only said it was out of budget</label>
        </div>
    </div>
    <div id="{{ $prefix }}-provider-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-provider">Which provider are we waiting on?</label>
        <input id="{{ $prefix }}-provider" class="form-control" maxlength="255" data-hold-answer="provider_name" placeholder="Provider name">
    </div>
    <div id="{{ $prefix }}-provider-said-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-provider-said">What did the provider say?</label>
        <input id="{{ $prefix }}-provider-said" class="form-control" maxlength="255" data-hold-answer="provider_said" placeholder="What the provider said">
    </div>
    <div id="{{ $prefix }}-provider-reply-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-provider-reply">When did the provider say they would respond?</label>
        <input type="datetime-local" id="{{ $prefix }}-provider-reply" class="form-control" data-hold-answer="provider_reply_at">
    </div>
    <div id="{{ $prefix }}-blocker-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-blocker">What is blocking the job?</label>
        <input id="{{ $prefix }}-blocker" class="form-control" maxlength="255" data-hold-answer="blocker" placeholder="Site, parts, permission, or other work">
    </div>
    <div id="{{ $prefix }}-ready-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-ready">When will the job be ready?</label>
        <input type="datetime-local" id="{{ $prefix }}-ready" class="form-control" data-hold-answer="ready_at">
    </div>
    <div id="{{ $prefix }}-payment" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label" for="{{ $prefix }}-payment-type">Which payment are we waiting for?</label>
            <select id="{{ $prefix }}-payment-type" class="form-control js-select" data-dropdown-parent="#{{ $modalId }}" data-hold-answer="payment_type">
                <option value="">Select</option>
                @foreach($C::HOLD_PAYMENT_TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-6">
            <label class="form-label" for="{{ $prefix }}-payment-amount">How much did we ask them to pay? (₹)</label>
            <input type="number" min="0" id="{{ $prefix }}-payment-amount" class="form-control" data-hold-answer="payment_amount">
        </div>
    </div>
    <div id="{{ $prefix }}-pay-at-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-pay-at">When did the customer say they would pay?</label>
        <input type="datetime-local" id="{{ $prefix }}-pay-at" class="form-control" data-hold-answer="pay_at">
    </div>
    <div id="{{ $prefix }}-away-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-away">When will the customer be back?</label>
        <input type="datetime-local" id="{{ $prefix }}-away" class="form-control" data-hold-answer="away_until">
    </div>
    <div id="{{ $prefix }}-busy-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-busy">When will the provider be free?</label>
        <input type="datetime-local" id="{{ $prefix }}-busy" class="form-control" data-hold-answer="busy_until">
    </div>
    <div id="{{ $prefix }}-docs-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-docs">Which documents or checks are we waiting for?</label>
        <input id="{{ $prefix }}-docs" class="form-control" maxlength="255" data-hold-answer="docs_needed" placeholder="ID, photos, or verification">
    </div>
    <div id="{{ $prefix }}-callback-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-callback" id="{{ $prefix }}-callback-label">When should we call, or when will they call back?</label>
        <input type="datetime-local" id="{{ $prefix }}-callback" class="form-control" data-hold-answer="callback_at">
    </div>
    <div id="{{ $prefix }}-last-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-last" id="{{ $prefix }}-last-label">When did we last speak with them?</label>
        <input type="datetime-local" id="{{ $prefix }}-last" class="form-control" data-hold-answer="last_spoke_at">
    </div>
    <div id="{{ $prefix }}-followup-wrap" class="mb-3 d-none">
        <label class="form-label" for="{{ $prefix }}-followup">When should we follow up?</label>
        <input type="datetime-local" id="{{ $prefix }}-followup" class="form-control">
    </div>
</div>
<div class="mb-0 d-none" id="{{ $prefix }}-remarks-wrap">
    <label class="form-label" for="{{ $prefix }}-remarks">Write what happened</label>
    <textarea id="{{ $prefix }}-remarks" class="form-control" rows="3" maxlength="1000" placeholder="Explain in a sentence or two (at least 20 characters)"></textarea>
</div>
<div class="lead-status-modal__panel mt-3 d-none" id="{{ $prefix }}-close-panel">
    <div class="small mb-1">This lead will stay open and leave the active pending queue until the follow-up time.</div>
    <div id="{{ $prefix }}-desc" class="small text-muted mb-2 d-none"></div>
    <div class="small fw-semibold mb-1" id="{{ $prefix }}-still">Still needed</div>
    <ul id="{{ $prefix }}-checks" class="list-unstyled small mb-0"></ul>
    <div id="{{ $prefix }}-actions" class="lead-status-modal__pills d-none"></div>
</div>
@push('script')
<script>
(function () {
    var d = @json($ruleData);
    var p = d.prefix;
    var $r = $('#' + (d.kind === 'customer' ? 'customer-hold-reason-id' : 'provider-hold-reason-id'));
    var $o = $('#' + (d.kind === 'customer' ? 'customer-hold-reason-id-option' : 'provider-hold-reason-id-option'));
    var $save = $('#' + (d.kind === 'customer' ? 'customer-hold-save-btn' : 'provider-hold-save-btn'));
    if (!$r.length) return;
    function filled(id) {
        var el = document.getElementById(id);
        return !!(el && String(el.value || '').trim());
    }
    function optionName() {
        return $o.val() ? $.trim($o.find('option:selected').text()) : '';
    }
    function optionReady() {
        var wrap = document.getElementById((d.kind === 'customer' ? 'customer-hold-reason-id-option-wrap' : 'provider-hold-reason-id-option-wrap'));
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
    function saidLabel(code) {
        if (d.kind === 'provider') {
            if (code === 'provider_busy') return 'What did the provider say about being busy?';
            if (code === 'waiting_docs') return 'What is still missing?';
            if (code === 'not_reached') return 'What happened when we tried to reach the provider?';
            if (code === 'waiting_callback') return 'What did the provider say about calling back?';
            return 'What did the provider say?';
        }
        if (code === 'waiting_decision') return 'What did the customer say about deciding?';
        if (code === 'waiting_provider') return 'What are we waiting for from the provider?';
        if (code === 'job_not_ready') return 'What did the customer say about the job not being ready?';
        if (code === 'waiting_payment') return 'What did the customer say about paying?';
        if (code === 'not_reached') return 'What happened when we tried to reach the customer?';
        return 'What did the customer say?';
    }
    function whoLabel(option) {
        if (inList(d.quotes, option)) return 'Who else is the customer comparing?';
        return 'Who is deciding with the customer?';
    }
    function remarksReady() {
        return (($('#' + p + '-remarks').val() || '').toString().trim().length) >= (d.minRemark || 20);
    }
    function followupReady() {
        var raw = ($('#' + p + '-followup').val() || '').toString();
        if (!raw) return false;
        var at = new Date(raw);
        return !isNaN(at.getTime()) && at.getTime() > Date.now();
    }
    function questionsReady(needs) {
        if (needs.said && !filled(p + '-said')) return false;
        if (needs.waiting_on && !filled(p + '-waiting-on')) return false;
        if (needs.who_deciding && !filled(p + '-who')) return false;
        if (needs.price && !d.quoteNotNeeded) {
            if (!filled(p + '-quote')) return false;
            if (!$('#' + p + '-budget-unknown').is(':checked') && !filled(p + '-budget') && !(d.customerNote || '').toString().trim()) return false;
        }
        if (needs.provider && !filled(p + '-provider')) return false;
        if (needs.provider_said && !filled(p + '-provider-said')) return false;
        if (needs.provider_reply_at && !filled(p + '-provider-reply')) return false;
        if (needs.blocker && !filled(p + '-blocker')) return false;
        if (needs.ready_at && !filled(p + '-ready')) return false;
        if (needs.payment && (!filled(p + '-payment-type') || !filled(p + '-payment-amount'))) return false;
        if (needs.pay_at && !filled(p + '-pay-at')) return false;
        if (needs.away_until && !filled(p + '-away')) return false;
        if (needs.busy_until && !filled(p + '-busy')) return false;
        if (needs.docs_needed && !filled(p + '-docs')) return false;
        if (needs.callback_at && !filled(p + '-callback')) return false;
        if (needs.last_spoke && !filled(p + '-last')) return false;
        if (needs.followup && !followupReady()) return false;
        return true;
    }
    function formReady(needs) {
        if (!$r.val() || !optionReady()) return false;
        if (!remarksReady()) return false;
        if (d.kind === 'customer') {
            if (!d.facts.proof) return false;
            if (needs.connected_required && !d.facts.connected) return false;
            if (needs.attempts && !d.facts.connected) return false;
        }
        return questionsReady(needs);
    }
    function collectAnswers() {
        var answers = {};
        $('#' + p + '-followups [data-hold-answer]').each(function () {
            var $el = $(this);
            if ($el.closest('.d-none').length) return;
            var key = $el.data('hold-answer');
            var val = $el.is(':checkbox') ? ($el.is(':checked') ? '1' : '') : ($el.val() || '').toString().trim();
            if (key && val) answers[key] = val;
        });
        return answers;
    }
    function resetForm() {
        $('#' + p + '-followups').find('input, select, textarea').each(function () {
            var $el = $(this);
            if ($el.is(':checkbox')) $el.prop('checked', false);
            else $el.val('');
            if ($el.data('select2')) $el.trigger('change.select2');
        });
        $('#' + p + '-remarks').val('');
        $('#' + p + '-budget').prop('disabled', false);
        $save.prop('disabled', true);
    }
    function leaveHoldThen(openFn) {
        var modal = document.getElementById(d.kind === 'customer' ? 'customerHoldModal' : 'providerHoldModal');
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
    function renderActions() {
        var $box = $('#' + p + '-actions').empty();
        var show = false;
        if (d.kind === 'customer' && !d.facts.proof) {
            show = true;
            $box.append($('<button type="button" class="lead-status-modal__pill">').text('Add call log').on('click', function () {
                leaveHoldThen(function () { showModal('addCallLogModal'); });
            }));
        }
        if (d.kind === 'customer' && !d.facts.connected) {
            show = true;
            $box.append($('<button type="button" class="lead-status-modal__pill lead-status-modal__pill--warn">').text('Mark as Non-Responsive').on('click', function () {
                leaveHoldThen(function () { showModal('leadNonResponsiveModal'); });
            }));
        }
        $box.toggleClass('d-none', !show);
    }
    function render() {
        var reason = d.reasons[$r.val()] || {};
        var option = optionName();
        var ready = !!$r.val() && optionReady();
        var needs = ready ? currentFlow() : {};
        $('#' + p + '-followups').toggleClass('d-none', !ready);
        $('#' + p + '-remarks-wrap').toggleClass('d-none', !ready);
        $('#' + p + '-close-panel').toggleClass('d-none', !ready);
        $('#' + p + '-desc').text(reason.description || '').toggleClass('d-none', !reason.description);
        $('#' + p + '-said-wrap').toggleClass('d-none', !needs.said);
        $('#' + p + '-said-label').text(saidLabel(reasonCode()));
        $('#' + p + '-waiting-wrap').toggleClass('d-none', !needs.waiting_on);
        $('#' + p + '-who-wrap').toggleClass('d-none', !needs.who_deciding);
        $('#' + p + '-who-label').text(whoLabel(option));
        $('#' + p + '-price').toggleClass('d-none', !needs.price || !!d.quoteNotNeeded);
        if (needs.price && d.quotedPrice && !filled(p + '-quote')) $('#' + p + '-quote').val(d.quotedPrice);
        if (needs.price && (d.customerNote || '').toString().trim() && !filled(p + '-budget')) $('#' + p + '-budget-unknown').prop('checked', true);
        if (needs.price && d.quotedPrice) $('#' + p + '-quote').closest('.col-6').addClass('d-none');
        if (needs.price && (d.customerNote || '').toString().trim()) {
            $('#' + p + '-budget').closest('.col-6').addClass('d-none');
            $('#' + p + '-budget-unknown').closest('.col-12').addClass('d-none');
        }
        $('#' + p + '-provider-wrap').toggleClass('d-none', !needs.provider);
        $('#' + p + '-provider-said-wrap').toggleClass('d-none', !needs.provider_said);
        $('#' + p + '-provider-reply-wrap').toggleClass('d-none', !needs.provider_reply_at);
        $('#' + p + '-blocker-wrap').toggleClass('d-none', !needs.blocker);
        $('#' + p + '-ready-wrap').toggleClass('d-none', !needs.ready_at);
        $('#' + p + '-payment').toggleClass('d-none', !needs.payment);
        $('#' + p + '-pay-at-wrap').toggleClass('d-none', !needs.pay_at);
        $('#' + p + '-away-wrap').toggleClass('d-none', !needs.away_until);
        $('#' + p + '-busy-wrap').toggleClass('d-none', !needs.busy_until);
        $('#' + p + '-docs-wrap').toggleClass('d-none', !needs.docs_needed);
        $('#' + p + '-callback-wrap').toggleClass('d-none', !needs.callback_at);
        $('#' + p + '-callback-label').text(reasonCode() === 'waiting_callback' ? 'When did the provider say they would call back?' : 'When did the provider ask us to call?');
        $('#' + p + '-last-wrap').toggleClass('d-none', !needs.last_spoke);
        $('#' + p + '-last-label').text(d.kind === 'provider' ? 'When did we last speak with the provider?' : 'When did we last speak with the customer?');
        $('#' + p + '-followup-wrap').toggleClass('d-none', !needs.followup);
        var $list = $('#' + p + '-checks').empty();
        if (!ready) {
            $('#' + p + '-actions').addClass('d-none').empty();
            $save.prop('disabled', true);
            return;
        }
        var missing = [];
        if (d.kind === 'customer' && !d.facts.proof) missing.push('Add a call log or other contact so we know we reached the customer.');
        if (d.kind === 'customer' && needs.connected_required && !d.facts.connected) missing.push('Put on hold is only for customers we spoke with. Mark this lead Non-Responsive instead.');
        if (d.kind === 'customer' && needs.attempts && !d.facts.connected) missing.push('The customer was never connected. Mark this lead Non-Responsive instead.');
        if (!questionsReady(needs)) missing.push('Answer the remaining questions above.');
        if (!remarksReady()) missing.push('Write what happened, at least ' + (d.minRemark || 20) + ' characters.');
        if (missing.length) {
            missing.forEach(function (text) { $list.append($('<li class="text-danger">').text(text)); });
            $('#' + p + '-still').text('Still needed');
        } else {
            $list.append($('<li class="text-success">').text('Ready to put on hold.'));
            $('#' + p + '-still').text('Checks');
        }
        renderActions();
        $save.prop('disabled', !formReady(needs));
        setTimeout(function () {
            $(d.modal + ' .select2-container').css('width', '100%');
        }, 0);
    }
    window[d.kind === 'customer' ? 'resetCustomerHoldForm' : 'resetProviderHoldForm'] = resetForm;
    window[d.kind === 'customer' ? 'collectCustomerHoldCapture' : 'collectProviderHoldCapture'] = function () {
        return {
            hold_followup_at: ($('#' + p + '-followup').val() || ''),
            hold_answers: JSON.stringify(collectAnswers()),
            remarks: ($('#' + p + '-remarks').val() || '').toString()
        };
    };
    $r.on('change select2:select', function () { setTimeout(render, 0); });
    $o.on('change select2:select', render);
    $('#' + p + '-payment-type').on('change select2:select', render);
    $('#' + p + '-followups').on('input change', 'input, textarea, select', render);
    $('#' + p + '-remarks').on('input change', render);
    $('#' + p + '-budget-unknown').on('change', function () {
        $('#' + p + '-budget').prop('disabled', this.checked);
        if (this.checked) $('#' + p + '-budget').val('');
        render();
    });
    $(d.modal).on('shown.bs.modal', function () {
        $save.prop('disabled', true);
        setTimeout(render, 0);
    });
    $save.prop('disabled', true);
    render();
})();
</script>
@endpush
