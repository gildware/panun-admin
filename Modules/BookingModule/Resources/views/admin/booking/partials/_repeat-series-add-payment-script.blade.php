<script>
    "use strict";

    var pkAdminAdvanceMethodConfig = @json(\Modules\BookingModule\Services\AdminCompanyInflowPaymentService::fieldConfigMapFromGroups($advancePaymentMethodGroups ?? \Modules\BookingModule\Services\AdminCompanyInflowPaymentService::advanceMethodGroups()));

    function pkApmDynInitialVal(f, $form, useInitial) {
        if (!useInitial) {
            return '';
        }
        if (f.input_name === 'advance_transaction_id') {
            var $el = $form.find('input[name="advance_transaction_id"]');
            return $el.length ? String($el.val() || '') : '';
        }
        var m = String(f.input_name || '').match(/^advance_method_fields\[([^\]]+)\]$/);
        if (m) {
            var $el2 = $form.find('[name="advance_method_fields[' + m[1] + ']"]');
            return $el2.length ? String($el2.val() || '') : '';
        }
        return '';
    }

    function pkApmRenderDynamic($scope, selectedKey, $form, opts) {
        opts = opts || {};
        var useInitial = !!opts.useInitial;
        var $box = $scope.find('.pk-apm-dynamic-fields');
        $box.empty();
        if (!selectedKey || !pkAdminAdvanceMethodConfig[selectedKey]) {
            return;
        }
        var cfg = pkAdminAdvanceMethodConfig[selectedKey];
        var fields = cfg.fields || [];
        fields.forEach(function (f) {
            var fid = 'pkdyn-' + String(f.name || '').replace(/[^a-zA-Z0-9_-]/g, '_') + '-' + String($scope.data('pk-apm-instance') || 'x');
            var val = pkApmDynInitialVal(f, $form, useInitial);
            var $col = $('<div class="col-md-6"></div>');
            var $grp = $('<div class="mb-0"></div>');
            var req = !!f.required;
            var $label = $('<label class="form-label" for="' + fid + '"></label>');
            $label.text(f.label || '');
            if (req) {
                $label.append(' <span class="text-danger">*</span>');
            }
            var $input = $('<input type="text" class="form-control" autocomplete="off">')
                .attr('id', fid)
                .attr('name', f.input_name || '')
                .attr('placeholder', f.placeholder || '')
                .val(val);
            if (req) {
                $input.attr('required', 'required');
            }
            $grp.append($label).append($input);
            $col.append($grp);
            $box.append($col);
        });
    }

    function pkApmTier2Visibility($scope) {
        var t1 = $scope.find('.pk-apm-tier1:checked').val();
        $scope.find('.pk-apm-tier2-digital-wrap').toggleClass('d-none', t1 !== 'digital');
        $scope.find('.pk-apm-tier2-offline-wrap').toggleClass('d-none', t1 !== 'offline');
    }

    function pkApmUpdateHidden($scope) {
        var t1 = $scope.find('.pk-apm-tier1:checked').val();
        var $h = $scope.find('.pk-apm-hidden');
        var v = '';
        if (t1 === 'cas') {
            v = 'cash_after_service';
        } else if (t1 === 'digital') {
            v = ($scope.find('.pk-apm-tier2-digital:checked').val() || '').trim();
        } else if (t1 === 'offline') {
            v = ($scope.find('.pk-apm-tier2-offline:checked').val() || '').trim();
        }
        $h.val(v);
    }

    function pkApmSync($scope, $form, opts) {
        opts = opts || {};
        pkApmUpdateHidden($scope);
        var v = ($scope.find('.pk-apm-hidden').val() || '').trim();
        pkApmRenderDynamic($scope, v, $form, { useInitial: !!opts.hydrateFromInitial });
    }

    function pkApmInitScope($scope, $form) {
        $scope.find('.pk-apm-tier1').off('change.pkApm').on('change.pkApm', function (e, payload) {
            var hydrate = payload && payload.hydrateFromInitial;
            if (!hydrate) {
                $scope.find('.pk-apm-tier2-digital').prop('checked', false);
                $scope.find('.pk-apm-tier2-offline').prop('checked', false);
            }
            var t1 = $scope.find('.pk-apm-tier1:checked').val();
            pkApmTier2Visibility($scope);
            if (!hydrate && t1 === 'digital' && $scope.find('.pk-apm-tier2-digital').length === 1) {
                $scope.find('.pk-apm-tier2-digital').first().prop('checked', true);
            }
            if (!hydrate && t1 === 'offline' && $scope.find('.pk-apm-tier2-offline').length === 1) {
                $scope.find('.pk-apm-tier2-offline').first().prop('checked', true);
            }
            pkApmSync($scope, $form, { hydrateFromInitial: !!hydrate });
        });
        $scope.find('.pk-apm-tier2-digital, .pk-apm-tier2-offline').off('change.pkApm').on('change.pkApm', function (e, payload) {
            pkApmSync($scope, $form, { hydrateFromInitial: !!(payload && payload.hydrateFromInitial) });
        });
    }

    function pkApmBindForm($form) {
        $form.find('.pk-apm-scope').each(function () {
            var $scope = $(this);
            pkApmInitScope($scope, $form);
            pkApmTier2Visibility($scope);
            pkApmSync($scope, $form, {});
        });
    }

    function pkApmEscapeSelectorAttr(s) {
        return String(s || '').replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    }

    function pkApmBackfillCompanyInflowNoteIntoAdvanceFields($form) {
        var note = ($form.find('textarea[name="company_inflow_note"]').val() || '').trim();
        if (!note) {
            return;
        }
        var $cw = $form.find('.add-payment-company-inflow-wrap');
        var hv = ($cw.find('.pk-apm-hidden').first().val() || '').trim();
        if (!hv || !pkAdminAdvanceMethodConfig[hv]) {
            return;
        }
        var $tidInDyn = $cw.find('.pk-apm-dynamic-fields').find('input[name="advance_transaction_id"]');
        if ($tidInDyn.length && !($tidInDyn.val() || '').trim()) {
            $tidInDyn.val(note);
        }
        if (hv.indexOf('offline:') !== 0) {
            return;
        }
        var cfg = pkAdminAdvanceMethodConfig[hv];
        var fields = cfg.fields || [];
        var requiredFields = [];
        for (var i = 0; i < fields.length; i++) {
            if (fields[i].required && fields[i].input_name) {
                requiredFields.push(fields[i]);
            }
        }
        var txnLike = function (name) {
            return /transaction|trx|utr|reference|ref_no|ref_id|payment_id|receipt|voucher|txn|utr_no|upi/i.test(String(name || ''));
        };
        var filled = false;
        for (var j = 0; j < requiredFields.length; j++) {
            var f = requiredFields[j];
            if (!txnLike(f.name)) {
                continue;
            }
            var $inp = $cw.find('.pk-apm-dynamic-fields').find('[name="' + pkApmEscapeSelectorAttr(f.input_name) + '"]');
            if ($inp.length && !($inp.val() || '').trim()) {
                $inp.val(note);
                filled = true;
                break;
            }
        }
        if (!filled && requiredFields.length === 1) {
            var f1 = requiredFields[0];
            var $in1 = $cw.find('.pk-apm-dynamic-fields').find('[name="' + pkApmEscapeSelectorAttr(f1.input_name) + '"]');
            if ($in1.length && !($in1.val() || '').trim()) {
                $in1.val(note);
            }
        }
    }

    function toggleAddPaymentTransactionField($form) {
        var receivedBy = $form.find('input[name="received_by"]:checked').val();
        var $cw = $form.find('.add-payment-company-inflow-wrap');
        if (receivedBy === 'company') {
            $cw.removeClass('d-none');
            $cw.find('input, textarea, select').prop('disabled', false);
            pkApmBindForm($form);
            var $sc = $cw.find('.pk-apm-scope').first();
            if ($sc.length) {
                pkApmSync($sc, $form, {});
            }
        } else {
            $cw.addClass('d-none');
            $cw.find('input, textarea, select').prop('disabled', true);
        }
    }

    $(document).on('change', '.add-payment-form input[name="received_by"]', function () {
        toggleAddPaymentTransactionField($(this).closest('.add-payment-form'));
    });

    $(document).on('shown.bs.modal', '[id^="addPaymentModal-"]', function () {
        var $form = $(this).find('.add-payment-form');
        if ($form.length) {
            toggleAddPaymentTransactionField($form);
        }
    });

    $(document).on('hidden.bs.modal', '[id^="addPaymentModal-"]', function () {
        var $form = $(this).find('.add-payment-form');
        $form.find('.add-payment-modal-errors').addClass('d-none').empty();
        $form.find('button[type="submit"]').prop('disabled', false);
    });

    function repeatPaymentSubmitToken() {
        return 'pay-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    }

    $(document).off('submit.repeatSeriesPayment', '.add-payment-form').on('submit.repeatSeriesPayment', '.add-payment-form', function (e) {
        e.preventDefault();
        var $form = $(this);
        if ($form.data('paymentSubmitting')) {
            return false;
        }
        $form.data('paymentSubmitting', true);
        var $modal = $form.closest('.modal');
        var $errBox = $form.find('.add-payment-modal-errors');
        $errBox.addClass('d-none').empty();

        var dueAmount = parseFloat($form.attr('data-due-amount')) || 0;
        var amount = parseFloat($form.find('.add-payment-amount').val()) || 0;
        if (!amount || amount < 0.01) {
            $errBox.removeClass('d-none').html('<ul class="mb-0 ps-3"><li>{{ translate('Amount') }}: {{ translate('This field is required.') }}</li></ul>');
            return false;
        }
        if (dueAmount > 0 && amount > dueAmount) {
            $errBox.removeClass('d-none').html('<ul class="mb-0 ps-3"><li>{{ translate('Amount cannot exceed the due amount. Due amount') }}: ' + dueAmount.toFixed(2) + '</li></ul>');
            return false;
        }

        var receivedBy = $form.find('input[name="received_by"]:checked').val();
        var $cwWrap = $form.find('.add-payment-company-inflow-wrap');
        if (receivedBy === 'company') {
            $cwWrap.find('input, textarea, select').prop('disabled', false);
            $cwWrap.find('.pk-apm-hidden, .pk-apm-tier1, .pk-apm-tier2-digital, .pk-apm-tier2-offline').prop('disabled', false);
            var $sc = $cwWrap.find('.pk-apm-scope').first();
            if ($sc.length) {
                pkApmUpdateHidden($sc);
            }
            pkApmBackfillCompanyInflowNoteIntoAdvanceFields($form);
            var hv = ($cwWrap.find('.pk-apm-hidden').first().val() || '').trim();
            if (!hv) {
                $errBox.removeClass('d-none').html('<ul class="mb-0 ps-3"><li>{{ translate('Advance_payment_method_is_required_when_advance_amount_is_set') }}</li></ul>');
                return false;
            }
            var missingLabels = [];
            $cwWrap.find('.pk-apm-dynamic-fields').find('input[required], textarea[required], select[required]').filter(':enabled').filter(':visible').each(function () {
                var $inp = $(this);
                if (($inp.val() || '').trim()) {
                    return;
                }
                var fid = $inp.attr('id');
                var labelText = '';
                if (fid) {
                    var $lbl = $cwWrap.find('label[for="' + pkApmEscapeSelectorAttr(fid) + '"]');
                    labelText = ($lbl.text() || '').replace(/\s+/g, ' ').replace(/\s*\*+\s*$/, '').trim();
                }
                missingLabels.push(labelText || '{{ translate('Transaction_Reference_ID') }}');
            });
            if (missingLabels.length) {
                var escReq = function (t) { return $('<div/>').text(t).html(); };
                var reqMsg = '{{ translate('This field is required.') }}';
                var listHtml = missingLabels.map(function (t) {
                    return '<li>' + escReq(t) + ': ' + escReq(reqMsg) + '</li>';
                }).join('');
                $errBox.removeClass('d-none').html('<ul class="mb-0 ps-3">' + listHtml + '</ul>');
                return false;
            }
        } else {
            $cwWrap.find('input, textarea, select').prop('disabled', true);
        }

        var $btn = $form.find('button[type="submit"]');
        $btn.prop('disabled', true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        }).done(function (res) {
            var modalEl = $modal[0];
            if (modalEl && typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                var inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) {
                    inst.hide();
                }
            }
            if (res && res.message && typeof toastr !== 'undefined') {
                toastr.success(res.message);
            }
            location.reload();
        }).fail(function (xhr) {
            $form.data('paymentSubmitting', false);
            $form.find('input[name="submit_token"]').val(repeatPaymentSubmitToken());
            $btn.prop('disabled', false);
            var msgs = [];
            var payload = xhr.responseJSON;
            if (payload && payload.errors) {
                if (Array.isArray(payload.errors)) {
                    payload.errors.forEach(function (er) {
                        if (er && er.message) {
                            msgs.push(er.message);
                        } else if (typeof er === 'string') {
                            msgs.push(er);
                        }
                    });
                } else if (typeof payload.errors === 'object') {
                    Object.keys(payload.errors).forEach(function (k) {
                        var v = payload.errors[k];
                        if (Array.isArray(v)) {
                            v.forEach(function (m) {
                                msgs.push(m);
                            });
                        } else if (v) {
                            msgs.push(String(v));
                        }
                    });
                }
            }
            if (msgs.length === 0 && payload && payload.message) {
                msgs.push(payload.message);
            }
            if (msgs.length === 0) {
                msgs.push('{{ translate('Something went wrong. Please try again.') }}');
            }
            var esc = function (t) {
                return $('<div/>').text(t).html();
            };
            $errBox.removeClass('d-none').html('<ul class="mb-0 ps-3">' + msgs.map(function (m) {
                return '<li>' + esc(m) + '</li>';
            }).join('') + '</ul>');
        });

        return false;
    });
</script>
