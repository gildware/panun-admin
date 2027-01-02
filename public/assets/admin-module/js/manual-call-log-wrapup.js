(function ($) {
    'use strict';

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? (meta.getAttribute('content') || '') : '';
    }

    function notify(type, message) {
        if (typeof window.toastr !== 'undefined' && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
        } else if (message) {
            if (typeof window.adminAlert === 'function') {
                window.adminAlert(message);
            }
        }
    }

    function formatDateTimeLocal(dateObj) {
        var pad = function (n) { return n < 10 ? '0' + n : String(n); };
        return dateObj.getFullYear()
            + '-' + pad(dateObj.getMonth() + 1)
            + '-' + pad(dateObj.getDate())
            + 'T' + pad(dateObj.getHours())
            + ':' + pad(dateObj.getMinutes());
    }

    function formatFollowupForTemplate(rawVal) {
        var v = String(rawVal || '').trim();
        if (!v) return '';
        var d = new Date(v);
        if (isNaN(d.getTime())) return '';
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var hrs = d.getHours();
        var mins = d.getMinutes();
        var ampm = hrs >= 12 ? 'PM' : 'AM';
        var h12 = hrs % 12;
        if (h12 === 0) h12 = 12;
        return d.getDate() + ' ' + months[d.getMonth()] + ', ' + h12 + ':' + (mins < 10 ? '0' + mins : mins) + ' ' + ampm;
    }

    $(function () {
        var $modal = $('#addCallLogModal');
        var $form = $('#add-call-log-form');
        if (!$modal.length || !$form.length || $modal.data('mcl-bound') === 1) {
            return;
        }
        $modal.data('mcl-bound', 1);

        var providerSearchUrl = $modal.data('provider-search-url') || '';
        var $providerSelect = $('#call-log-provider-select');
        var $providerPreview = $('#call-log-provider-preview');
        var $currentRecording = $('#call-log-current-recording');
        var providerData = {};

        var labels = {
            addTitle: $form.data('label-add-title') || 'Add Call Log',
            editTitle: $form.data('label-edit-title') || 'Edit Call Log',
            addSubmit: $form.data('label-add-submit') || 'Add Call Log',
            editSubmit: $form.data('label-edit-submit') || 'Update',
            currentRecording: $form.data('label-current-recording') || 'Current recording',
            replaceRecording: $form.data('label-replace-recording') || 'Upload new recording to replace',
        };

        var mediumInput = document.getElementById('mcl-call-medium');
        var calledFromInput = document.getElementById('mcl-called-from-number');
        var directionInput = document.getElementById('mcl-call-direction');
        var callFormatInput = document.getElementById('mcl-call-format');
        var singlePanelEl = document.getElementById('mcl-single-panel');
        var confPanelEl = document.getElementById('mcl-conf-panel');
        var confJsonInput = document.getElementById('mcl-conf-participants-json');
        var confIncludeCustomerEl = document.getElementById('mcl-conf-include-customer');
        var confRowsEl = document.getElementById('mcl-conf-rows');
        var confCountBadgeEl = document.getElementById('mcl-conf-count-badge');
        var durationMinEl = document.getElementById('mcl-duration-min');
        var durationSecEl = document.getElementById('mcl-duration-sec');
        var callStatusBox = document.getElementById('mcl-call-status-box');
        var callStatusInput = document.getElementById('mcl-call-status');
        var remarksEl = document.getElementById('mcl-remarks');
        var remarksCountEl = document.getElementById('mcl-remarks-count');
        var remarksHintEl = document.getElementById('mcl-remarks-hint');
        var recordingInputEl = document.getElementById('call-log-recording-input');
        var recReqStarEl = document.getElementById('mcl-rec-req-star');
        var recBadgeEl = document.getElementById('mcl-rec-badge');
        var recHintEl = document.getElementById('mcl-rec-hint');
        var followupBox = document.getElementById('mcl-followup-box');
        var noFollowupEl = document.getElementById('mcl-no-followup');
        var followupRowEl = document.getElementById('mcl-followup-row');
        var noFollowupHintEl = document.getElementById('mcl-no-followup-hint');
        var closeRequiredEl = document.getElementById('mcl-close-required');
        var followupAtEl = document.getElementById('mcl-followup-at');
        var followupReasonEl = document.getElementById('mcl-followup-reason');
        var waReadonlyNote = document.getElementById('mcl-wa-readonly-note');
        var missingHintEl = document.getElementById('mcl-missing-hint');
        var submitBtn = document.getElementById('call-log-submit-btn');

        var hasExistingRecording = false;
        var staffOptions = [];
        try {
            var rawStaff = $modal.attr('data-staff-options') || '[]';
            var parsedStaff = JSON.parse(rawStaff);
            if (Array.isArray(parsedStaff)) staffOptions = parsedStaff;
        } catch (_e) {
            staffOptions = [];
        }
        var defaultCalledFrom = String($modal.attr('data-default-called-from') || '');
        var customerMeta = {
            name: String($modal.attr('data-customer-name') || 'Customer'),
            phone: String($modal.attr('data-customer-phone') || ''),
        };

        var waBox = document.getElementById('mcl-wa-box');
        var waModeInput = document.getElementById('mcl-wa-mode');
        var waSendTypeInput = document.getElementById('mcl-wa-send-type');
        var waAlreadyPane = document.getElementById('mcl-wa-already-pane');
        var waSendPane = document.getElementById('mcl-wa-send-pane');
        var waSkipPane = document.getElementById('mcl-wa-skip-pane');
        var waTextSubpane = document.getElementById('mcl-wa-text-subpane');
        var waTemplateSubpane = document.getElementById('mcl-wa-template-subpane');
        var waMessageEl = document.getElementById('mcl-wa-message');
        var waMsgCountEl = document.getElementById('mcl-wa-msg-count');
        var waDraftBtn = document.getElementById('mcl-wa-draft-btn');
        var waTemplateInput = document.getElementById('mcl-wa-template');
        var waTemplateLang = document.getElementById('mcl-wa-template-lang');
        var waTplSelected = document.getElementById('mcl-wa-tpl-selected');
        var waTplSelectedTitle = document.getElementById('mcl-wa-tpl-selected-title');
        var waTplSelectedMeta = document.getElementById('mcl-wa-tpl-selected-meta');
        var waTplChangeBtn = document.getElementById('mcl-wa-tpl-change-btn');
        var waTplPicker = document.getElementById('mcl-wa-tpl-picker');
        var waTplSearch = document.getElementById('mcl-wa-tpl-search');
        var waTplFullBtn = document.getElementById('mcl-wa-tpl-full-btn');
        var waTplListEl = document.getElementById('mcl-wa-tpl-list');
        var waTemplateStatus = document.getElementById('mcl-wa-template-status');
        var waCtxBarEl = document.getElementById('mcl-wa-ctx-bar');
        var waTemplateVars = document.getElementById('mcl-wa-template-vars');
        var waTemplatePreviewWrap = document.getElementById('mcl-wa-template-preview-wrap');
        var waTemplatePreview = document.getElementById('mcl-wa-template-preview');
        var waSkipCategory = document.getElementById('mcl-wa-skip-category');
        var waSkipDetails = document.getElementById('mcl-wa-skip-details');
        var waSkipDetailsReq = document.getElementById('mcl-wa-skip-details-req');

        var waTemplatesList = [];
        var waActiveTpl = null;
        var waActiveFilter = 'recommended';
        var waTplFullMode = false;
        var waTplExpandedKeys = {};
        var waVarContext = null;

        var waCtxJsonEl = document.getElementById('mcl-wa-template-context');
        var waCtxRaw = waCtxJsonEl ? (waCtxJsonEl.getAttribute('data-json') || waCtxJsonEl.textContent || '') : '';
        if (waCtxRaw) {
            try {
                waVarContext = JSON.parse(waCtxRaw);
            } catch (_e) {
                waVarContext = null;
            }
        }
        var waVarSelection = {
            bookingId: (waVarContext && waVarContext.active_booking_id) ? String(waVarContext.active_booking_id) : '',
            leadId: (waVarContext && waVarContext.active_lead_id) ? String(waVarContext.active_lead_id) : '',
        };

        function isEditMode() {
            return ($('#call-log-mode-input').val() || 'add') === 'edit';
        }

        function currentSource() {
            var v = mediumInput ? String(mediumInput.value || '').trim().toLowerCase() : 'whatsapp';
            if (v === 'direct' || v === 'direct_call') return 'direct';
            return 'whatsapp';
        }

        function currentFormat() {
            var v = callFormatInput ? String(callFormatInput.value || '').trim().toLowerCase() : 'single';
            return v === 'conference' ? 'conference' : 'single';
        }

        function currentPartyType() {
            return $('input[name="called_party_type"]:checked', $form).val() || 'customer';
        }

        function confCustomerIncluded() {
            return Boolean(confIncludeCustomerEl && confIncludeCustomerEl.checked);
        }

        function customerIsParticipant() {
            if (currentFormat() === 'conference') {
                return confCustomerIncluded();
            }
            return currentPartyType() === 'customer';
        }

        function isWaActiveNow() {
            return Boolean(
                waBox
                && waBox.getAttribute('data-wa-eligible') === '1'
                && !isEditMode()
                && customerIsParticipant()
            );
        }

        function requiresRecordingNow() {
            if (hasExistingRecording) return false;
            var status = callStatusInput ? String(callStatusInput.value || 'connected').trim() : 'connected';
            return currentSource() === 'direct' && status === 'connected';
        }

        function hasSelectedRecordingFile() {
            return Boolean(recordingInputEl && recordingInputEl.files && recordingInputEl.files.length > 0);
        }

        function updateCalledFromPresetChips() {
            if (!calledFromInput) return;
            var cur = String(calledFromInput.value || '').trim();
            $form[0].querySelectorAll('[data-mcl-from-preset]').forEach(function (btn) {
                var num = String(btn.getAttribute('data-mcl-from-preset') || '').trim();
                btn.classList.toggle('is-active', cur !== '' && cur === num);
            });
        }

        function destroyConfProviderSelects() {
            if (!confRowsEl) return;
            $(confRowsEl).find('.js-mcl-conf-provider').each(function () {
                if ($(this).data('select2')) {
                    $(this).select2('destroy');
                }
            });
        }

        function initConfProviderSelect($sel, preselectedId, preselectedName, preselectedPhone) {
            if (!$sel.length || !providerSearchUrl) return;
            if ($sel.data('select2')) {
                $sel.select2('destroy');
            }
            $sel.select2({
                width: '100%',
                allowClear: true,
                placeholder: 'Search provider by name or phone',
                ajax: {
                    url: providerSearchUrl,
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { q: params.term || '' };
                    },
                    processResults: function (data) {
                        (data.results || []).forEach(function (item) {
                            providerData[String(item.id)] = {
                                name: item.name || item.text || '',
                                phone: item.phone || '',
                            };
                        });
                        return data;
                    },
                    cache: true,
                },
                minimumInputLength: 0,
                minimumResultsForSearch: 0,
                dropdownParent: $modal,
            });

            $sel.off('change.mclConfProv').on('change.mclConfProv', function () {
                syncConferenceParticipants();
                evaluateForm();
            });

            $sel.off('select2:open.mclConfProv').on('select2:open.mclConfProv', function () {
                var search = document.querySelector('#addCallLogModal .select2-container--open .select2-search__field, .select2-container--open .select2-search__field');
                if (search) {
                    search.placeholder = 'Search provider by name or phone';
                    search.focus();
                }
            });

            if (preselectedId) {
                if (preselectedName) {
                    providerData[String(preselectedId)] = {
                        name: preselectedName,
                        phone: preselectedPhone || '',
                    };
                    var displayText = preselectedName + (preselectedPhone ? ' (' + preselectedPhone + ')' : '');
                    var opt = new Option(displayText, preselectedId, true, true);
                    $sel.append(opt).trigger('change');
                } else {
                    $.get(providerSearchUrl, { selected: preselectedId }, function (data) {
                        var match = (data.results || []).find(function (item) {
                            return String(item.id) === String(preselectedId);
                        });
                        if (match) {
                            providerData[String(match.id)] = {
                                name: match.name || '',
                                phone: match.phone || '',
                            };
                            var option = new Option(match.text, match.id, true, true);
                            $sel.append(option).trigger('change');
                        }
                    });
                }
            }
        }

        function addConferenceRow(type, initial) {
            if (!confRowsEl) return;
            initial = initial || {};
            var row = document.createElement('div');
            row.className = 'mcl-conf-row';
            row.setAttribute('data-conf-type', type);

            var badgeClass = type === 'staff' ? ' is-staff' : (type === 'other' ? ' is-other' : '');
            var badgeIcon = type === 'provider' ? 'engineering' : (type === 'staff' ? 'badge' : 'dialpad');
            var badgeLabel = type === 'provider' ? 'Provider' : (type === 'staff' ? 'Staff' : 'Other');

            var fieldsHtml = '';
            if (type === 'provider') {
                fieldsHtml = '<select class="form-control js-mcl-conf-provider js-select" data-dropdown-parent="#addCallLogModal"><option value="">Select Provider</option></select>';
            } else if (type === 'staff') {
                var optsHtml = '<option value="">Select staff member</option>';
                staffOptions.forEach(function (st) {
                    var label = st.name + (st.phone ? ' (' + st.phone + ')' : '');
                    var sel = String(initial.id || '') === String(st.id) ? ' selected' : '';
                    optsHtml += '<option value="' + escapeHtml(st.id) + '" data-name="' + escapeHtml(st.name) + '" data-phone="' + escapeHtml(st.phone || '') + '"' + sel + '>' + escapeHtml(label) + '</option>';
                });
                fieldsHtml = '<select class="form-select js-mcl-conf-staff js-select">' + optsHtml + '</select>';
            } else {
                fieldsHtml = '<div class="mcl-conf-row-other">'
                    + '<input type="text" class="form-control js-mcl-conf-other-name" maxlength="120" placeholder="Participant name" value="' + escapeHtml(initial.name || '') + '">'
                    + '<input type="text" class="form-control js-mcl-conf-other-phone" maxlength="32" placeholder="Phone number" value="' + escapeHtml(initial.phone || '') + '">'
                    + '</div>';
            }

            row.innerHTML = ''
                + '<span class="mcl-conf-row-badge' + badgeClass + '">'
                +   '<span class="material-icons" aria-hidden="true">' + badgeIcon + '</span>'
                +   '<span>' + badgeLabel + '</span>'
                + '</span>'
                + '<div class="mcl-conf-row-fields">' + fieldsHtml + '</div>'
                + '<button type="button" class="mcl-conf-remove" title="Remove participant" aria-label="Remove participant">'
                +   '<span class="material-icons" aria-hidden="true">close</span>'
                + '</button>';

            confRowsEl.appendChild(row);

            row.querySelector('.mcl-conf-remove').addEventListener('click', function () {
                var $p = $(row).find('.js-mcl-conf-provider');
                if ($p.length && $p.data('select2')) {
                    $p.select2('destroy');
                }
                row.remove();
                syncConferenceParticipants();
                evaluateForm();
            });

            if (type === 'provider') {
                initConfProviderSelect($(row).find('.js-mcl-conf-provider'), initial.id || '', initial.name || '', initial.phone || '');
            } else if (type === 'staff') {
                row.querySelector('.js-mcl-conf-staff').addEventListener('change', function () {
                    syncConferenceParticipants();
                    evaluateForm();
                });
            } else {
                row.querySelector('.js-mcl-conf-other-name').addEventListener('input', function () {
                    syncConferenceParticipants();
                    evaluateForm();
                });
                row.querySelector('.js-mcl-conf-other-phone').addEventListener('input', function () {
                    syncConferenceParticipants();
                    evaluateForm();
                });
            }

            syncConferenceParticipants();
            evaluateForm();
        }

        function resetConferenceParticipants(list) {
            destroyConfProviderSelects();
            if (confRowsEl) confRowsEl.innerHTML = '';

            if (Array.isArray(list) && list.length > 0) {
                var hasCustomer = false;
                list.forEach(function (item) {
                    if (!item || typeof item !== 'object') return;
                    var t = String(item.type || '').toLowerCase();
                    if (t === 'customer') {
                        hasCustomer = true;
                    } else if (t === 'provider' || t === 'staff' || t === 'other') {
                        addConferenceRow(t, item);
                    }
                });
                if (confIncludeCustomerEl) {
                    confIncludeCustomerEl.checked = hasCustomer;
                }
            } else {
                // Default Conference setup: Customer + 1 Provider row ready to pick
                if (confIncludeCustomerEl) {
                    confIncludeCustomerEl.checked = true;
                }
                addConferenceRow('provider', {});
            }

            syncConferenceParticipants();
        }

        function syncConferenceParticipants() {
            var participants = [];
            var hasIncompleteRow = false;

            if (confIncludeCustomerEl) {
                var toggleLabel = confIncludeCustomerEl.closest('.mcl-conf-customer-toggle');
                var tagEl = toggleLabel ? toggleLabel.querySelector('.mcl-conf-customer-tag') : null;
                if (toggleLabel) toggleLabel.classList.toggle('is-off', !confIncludeCustomerEl.checked);
                if (tagEl) tagEl.textContent = confIncludeCustomerEl.checked ? 'Included' : 'Not included';
                if (confIncludeCustomerEl.checked) {
                    participants.push({
                        type: 'customer',
                        id: null,
                        name: customerMeta.name,
                        phone: customerMeta.phone,
                    });
                }
            }

            if (confRowsEl) {
                confRowsEl.querySelectorAll('.mcl-conf-row').forEach(function (row) {
                    var type = row.getAttribute('data-conf-type') || '';
                    if (type === 'provider') {
                        var $sel = $(row).find('.js-mcl-conf-provider');
                        var pid = String($sel.val() || '').trim();
                        if (!pid) {
                            hasIncompleteRow = true;
                            return;
                        }
                        var meta = providerData[pid] || {};
                        var text = ($sel.find('option:selected').text() || '').trim();
                        participants.push({
                            type: 'provider',
                            id: pid,
                            name: meta.name || text || 'Provider',
                            phone: meta.phone || '',
                        });
                    } else if (type === 'staff') {
                        var selEl = row.querySelector('.js-mcl-conf-staff');
                        var uid = selEl ? String(selEl.value || '').trim() : '';
                        if (!uid) {
                            hasIncompleteRow = true;
                            return;
                        }
                        var opt = selEl.options[selEl.selectedIndex];
                        participants.push({
                            type: 'staff',
                            id: uid,
                            name: opt ? (opt.getAttribute('data-name') || opt.textContent || 'Staff') : 'Staff',
                            phone: opt ? (opt.getAttribute('data-phone') || '') : '',
                        });
                    } else if (type === 'other') {
                        var nEl = row.querySelector('.js-mcl-conf-other-name');
                        var pEl = row.querySelector('.js-mcl-conf-other-phone');
                        var oName = nEl ? String(nEl.value || '').trim() : '';
                        var oPhone = pEl ? String(pEl.value || '').trim() : '';
                        if (!oName || !oPhone) {
                            hasIncompleteRow = true;
                            return;
                        }
                        participants.push({
                            type: 'other',
                            id: null,
                            name: oName,
                            phone: oPhone,
                        });
                    }
                });
            }

            if (confJsonInput) {
                confJsonInput.value = JSON.stringify(participants);
            }

            if (confCountBadgeEl) {
                var count = participants.length;
                if (count >= 2 && !hasIncompleteRow) {
                    confCountBadgeEl.textContent = count + ' participants ✓';
                    confCountBadgeEl.classList.remove('is-need');
                } else {
                    confCountBadgeEl.textContent = count + ' / 2 min';
                    confCountBadgeEl.classList.add('is-need');
                }
            }

            return {
                participants: participants,
                hasIncompleteRow: hasIncompleteRow,
            };
        }

        function setCallFormat(key, preserveExistingRows) {
            if (!callFormatInput) return;
            var val = (key === 'conference') ? 'conference' : 'single';
            callFormatInput.value = val;
            $form[0].querySelectorAll('[data-mcl-format]').forEach(function (btn) {
                var active = btn.getAttribute('data-mcl-format') === val;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            if (singlePanelEl) singlePanelEl.hidden = val === 'conference';
            if (confPanelEl) confPanelEl.hidden = val !== 'conference';

            if (val === 'conference') {
                destroyProviderSelect2();
                if (!preserveExistingRows && confRowsEl && confRowsEl.children.length === 0) {
                    resetConferenceParticipants(null);
                } else {
                    syncConferenceParticipants();
                }
            } else {
                destroyConfProviderSelects();
                togglePartyPanels();
            }

            syncWaVisibility();
            evaluateForm();
        }

        function waHelper() {
            return window.WaTemplateVarsHelper || null;
        }

        function waHelperOpts() {
            var liveCallback = followupAtEl ? formatFollowupForTemplate(followupAtEl.value) : '';
            var liveOverrides = {};
            if (liveCallback) {
                liveOverrides.callback_time = { value: liveCallback, source: 'Follow-up input' };
            }
            return {
                selection: waVarSelection,
                liveOverrides: liveOverrides,
                fallback: {
                    contactName: waBox ? (waBox.getAttribute('data-wa-customer-name') || '') : '',
                    serviceName: waBox ? (waBox.getAttribute('data-wa-service-name') || '') : '',
                    callbackTime: waBox ? (waBox.getAttribute('data-wa-callback-time') || '') : '',
                    phone: waBox ? (waBox.getAttribute('data-wa-phone') || '') : '',
                },
            };
        }

        function destroyProviderSelect2() {
            if ($providerSelect.length && $providerSelect.data('select2')) {
                $providerSelect.select2('destroy');
            }
        }

        function updateProviderPreview() {
            var selectedId = $providerSelect.val();
            var selected = selectedId ? providerData[String(selectedId)] : null;
            if (!selected || (!selected.name && !selected.phone)) {
                $providerPreview.addClass('d-none').text('');
                return;
            }
            var parts = [];
            if (selected.name) parts.push(selected.name);
            if (selected.phone) parts.push(selected.phone);
            $providerPreview.removeClass('d-none').text(parts.join(' · '));
        }

        function initProviderSelect2() {
            if (!$providerSelect.length || !providerSearchUrl) {
                return;
            }
            destroyProviderSelect2();
            var selected = $providerSelect.data('selected') || '';
            $providerSelect.select2({
                width: '100%',
                allowClear: true,
                placeholder: $providerSelect.data('placeholder') || '',
                ajax: {
                    url: providerSearchUrl,
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { q: params.term || '' };
                    },
                    processResults: function (data) {
                        (data.results || []).forEach(function (item) {
                            providerData[String(item.id)] = {
                                name: item.name || '',
                                phone: item.phone || '',
                            };
                        });
                        return data;
                    },
                    cache: true,
                },
                minimumInputLength: 0,
                minimumResultsForSearch: 0,
                dropdownParent: $modal,
            });

            $providerSelect.off('change.mclProvider').on('change.mclProvider', updateProviderPreview);

            $providerSelect.off('select2:open.mclProvider').on('select2:open.mclProvider', function () {
                var search = document.querySelector('#addCallLogModal .select2-container--open .select2-search__field, .select2-container--open .select2-search__field');
                if (search) {
                    search.placeholder = 'Search provider by name or phone';
                    search.focus();
                }
            });

            if (selected) {
                $.get(providerSearchUrl, { selected: selected }, function (data) {
                    var match = (data.results || []).find(function (item) {
                        return String(item.id) === String(selected);
                    });
                    if (match) {
                        providerData[String(match.id)] = {
                            name: match.name || '',
                            phone: match.phone || '',
                        };
                        var option = new Option(match.text, match.id, true, true);
                        $providerSelect.append(option).trigger('change');
                    }
                });
            }
        }

        function setCurrentRecording(hasRec, recordingName) {
            hasExistingRecording = Boolean(hasRec);
            if (!hasExistingRecording) {
                $currentRecording.addClass('d-none').text('');
                return;
            }
            var label = labels.currentRecording;
            if (recordingName) {
                label += ': ' + recordingName;
            }
            label += '. ' + labels.replaceRecording;
            $currentRecording.removeClass('d-none').text(label);
        }

        function setMedium(key) {
            if (!mediumInput) return;
            var val = (key === 'direct' || key === 'direct_call') ? 'direct' : 'whatsapp';
            mediumInput.value = val;
            $form[0].querySelectorAll('[data-mcl-medium]').forEach(function (btn) {
                var active = btn.getAttribute('data-mcl-medium') === val;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            evaluateForm();
        }

        function setDirection(key) {
            if (!directionInput) return;
            var val = key || 'outbound';
            directionInput.value = val;
            $form[0].querySelectorAll('[data-mcl-direction]').forEach(function (btn) {
                var active = btn.getAttribute('data-mcl-direction') === val;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        function allStatusDefaultRemarks() {
            if (!callStatusBox) return [];
            var list = [];
            callStatusBox.querySelectorAll('[data-mcl-call-status]').forEach(function (btn) {
                var txt = (btn.getAttribute('data-default-remark') || '').trim();
                if (txt && list.indexOf(txt) === -1) {
                    list.push(txt);
                }
            });
            return list;
        }

        function applyCallStatus(statusKey, userTriggered) {
            if (!callStatusBox || !callStatusInput) return;
            var key = statusKey || 'connected';
            var targetBtn = callStatusBox.querySelector('[data-mcl-call-status="' + key + '"]');
            if (!targetBtn) return;

            callStatusInput.value = key;
            callStatusBox.querySelectorAll('[data-mcl-call-status]').forEach(function (btn) {
                var active = btn === targetBtn;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            var defaultRemark = (targetBtn.getAttribute('data-default-remark') || '').trim();
            var defaultFollowup = (targetBtn.getAttribute('data-default-followup') || '').trim();
            var minRemarks = parseInt($form.attr('data-min-remarks') || '12', 10) || 12;
            var presets = allStatusDefaultRemarks();

            if (remarksEl) {
                var currentVal = (remarksEl.value || '').trim();
                var matchesPreset = presets.indexOf(currentVal) !== -1;

                if (defaultRemark) {
                    if (userTriggered && (currentVal === '' || matchesPreset || remarksEl.dataset.autofilled === '1' || currentVal.length < minRemarks)) {
                        remarksEl.value = defaultRemark;
                        remarksEl.dataset.autofilled = '1';
                    }
                } else if (userTriggered && (matchesPreset || remarksEl.dataset.autofilled === '1')) {
                    remarksEl.value = '';
                    remarksEl.dataset.autofilled = '0';
                }
            }

            if (remarksHintEl) {
                if (defaultRemark) {
                    remarksHintEl.textContent = remarksHintEl.getAttribute('data-hint-autofill')
                        || 'Autofilled from selected call status — edit or add details if needed.';
                } else {
                    remarksHintEl.textContent = remarksHintEl.getAttribute('data-hint-connected') || '';
                }
            }

            if (userTriggered && followupReasonEl && followupReasonEl.dataset.manualEdit !== '1') {
                if (defaultFollowup && (!followupReasonEl.value.trim() || followupReasonEl.dataset.autofilled === '1')) {
                    followupReasonEl.value = defaultFollowup;
                    followupReasonEl.dataset.autofilled = '1';
                } else if (!defaultFollowup && followupReasonEl.dataset.autofilled === '1') {
                    followupReasonEl.value = '';
                    followupReasonEl.dataset.autofilled = '0';
                }
            }

            if (waBox) {
                var preferred = key === 'connected' ? 'customer_call_followup_summary' : 'non_responsive_user';
                waBox.setAttribute('data-wa-preferred-template', preferred);
                if (userTriggered && waTemplatesList.length && !waActiveTpl) {
                    var found = waTemplatesList.find(function (t) {
                        return String(t.name || '').toLowerCase() === preferred;
                    });
                    if (found) selectWaTemplate(found, true);
                }
            }

            evaluateForm();
        }

        function togglePartyPanels() {
            var partyType = currentPartyType();
            $('.mcl-party-pill', $form).each(function () {
                var radio = this.querySelector('input[type="radio"]');
                this.classList.toggle('is-active', !!(radio && radio.checked));
            });
            $('.call-log-party-panel', $form).addClass('d-none');
            $('.call-log-party-panel--' + partyType, $form).removeClass('d-none');

            if (currentFormat() === 'single' && partyType === 'provider') {
                window.setTimeout(initProviderSelect2, 0);
            } else {
                destroyProviderSelect2();
                $providerPreview.addClass('d-none').text('');
            }

            syncWaVisibility();
            evaluateForm();
        }

        function syncWaVisibility() {
            if (!waBox) return;
            var active = isWaActiveNow();
            waBox.hidden = !active;
            if (active && waSendTypeInput && waSendTypeInput.value === 'template' && waModeInput && waModeInput.value === 'send') {
                loadWaTemplatesIfNeeded();
            }
        }

        function setWaMode(nextMode) {
            if (!waBox || !waModeInput) return;
            waModeInput.value = nextMode;
            waBox.querySelectorAll('[data-mcl-wa-switch]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-mcl-wa-switch') === nextMode);
            });
            if (waAlreadyPane) waAlreadyPane.hidden = nextMode !== 'already_sent';
            if (waSendPane) waSendPane.hidden = nextMode !== 'send';
            if (waSkipPane) waSkipPane.hidden = nextMode !== 'skip';
            if (nextMode === 'send' && waSendTypeInput && waSendTypeInput.value === 'template') {
                loadWaTemplatesIfNeeded();
            }
            evaluateForm();
        }

        function setWaSendType(nextType) {
            if (!waBox || !waSendTypeInput) return;
            var sessionOpen = waBox.getAttribute('data-wa-session-open') === '1';
            var resolved = (sessionOpen && nextType === 'text') ? 'text' : 'template';
            waSendTypeInput.value = resolved;
            waBox.querySelectorAll('[data-mcl-wa-sendtype]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-mcl-wa-sendtype') === resolved);
            });
            if (waTextSubpane) waTextSubpane.hidden = resolved !== 'text';
            if (waTemplateSubpane) waTemplateSubpane.hidden = resolved !== 'template';
            if (resolved === 'template') {
                loadWaTemplatesIfNeeded();
            }
            evaluateForm();
        }

        function isDraftableTemplateVar(pName, index) {
            var lower = String(pName || '').toLowerCase();
            if (lower === 'call_summary' || lower === 'details_requested' || lower === 'quote_details' || lower === 'next_step') {
                return true;
            }
            return !lower && index === 1;
        }

        function resolveTemplateVar(pName, index) {
            var helper = waHelper();
            if (helper) {
                return helper.resolveAutoValue(waVarContext, pName, index, waHelperOpts());
            }
            var lower = String(pName || '').toLowerCase();
            var customerName = waBox ? (waBox.getAttribute('data-wa-customer-name') || '') : '';
            var serviceName = waBox ? (waBox.getAttribute('data-wa-service-name') || '') : '';
            var callbackFallback = waBox ? (waBox.getAttribute('data-wa-callback-time') || '') : '';
            var liveCallback = followupAtEl ? formatFollowupForTemplate(followupAtEl.value) : '';

            if (lower === 'customer_name' || lower === 'user_name' || lower === 'name' || (!lower && index === 0)) {
                return { value: customerName, source: customerName ? 'Profile' : '', key: 'customer_name' };
            }
            if (lower === 'service_name' || lower === 'service') {
                return { value: serviceName, source: serviceName ? 'Record' : '', key: 'service_name' };
            }
            if (lower === 'callback_time' || lower === 'booking_datetime' || lower === 'followup_time') {
                var val = liveCallback || callbackFallback;
                return { value: val, source: liveCallback ? 'Follow-up input' : (val ? 'Record' : ''), key: 'callback_time' };
            }
            return { value: '', source: '', key: '' };
        }

        function renderWaTemplatePreview(tpl) {
            if (!waTemplatePreview || !waTemplateVars) return;
            if (!tpl || !tpl.body_text) {
                if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = true;
                waTemplatePreview.innerHTML = '';
                return;
            }
            var bodyHtml = escapeHtml(String(tpl.body_text));
            var inputs = waTemplateVars.querySelectorAll('input[name="whatsapp_body_params[]"], textarea[name="whatsapp_body_params[]"]');
            var named = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            inputs.forEach(function (inp, idx) {
                var val = (inp.value || '').trim();
                var tokenLabel = named[idx] || String(idx + 1);
                var replacement = val !== ''
                    ? escapeHtml(val)
                    : ('<span class="call-wrapup__wa-ph">{{' + escapeHtml(tokenLabel) + '}}</span>');
                if (named[idx]) {
                    bodyHtml = bodyHtml.split('{{' + escapeHtml(named[idx]) + '}}').join(replacement);
                }
                bodyHtml = bodyHtml.split('{{' + (idx + 1) + '}}').join(replacement);
            });
            waTemplatePreview.innerHTML = bodyHtml;
            if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = false;
        }

        function renderCtxBar(tpl) {
            if (!waCtxBarEl) return;
            var helper = waHelper();
            var headerNamed = tpl && Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
            var headerCount = tpl ? (parseInt(tpl.header_text_placeholder_count || '0', 10) || headerNamed.length) : 0;
            var bodyNamed = tpl && Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            var bodyCount = tpl ? (parseInt(tpl.body_placeholder_count || '0', 10) || bodyNamed.length) : 0;

            if (!helper || !tpl || (headerCount + bodyCount) === 0 || !waVarContext) {
                waCtxBarEl.innerHTML = '';
                waCtxBarEl.hidden = true;
                return;
            }

            helper.renderContextBar(waCtxBarEl, waVarContext, waVarSelection, function () {
                if (waTemplateVars) {
                    helper.applyAutoFillToContainer(waTemplateVars, waVarContext, waHelperOpts());
                    if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                    evaluateForm();
                }
            });
        }

        function bindVarsEvents() {
            if (!waTemplateVars || waTemplateVars.dataset.mclVarsBound === '1') return;
            waTemplateVars.dataset.mclVarsBound = '1';

            waTemplateVars.addEventListener('input', function (ev) {
                var target = ev.target;
                if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA')) {
                    target.dataset.waManual = '1';
                    var badgeId = target.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    if (waHelper()) waHelper().updateSourceBadge(badgeEl, '');
                }
                if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                evaluateForm();
            });

            waTemplateVars.addEventListener('click', function (ev) {
                var btn = ev.target && ev.target.closest ? ev.target.closest('[data-mcl-wa-insert]') : null;
                if (!btn) return;
                ev.preventDefault();
                ev.stopPropagation();

                var helper = waHelper();
                if (!helper) return;
                var inputId = btn.getAttribute('data-mcl-wa-insert');
                var inputEl = inputId ? document.getElementById(inputId) : null;
                if (!inputEl) return;

                var groups = helper.buildInsertGroups(waVarContext, waHelperOpts());
                helper.openInsertMenu(btn, groups, function (item) {
                    inputEl.value = item.value;
                    inputEl.dataset.waManual = '1';
                    var badgeId = inputEl.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    helper.updateSourceBadge(badgeEl, item.source || '');
                    if (waActiveTpl) renderWaTemplatePreview(waActiveTpl);
                    evaluateForm();
                    inputEl.focus();
                });
            });
        }

        function renderWaTemplateVars(tpl) {
            if (!waTemplateVars) return;
            bindVarsEvents();
            waTemplateVars.innerHTML = '';
            if (waHelper()) waHelper().closeMenu();
            if (!tpl) {
                waTemplateVars.hidden = true;
                if (waTemplatePreviewWrap) waTemplatePreviewWrap.hidden = true;
                renderCtxBar(null);
                return;
            }

            var headerNamed = Array.isArray(tpl.header_named_param_names) ? tpl.header_named_param_names : [];
            var headerCount = parseInt(tpl.header_text_placeholder_count || '0', 10) || headerNamed.length;
            var bodyNamed = Array.isArray(tpl.body_named_param_names) ? tpl.body_named_param_names : [];
            var bodyCount = parseInt(tpl.body_placeholder_count || '0', 10) || bodyNamed.length;
            var mediaFmt = tpl.header_media_format || null;
            var showInsert = waHelper() ? waHelper().hasAnyInsertData(waVarContext, waHelperOpts()) : false;

            for (var h = 0; h < headerCount; h++) {
                var hName = headerNamed[h] || '';
                var hLabel = hName ? ('Header: ' + hName) : ('Header variable {{' + (h + 1) + '}}');
                var hRes = resolveTemplateVar(hName, h);
                var hInputId = 'mcl-wa-hdr-param-' + h;
                var hBadgeId = hInputId + '-src';
                var hHasSrc = hRes.value !== '' && hRes.source !== '';
                var hDiv = document.createElement('div');
                hDiv.className = 'call-wrapup__field';
                hDiv.innerHTML = '<div class="wa-tv-var-head">'
                    + '<div class="wa-tv-var-head-left">'
                    + '<label for="' + escapeHtml(hInputId) + '">' + escapeHtml(hLabel) + ' <span class="call-wrapup__req">*</span></label>'
                    + '<span id="' + escapeHtml(hBadgeId) + '" class="wa-tv-source-badge"' + (hHasSrc ? '' : ' hidden') + '>' + escapeHtml(hHasSrc ? hRes.source : '') + '</span>'
                    + '</div>'
                    + '<div class="wa-tv-var-head-actions">'
                    + (showInsert ? '<button type="button" class="wa-tv-insert-btn" data-mcl-wa-insert="' + escapeHtml(hInputId) + '" aria-haspopup="menu" aria-expanded="false"><span class="material-icons" aria-hidden="true">bolt</span><span>Insert ▾</span></button>' : '')
                    + '</div>'
                    + '</div>'
                    + '<input type="text" id="' + escapeHtml(hInputId) + '" name="whatsapp_header_params[]" class="form-control" maxlength="200"'
                    + ' data-wa-var-name="' + escapeHtml(hName) + '"'
                    + ' data-wa-var-index="' + h + '"'
                    + ' data-wa-badge-id="' + escapeHtml(hBadgeId) + '"'
                    + (hRes.value ? ' data-wa-autofilled="1"' : '')
                    + ' value="' + escapeHtml(hRes.value) + '" placeholder="' + escapeHtml(hLabel) + '">';
                waTemplateVars.appendChild(hDiv);
            }

            if (mediaFmt && headerCount === 0) {
                var mDiv = document.createElement('div');
                mDiv.className = 'call-wrapup__field';
                mDiv.innerHTML = '<label>Header ' + escapeHtml(String(mediaFmt).toLowerCase()) + ' URL <span class="call-wrapup__req">*</span></label>'
                    + '<input type="url" name="whatsapp_header_media_url" class="form-control" maxlength="2000" placeholder="https://...">';
                waTemplateVars.appendChild(mDiv);
            }

            for (var i = 0; i < bodyCount; i++) {
                var pName = bodyNamed[i] || '';
                var lowerName = String(pName).toLowerCase();
                var bLabel = pName ? ('Variable: ' + pName) : ('Variable {{' + (i + 1) + '}}');
                var bRes = resolveTemplateVar(pName, i);
                var bInputId = 'mcl-wa-body-param-' + i;
                var bBadgeId = bInputId + '-src';
                var bHasSrc = bRes.value !== '' && bRes.source !== '';
                var bDiv = document.createElement('div');
                bDiv.className = 'call-wrapup__field';
                var extraBtn = isDraftableTemplateVar(pName, i)
                    ? '<button type="button" class="btn call-wrapup__btn-ghost call-wrapup__wa-fill-remarks" data-mcl-wa-draft-var="' + i + '"><span class="material-icons" aria-hidden="true">auto_awesome</span> Draft from remarks</button>'
                    : '';
                var insertBtn = showInsert
                    ? '<button type="button" class="wa-tv-insert-btn" data-mcl-wa-insert="' + escapeHtml(bInputId) + '" aria-haspopup="menu" aria-expanded="false"><span class="material-icons" aria-hidden="true">bolt</span><span>Insert ▾</span></button>'
                    : '';
                var isCallbackField = (lowerName === 'callback_time' || lowerName === 'booking_datetime' || lowerName === 'followup_time' || lowerName === 'follow_up_time' || lowerName === 'next_followup' || lowerName === 'next_followup_at');
                bDiv.innerHTML = '<div class="wa-tv-var-head">'
                    + '<div class="wa-tv-var-head-left">'
                    + '<label for="' + escapeHtml(bInputId) + '">' + escapeHtml(bLabel) + ' <span class="call-wrapup__req">*</span></label>'
                    + '<span id="' + escapeHtml(bBadgeId) + '" class="wa-tv-source-badge"' + (bHasSrc ? '' : ' hidden') + '>' + escapeHtml(bHasSrc ? bRes.source : '') + '</span>'
                    + '</div>'
                    + '<div class="wa-tv-var-head-actions">' + extraBtn + insertBtn + '</div>'
                    + '</div>'
                    + '<input type="text" id="' + escapeHtml(bInputId) + '" name="whatsapp_body_params[]" class="form-control" maxlength="600"'
                    + ' data-wa-var-name="' + escapeHtml(pName) + '"'
                    + ' data-wa-var-index="' + i + '"'
                    + ' data-wa-badge-id="' + escapeHtml(bBadgeId) + '"'
                    + (bRes.value ? ' data-wa-autofilled="1"' : '')
                    + (isCallbackField ? ' data-wa-sync-callback="1"' : '')
                    + ' value="' + escapeHtml(bRes.value) + '" placeholder="' + escapeHtml(bLabel) + '">';
                waTemplateVars.appendChild(bDiv);
            }

            waTemplateVars.hidden = waTemplateVars.children.length === 0;
            renderCtxBar(tpl);

            waTemplateVars.querySelectorAll('[data-mcl-wa-draft-var]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var idx = parseInt(btn.getAttribute('data-mcl-wa-draft-var') || '-1', 10);
                    var inputs = waTemplateVars.querySelectorAll('input[name="whatsapp_body_params[]"]');
                    var target = inputs[idx];
                    if (!target || btn.disabled) return;
                    var draftUrl = waBox ? waBox.getAttribute('data-wa-draft-url') : '';
                    var rawRemarks = remarksEl ? remarksEl.value.trim() : '';
                    if (!rawRemarks) {
                        notify('error', 'Write call remarks first so we can draft the summary.');
                        return;
                    }
                    if (!draftUrl) {
                        target.value = rawRemarks.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        renderWaTemplatePreview(tpl);
                        evaluateForm();
                        return;
                    }
                    btn.disabled = true;
                    var originalHtml = btn.innerHTML;
                    btn.textContent = 'Drafting…';
                    fetch(draftUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify({
                            call_status: callStatusInput ? callStatusInput.value : 'connected',
                            remarks: rawRemarks,
                            next_followup_at: followupAtEl ? followupAtEl.value : '',
                            next_followup_reason: followupReasonEl ? followupReasonEl.value : '',
                            for_template_summary: true,
                        }),
                        credentials: 'same-origin',
                    }).then(function (r) {
                        return r.json().catch(function () { return null; });
                    }).then(function (res) {
                        var drafted = (res && res.ok && res.draft) ? String(res.draft) : rawRemarks;
                        target.value = drafted.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        var badgeId = target.getAttribute('data-wa-badge-id');
                        var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                        if (waHelper()) waHelper().updateSourceBadge(badgeEl, 'AI draft');
                        renderWaTemplatePreview(tpl);
                        evaluateForm();
                    }).catch(function () {
                        target.value = rawRemarks.replace(/[\r\n\t]+/g, ' ').replace(/ {2,}/g, ' ').trim();
                        target.dataset.waManual = '1';
                        renderWaTemplatePreview(tpl);
                        evaluateForm();
                    }).finally(function () {
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    });
                });
            });

            renderWaTemplatePreview(tpl);
        }

        function selectWaTemplate(tpl, collapsePicker) {
            waActiveTpl = tpl || null;
            if (waTemplateInput) waTemplateInput.value = tpl ? (tpl.name || '') : '';
            if (waTemplateLang) waTemplateLang.value = tpl ? (tpl.language || 'en') : 'en';

            if (tpl && waTplSelected) {
                if (waTplSelectedTitle) waTplSelectedTitle.textContent = tpl.label || tpl.name;
                if (waTplSelectedMeta) {
                    var metaBits = [tpl.name, tpl.language || 'en'];
                    if (tpl.category) metaBits.push(String(tpl.category).toUpperCase());
                    waTplSelectedMeta.textContent = metaBits.join(' · ');
                }
                waTplSelected.hidden = false;
                if (waTplPicker && collapsePicker !== false) {
                    waTplPicker.hidden = true;
                }
            } else {
                if (waTplSelected) waTplSelected.hidden = true;
                if (waTplPicker) waTplPicker.hidden = false;
            }

            renderWaTemplateVars(tpl || null);
            renderWaTemplateList();
            evaluateForm();
        }

        function renderWaTemplateList() {
            if (!waTplListEl) return;
            var query = waTplSearch ? waTplSearch.value.trim().toLowerCase() : '';
            var filtered = waTemplatesList.filter(function (tpl) {
                if (query !== '') {
                    var hay = [
                        tpl.label || '',
                        tpl.name || '',
                        tpl.category || '',
                        tpl.group || '',
                        tpl.body_text || '',
                    ].join(' ').toLowerCase();
                    return hay.indexOf(query) !== -1;
                }
                if (waActiveFilter === 'recommended') {
                    return tpl.group === 'recommended';
                }
                if (waActiveFilter === 'customer') {
                    return tpl.group === 'recommended' || tpl.group === 'customer';
                }
                return true;
            });

            waTplListEl.innerHTML = '';
            if (!filtered.length) {
                var empty = document.createElement('div');
                empty.className = 'call-wrapup__wa-tpl-empty';
                empty.textContent = query
                    ? 'No approved templates match "' + query + '".'
                    : 'No templates in this tab yet — try "Customer" or "All / Other".';
                waTplListEl.appendChild(empty);
                return;
            }

            var selectedKey = waActiveTpl ? (waActiveTpl.name + '|' + (waActiveTpl.language || 'en')) : '';
            if (waTplFullBtn) {
                waTplFullBtn.classList.toggle('is-active', !!waTplFullMode);
                waTplFullBtn.setAttribute('aria-pressed', waTplFullMode ? 'true' : 'false');
            }
            waTplListEl.classList.toggle('is-full-msg', !!waTplFullMode);

            filtered.forEach(function (tpl) {
                var key = tpl.name + '|' + (tpl.language || 'en');
                var rawBody = String(tpl.body_text || tpl.preview || '').trim();
                var cardState = waTplExpandedKeys[key];
                var isExpanded = typeof cardState === 'boolean' ? cardState : !!waTplFullMode;

                var card = document.createElement('div');
                card.className = 'call-wrapup__wa-tpl-card'
                    + (key === selectedKey ? ' is-selected' : '')
                    + (isExpanded ? ' is-expanded' : '');
                card.setAttribute('role', 'option');
                card.setAttribute('tabindex', '0');
                card.setAttribute('aria-selected', key === selectedKey ? 'true' : 'false');

                var catUpper = String(tpl.category || 'UTILITY').toUpperCase();
                var badges = '';
                if (tpl.group === 'recommended') {
                    badges += '<span class="call-wrapup__wa-tpl-badge is-rec">Recommended</span>';
                } else if (tpl.group === 'other') {
                    badges += '<span class="call-wrapup__wa-tpl-badge">Other</span>';
                }
                badges += '<span class="call-wrapup__wa-tpl-badge' + (catUpper === 'MARKETING' ? ' is-mkt' : '') + '">' + escapeHtml(catUpper) + '</span>';

                var bodyHtml = '';
                if (rawBody) {
                    if (isExpanded) {
                        var fullEsc = escapeHtml(rawBody).replace(/\{\{([^{}]+)\}\}/g, function (_m, tok) {
                            return '<span class="call-wrapup__wa-ph">{{' + tok + '}}</span>';
                        });
                        bodyHtml = '<div class="call-wrapup__wa-tpl-card-body">' + fullEsc + '</div>';
                    } else {
                        bodyHtml = '<div class="call-wrapup__wa-tpl-card-body">' + escapeHtml(rawBody.replace(/\s+/g, ' ').trim()) + '</div>';
                    }
                }

                var footHtml = rawBody
                    ? '<div class="call-wrapup__wa-tpl-card-foot">'
                        + '<span class="call-wrapup__wa-tpl-card-hint">Click card to use template</span>'
                        + '<button type="button" class="call-wrapup__wa-tpl-card-more' + (isExpanded ? ' is-open' : '') + '" aria-expanded="' + (isExpanded ? 'true' : 'false') + '">'
                        + '<span class="material-icons" aria-hidden="true">' + (isExpanded ? 'visibility_off' : 'subject') + '</span>'
                        + '<span>' + (isExpanded ? 'Hide full message' : 'Full message') + '</span>'
                        + '</button></div>'
                    : '';

                card.innerHTML = '<div class="call-wrapup__wa-tpl-card-top">'
                    + '<span class="call-wrapup__wa-tpl-card-title">' + escapeHtml(tpl.label || tpl.name) + '</span>'
                    + '<span class="call-wrapup__wa-tpl-badges">' + badges + '</span>'
                    + '</div>'
                    + '<div class="call-wrapup__wa-tpl-card-slug">' + escapeHtml(tpl.name) + ' · ' + escapeHtml(tpl.language || 'en') + '</div>'
                    + bodyHtml
                    + footHtml;

                var moreBtn = card.querySelector('.call-wrapup__wa-tpl-card-more');
                if (moreBtn) {
                    moreBtn.addEventListener('click', function (ev) {
                        ev.stopPropagation();
                        ev.preventDefault();
                        waTplExpandedKeys[key] = !isExpanded;
                        renderWaTemplateList();
                    });
                }

                card.addEventListener('click', function () {
                    selectWaTemplate(tpl, true);
                });
                card.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Enter' || ev.key === ' ') {
                        if (ev.target && ev.target.closest && ev.target.closest('.call-wrapup__wa-tpl-card-more')) return;
                        ev.preventDefault();
                        selectWaTemplate(tpl, true);
                    }
                });
                waTplListEl.appendChild(card);
            });
        }

        function loadWaTemplatesIfNeeded() {
            if (!waBox || !waTemplateInput || waBox.dataset.waTemplatesLoaded === '1') {
                return;
            }
            var url = waBox.getAttribute('data-wa-templates-url');
            if (!url) return;
            waBox.dataset.waTemplatesLoaded = '1';

            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            }).then(function (resp) {
                return resp.json().catch(function () { return { ok: false, templates: [] }; });
            }).then(function (data) {
                var list = (data && Array.isArray(data.templates)) ? data.templates : [];
                waTemplatesList = list;
                if (!list.length) {
                    if (waTplListEl) {
                        waTplListEl.innerHTML = '<div class="call-wrapup__wa-tpl-empty">No approved Meta templates available.</div>';
                    }
                    if (waTemplateStatus) {
                        waTemplateStatus.textContent = (data && data.error)
                            ? ('Could not load templates (' + data.error + '). Switch to Skip if needed.')
                            : 'No approved Meta templates found. Switch to Skip if needed.';
                        waTemplateStatus.hidden = false;
                    }
                    evaluateForm();
                    return;
                }
                if (waTemplateStatus) waTemplateStatus.hidden = true;
                var hasRec = list.some(function (t) { return t.group === 'recommended'; });
                if (!hasRec) {
                    waActiveFilter = 'customer';
                    waBox.querySelectorAll('[data-mcl-wa-tpl-filter]').forEach(function (pill) {
                        pill.classList.toggle('is-active', pill.getAttribute('data-mcl-wa-tpl-filter') === waActiveFilter);
                    });
                }
                var preferredName = (waTemplateInput.value || waBox.getAttribute('data-wa-preferred-template') || '').toLowerCase();
                var preferredTpl = list.find(function (t) {
                    return String(t.name || '').toLowerCase() === preferredName;
                }) || null;
                if (preferredTpl) {
                    selectWaTemplate(preferredTpl, true);
                } else {
                    renderWaTemplateList();
                    evaluateForm();
                }
            }).catch(function () {
                if (waTplListEl) {
                    waTplListEl.innerHTML = '<div class="call-wrapup__wa-tpl-empty">Could not load Meta templates right now.</div>';
                }
                if (waTemplateStatus) {
                    waTemplateStatus.textContent = 'Could not load Meta templates right now. Switch to Skip if needed.';
                    waTemplateStatus.hidden = false;
                }
                evaluateForm();
            });
        }

        function syncCallbackTemplateInputs() {
            if (!waTemplateVars || !followupAtEl) return;
            var formatted = formatFollowupForTemplate(followupAtEl.value);
            if (!formatted) return;
            var changed = false;
            var helper = waHelper();
            waTemplateVars.querySelectorAll('input[data-wa-sync-callback="1"]').forEach(function (inp) {
                if (inp.dataset.waManual !== '1') {
                    inp.value = formatted;
                    inp.dataset.waAutofilled = '1';
                    var badgeId = inp.getAttribute('data-wa-badge-id');
                    var badgeEl = badgeId ? document.getElementById(badgeId) : null;
                    if (helper) helper.updateSourceBadge(badgeEl, 'Follow-up input');
                    changed = true;
                }
            });
            if (changed && waActiveTpl) {
                renderWaTemplatePreview(waActiveTpl);
                evaluateForm();
            }
        }

        function evaluateForm() {
            var edit = isEditMode();
            var minRemarks = parseInt($form.attr('data-min-remarks') || '12', 10) || 12;
            var missing = [];

            // 1. Validate "Number called from"
            updateCalledFromPresetChips();
            var fromVal = calledFromInput ? String(calledFromInput.value || '').trim() : '';
            var fromDigits = fromVal.replace(/\D+/g, '');
            if (fromDigits.length < 7 || fromDigits.length > 15) {
                missing.push('Enter number called from');
            }

            // 2. Validate Single vs Conference participants
            if (currentFormat() === 'conference') {
                var confState = syncConferenceParticipants();
                if (confState.hasIncompleteRow) {
                    missing.push('Complete conference participants');
                } else if (confState.participants.length < 2) {
                    missing.push('Select 2+ conference participants');
                }
            } else {
                var pType = currentPartyType();
                if (pType === 'provider' && !String($providerSelect.val() || '').trim()) {
                    missing.push('Select provider');
                } else if (pType === 'other') {
                    var otherName = String($('#call-log-other-name').val() || '').trim();
                    var otherNum = String($('#call-log-other-number').val() || '').trim();
                    if (!otherName || !otherNum) {
                        missing.push('Enter other party name and phone');
                    }
                }
            }

            // 3. Validate Remarks
            var remarksLen = remarksEl ? remarksEl.value.trim().length : 0;
            if (remarksCountEl) {
                if (remarksLen >= minRemarks) {
                    remarksCountEl.textContent = remarksLen + ' / ' + minRemarks + ' ✓';
                    remarksCountEl.classList.add('is-ready');
                } else {
                    remarksCountEl.textContent = remarksLen + ' / ' + minRemarks + ' min';
                    remarksCountEl.classList.remove('is-ready');
                }
            }
            if (remarksEl) {
                remarksEl.classList.toggle('is-need', remarksLen < minRemarks);
            }
            if (remarksLen < minRemarks) {
                missing.push('Write at least ' + minRemarks + ' characters in What Happened On This Call (' + remarksLen + ' / ' + minRemarks + ' now)');
            }

            // 4. Validate Voice Recording (Optional for WhatsApp; Required for connected Direct calls)
            var recRequired = requiresRecordingNow();
            var recAttached = hasSelectedRecordingFile();
            if (recordingInputEl) {
                recordingInputEl.required = recRequired;
            }
            if (recReqStarEl) {
                recReqStarEl.hidden = !recRequired;
            }
            if (recBadgeEl) {
                recBadgeEl.classList.remove('is-optional', 'is-required', 'is-ready');
                if (hasExistingRecording && !recAttached) {
                    recBadgeEl.textContent = 'Existing recording attached';
                    recBadgeEl.classList.add('is-ready');
                    if (recHintEl) recHintEl.textContent = 'Existing recording attached. Choose a new file only if you want to replace it (max 50MB).';
                } else if (currentSource() === 'whatsapp') {
                    recBadgeEl.textContent = 'Optional for WhatsApp calls';
                    recBadgeEl.classList.add('is-optional');
                    if (recHintEl) recHintEl.textContent = 'Optional for WhatsApp calls — audio/MP4 up to 50MB.';
                } else if (recRequired) {
                    if (recAttached) {
                        recBadgeEl.textContent = 'Recording selected ✓';
                        recBadgeEl.classList.add('is-ready');
                        if (recHintEl) recHintEl.textContent = 'Call recording ready to upload (max 50MB).';
                    } else {
                        recBadgeEl.textContent = 'Required for connected Direct calls';
                        recBadgeEl.classList.add('is-required');
                        if (recHintEl) recHintEl.textContent = 'Required for connected Direct calls — upload MP3, WAV, M4A, OGG, or MP4 (max 50MB).';
                    }
                } else {
                    recBadgeEl.textContent = 'Optional — call was not connected';
                    recBadgeEl.classList.add('is-optional');
                    if (recHintEl) recHintEl.textContent = 'Optional since the Direct call was not connected (max 50MB).';
                }
            }
            if (recRequired && !recAttached) {
                missing.push('Upload voice recording');
            }

            if (followupBox) {
                followupBox.hidden = edit;
                var skipFollowup = edit || Boolean(noFollowupEl && noFollowupEl.checked);
                var followupRequired = $form.attr('data-followup-required') === '1';
                var hasFutureFollowup = $form.attr('data-has-future-followup') === '1';
                if (followupRowEl) followupRowEl.hidden = skipFollowup;
                if (noFollowupHintEl) noFollowupHintEl.hidden = !skipFollowup;
                if (closeRequiredEl) closeRequiredEl.hidden = !(skipFollowup && followupRequired && !hasFutureFollowup);
                if (!edit && skipFollowup && followupRequired && !hasFutureFollowup) {
                    missing.push($form.attr('data-entity-type') === 'booking'
                        ? 'This booking is still open. Close the booking, or set the next follow-up.'
                        : 'This lead is still open. Close the lead, or set the next follow-up.');
                }
                if (followupAtEl) {
                    followupAtEl.disabled = skipFollowup;
                    followupAtEl.required = !skipFollowup;
                }
                if (followupReasonEl) {
                    followupReasonEl.disabled = skipFollowup;
                    followupReasonEl.required = !skipFollowup;
                }

                if (!edit && !skipFollowup) {
                    var atVal = followupAtEl ? (followupAtEl.value || '').trim() : '';
                    var reasonVal = followupReasonEl ? (followupReasonEl.value || '').trim() : '';
                    var atValid = false;
                    if (atVal) {
                        var parsed = new Date(atVal);
                        atValid = !isNaN(parsed.getTime()) && parsed.getTime() > Date.now();
                    }
                    if (!atVal || !atValid) {
                        missing.push('Set a future follow-up date and time');
                    }
                    if (!reasonVal) {
                        missing.push('Write the follow-up task');
                    }
                }
            }

            var waActionKind = 'none';
            if (isWaActiveNow() && waModeInput) {
                var waMode = (waModeInput.value || '').trim();
                var waSessionOpen = waBox.getAttribute('data-wa-session-open') === '1';
                var waSendType = waSendTypeInput ? (waSendTypeInput.value || (waSessionOpen ? 'text' : 'template')) : (waSessionOpen ? 'text' : 'template');
                if (!waSessionOpen) waSendType = 'template';
                var waMinMsg = parseInt(waBox.getAttribute('data-wa-min-msg') || '12', 10) || 12;
                var waMinOther = parseInt(waBox.getAttribute('data-wa-min-other') || '8', 10) || 8;

                if (waMode === 'send') {
                    if (waSendType === 'text' && waSessionOpen) {
                        waActionKind = 'send_text';
                        var waLen = waMessageEl ? waMessageEl.value.trim().length : 0;
                        if (waMsgCountEl) {
                            if (waLen >= waMinMsg) {
                                waMsgCountEl.textContent = waLen + ' / ' + waMinMsg + ' ✓';
                                waMsgCountEl.classList.add('is-ready');
                            } else {
                                waMsgCountEl.textContent = waLen + ' / ' + waMinMsg + ' min';
                                waMsgCountEl.classList.remove('is-ready');
                            }
                        }
                        if (waLen < waMinMsg) {
                            missing.push('Write at least ' + waMinMsg + ' characters in the WhatsApp update (' + waLen + ' / ' + waMinMsg + ' now)');
                        }
                    } else {
                        waActionKind = 'send_template';
                        var tplName = waTemplateInput ? (waTemplateInput.value || '').trim() : '';
                        if (!tplName) {
                            missing.push('Select a WhatsApp template');
                        } else if (waTemplateVars) {
                            var emptyVar = false;
                            waTemplateVars.querySelectorAll('input, textarea').forEach(function (field) {
                                if ((field.value || '').trim() === '') emptyVar = true;
                            });
                            if (emptyVar) {
                                missing.push('Fill WhatsApp template fields');
                            }
                        }
                    }
                } else if (waMode === 'skip') {
                    waActionKind = 'skip';
                    var skipCat = waSkipCategory ? (waSkipCategory.value || '').trim() : '';
                    var skipDet = waSkipDetails ? (waSkipDetails.value || '').trim() : '';
                    var needDet = skipCat === 'Other';
                    if (waSkipDetailsReq) waSkipDetailsReq.hidden = !needDet;
                    if (!skipCat) {
                        missing.push('Select why WhatsApp is skipped');
                    } else if (needDet && skipDet.length < waMinOther) {
                        missing.push('Add at least ' + waMinOther + ' characters in Details (' + skipDet.length + ' / ' + waMinOther + ' now)');
                    }
                } else if (waMode === 'already_sent') {
                    waActionKind = 'already_sent';
                } else {
                    missing.push('Send or skip the WhatsApp update');
                }
            }

            if (submitBtn) {
                if (edit) {
                    submitBtn.textContent = labels.editSubmit;
                } else if (waActionKind === 'send_text') {
                    submitBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save, send WhatsApp &amp; finish';
                } else if (waActionKind === 'send_template') {
                    submitBtn.innerHTML = '<span class="material-icons" aria-hidden="true">send</span> Save, send WhatsApp template &amp; finish';
                } else if (waActionKind === 'skip') {
                    submitBtn.innerHTML = '<span class="material-icons" aria-hidden="true">check_circle</span> Save &amp; finish (no WhatsApp)';
                } else {
                    submitBtn.innerHTML = '<span class="material-icons" aria-hidden="true">check_circle</span> ' + escapeHtml(labels.addSubmit);
                }
                submitBtn.disabled = missing.length > 0;
            }

            if (missingHintEl) {
                missingHintEl.textContent = missing.length > 0 ? ('Cannot finish yet: ' + missing.map(function (item) {
                    var text = String(item || '').trim();
                    return text ? (text.charAt(0).toUpperCase() + text.slice(1)) : '';
                }).filter(Boolean).join('. ') + '.') : '';
                missingHintEl.setAttribute('role', missing.length > 0 ? 'alert' : 'status');
            }
        }

        window.configureCallLogModal = function (mode, followupId, payload) {
            mode = mode || 'add';
            payload = payload || {};

            var isEdit = mode === 'edit' && followupId;
            var storeUrl = $form.data('store-url');
            var updateTemplate = $form.data('update-url-template') || '';

            $('#call-log-mode-input').val(mode);
            $('#call-log-followup-id-input').val(isEdit ? followupId : '');
            $('#call-log-method-input').val('PUT').prop('disabled', !isEdit);
            $form.attr('action', isEdit ? updateTemplate.replace('__FOLLOWUP__', followupId) : storeUrl);
            $('#addCallLogModalLabel').text(isEdit ? labels.editTitle : labels.addTitle);

            if (waReadonlyNote) {
                waReadonlyNote.classList.add('d-none');
                waReadonlyNote.textContent = '';
            }

            if (!isEdit) {
                if ($form[0]) {
                    $form[0].reset();
                }
                if (waSkipCategory) {
                    $(waSkipCategory).trigger('change.select2');
                }
                $('#call-log-mode-input').val('add');
                $('#call-log-method-input').prop('disabled', true);
                $form.attr('action', storeUrl);
                $('input[name="called_party_type"][value="customer"]', $form).prop('checked', true);
                $('#call-log-other-name').val('');
                $('#call-log-other-number').val('');
                $providerSelect.data('selected', '');
                destroyProviderSelect2();
                $providerSelect.val('').trigger('change');
                setCurrentRecording(false);
                if (calledFromInput) calledFromInput.value = defaultCalledFrom;
                if (durationMinEl) durationMinEl.value = '';
                if (durationSecEl) durationSecEl.value = '';
                setMedium('whatsapp');
                setDirection('outbound');
                destroyConfProviderSelects();
                if (confRowsEl) confRowsEl.innerHTML = '';
                if (confJsonInput) confJsonInput.value = '';
                setCallFormat('single', false);
                applyCallStatus('connected', false);
                if (remarksEl) {
                    remarksEl.value = '';
                    remarksEl.dataset.autofilled = '0';
                }
                if (noFollowupEl) {
                    noFollowupEl.checked = $form.attr('data-default-no-followup') === '1';
                }
                if (followupAtEl) followupAtEl.value = '';
                if (followupReasonEl) {
                    followupReasonEl.value = '';
                    followupReasonEl.dataset.manualEdit = '0';
                    followupReasonEl.dataset.autofilled = '0';
                }
                if (waBox) {
                    setWaMode(waBox.getAttribute('data-wa-default-mode') || 'send');
                    setWaSendType(waBox.getAttribute('data-wa-default-send-type') || 'template');
                }
                togglePartyPanels();
                evaluateForm();
                return;
            }

            var partyType = payload.partyType || 'customer';
            var format = payload.callFormat === 'conference' ? 'conference' : 'single';
            $('input[name="called_party_type"][value="' + partyType + '"]', $form).prop('checked', true);
            $('#call-log-called-at-input').val(payload.calledAt || '');
            if (calledFromInput) {
                calledFromInput.value = payload.calledFromNumber || defaultCalledFrom;
            }
            if (remarksEl) {
                remarksEl.value = payload.remarks || '';
                remarksEl.dataset.autofilled = '0';
            }
            setCurrentRecording(payload.hasRecording === '1' || payload.hasRecording === true, payload.recordingName || '');
            setMedium(payload.callMedium || 'whatsapp');
            setDirection(payload.callDirection || 'outbound');
            applyCallStatus(payload.callStatus || 'connected', false);

            var durSec = parseInt(String(payload.durationSeconds || ''), 10);
            if (!isNaN(durSec) && durSec >= 0) {
                if (durationMinEl) durationMinEl.value = String(Math.floor(durSec / 60));
                if (durationSecEl) durationSecEl.value = String(durSec % 60);
            } else {
                if (durationMinEl) durationMinEl.value = '';
                if (durationSecEl) durationSecEl.value = '';
            }

            if (format === 'conference') {
                var parsedConf = [];
                if (Array.isArray(payload.conferenceParticipants)) {
                    parsedConf = payload.conferenceParticipants;
                } else if (typeof payload.conferenceParticipants === 'string' && payload.conferenceParticipants.trim()) {
                    try {
                        parsedConf = JSON.parse(payload.conferenceParticipants);
                    } catch (_e) {
                        parsedConf = [];
                    }
                }
                resetConferenceParticipants(parsedConf);
                setCallFormat('conference', true);
            } else {
                if (partyType === 'other') {
                    $('#call-log-other-name').val(payload.calledName || '');
                    $('#call-log-other-number').val(payload.calledNumber || '');
                } else {
                    $('#call-log-other-name').val('');
                    $('#call-log-other-number').val('');
                }
                $providerSelect.data('selected', partyType === 'provider' ? (payload.providerId || '') : '');
                setCallFormat('single', false);
            }

            if (waReadonlyNote && payload.whatsappStatusLabel) {
                var note = 'WhatsApp status: ' + payload.whatsappStatusLabel;
                if (payload.whatsappSkipReason) {
                    note += ' (' + payload.whatsappSkipReason + ')';
                }
                waReadonlyNote.textContent = note;
                waReadonlyNote.classList.remove('d-none');
            }

            togglePartyPanels();
            evaluateForm();
        };

        // Source, direction, format, called-from, conference & recording events
        $form[0].querySelectorAll('[data-mcl-medium]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setMedium(btn.getAttribute('data-mcl-medium'));
            });
        });

        $form[0].querySelectorAll('[data-mcl-direction]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setDirection(btn.getAttribute('data-mcl-direction'));
            });
        });

        $form[0].querySelectorAll('[data-mcl-format]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                setCallFormat(btn.getAttribute('data-mcl-format'), false);
            });
        });

        $form[0].querySelectorAll('[data-mcl-from-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!calledFromInput) return;
                calledFromInput.value = btn.getAttribute('data-mcl-from-preset') || '';
                evaluateForm();
            });
        });

        if (calledFromInput) {
            calledFromInput.addEventListener('input', evaluateForm);
        }

        if (confIncludeCustomerEl) {
            confIncludeCustomerEl.addEventListener('change', function () {
                syncConferenceParticipants();
                syncWaVisibility();
                evaluateForm();
            });
        }

        $form[0].querySelectorAll('[data-mcl-conf-add]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                addConferenceRow(btn.getAttribute('data-mcl-conf-add') || 'provider', {});
            });
        });

        if (recordingInputEl) {
            recordingInputEl.addEventListener('change', evaluateForm);
        }

        $('#call-log-other-name, #call-log-other-number', $form).on('input', evaluateForm);
        $providerSelect.on('change.mclEval', evaluateForm);

        if (callStatusBox) {
            callStatusBox.querySelectorAll('[data-mcl-call-status]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    applyCallStatus(btn.getAttribute('data-mcl-call-status'), true);
                });
            });
        }

        if (remarksEl) {
            remarksEl.addEventListener('input', function () {
                remarksEl.dataset.autofilled = '0';
                evaluateForm();
            });
        }

        if (noFollowupEl) {
            noFollowupEl.addEventListener('change', evaluateForm);
        }
        if (followupAtEl) {
            followupAtEl.addEventListener('input', function () {
                syncCallbackTemplateInputs();
                evaluateForm();
            });
            followupAtEl.addEventListener('change', function () {
                syncCallbackTemplateInputs();
                evaluateForm();
            });
        }
        if (followupReasonEl) {
            followupReasonEl.addEventListener('input', function () {
                followupReasonEl.dataset.manualEdit = '1';
                followupReasonEl.dataset.autofilled = '0';
                evaluateForm();
            });
        }

        $form[0].querySelectorAll('[data-mcl-followup-preset]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!followupAtEl) return;
                var preset = btn.getAttribute('data-mcl-followup-preset') || '';
                var target = new Date();
                if (preset === '30m') {
                    target = new Date(Date.now() + 30 * 60 * 1000);
                } else if (preset === '1h') {
                    target = new Date(Date.now() + 60 * 60 * 1000);
                } else if (preset === '3h') {
                    target = new Date(Date.now() + 3 * 60 * 60 * 1000);
                } else if (preset === 'tomorrow_11') {
                    target = new Date();
                    target.setDate(target.getDate() + 1);
                    target.setHours(11, 0, 0, 0);
                }
                if (noFollowupEl && noFollowupEl.checked) {
                    noFollowupEl.checked = false;
                }
                followupAtEl.value = formatDateTimeLocal(target);
                if (followupReasonEl && !followupReasonEl.value.trim()) {
                    var activeStatusBtn = callStatusBox
                        ? callStatusBox.querySelector('[data-mcl-call-status].is-active')
                        : null;
                    var defFu = activeStatusBtn ? (activeStatusBtn.getAttribute('data-default-followup') || '').trim() : '';
                    if (defFu) {
                        followupReasonEl.value = defFu;
                        followupReasonEl.dataset.autofilled = '1';
                    }
                }
                syncCallbackTemplateInputs();
                evaluateForm();
            });
        });

        // WhatsApp box bindings
        if (waBox) {
            waBox.querySelectorAll('[data-mcl-wa-switch]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    setWaMode(btn.getAttribute('data-mcl-wa-switch') || 'send');
                });
            });
            waBox.querySelectorAll('[data-mcl-wa-sendtype]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    setWaSendType(btn.getAttribute('data-mcl-wa-sendtype') || 'text');
                });
            });
            waBox.querySelectorAll('[data-mcl-wa-tpl-filter]').forEach(function (pill) {
                pill.addEventListener('click', function () {
                    waActiveFilter = pill.getAttribute('data-mcl-wa-tpl-filter') || 'recommended';
                    waBox.querySelectorAll('[data-mcl-wa-tpl-filter]').forEach(function (p) {
                        p.classList.toggle('is-active', p === pill);
                    });
                    if (waTplSearch) waTplSearch.value = '';
                    renderWaTemplateList();
                });
            });
            if (waTplSearch) {
                waTplSearch.addEventListener('input', renderWaTemplateList);
            }
            if (waTplFullBtn) {
                waTplFullBtn.addEventListener('click', function () {
                    waTplFullMode = !waTplFullMode;
                    waTplExpandedKeys = {};
                    renderWaTemplateList();
                });
            }
            if (waTplChangeBtn && waTplPicker) {
                waTplChangeBtn.addEventListener('click', function () {
                    waTplPicker.hidden = !waTplPicker.hidden;
                    if (!waTplPicker.hidden) {
                        renderWaTemplateList();
                        if (waTplSearch) waTplSearch.focus();
                    }
                });
            }
            if (waMessageEl) {
                waMessageEl.addEventListener('input', evaluateForm);
            }
            if (waSkipCategory) {
                waSkipCategory.addEventListener('change', evaluateForm);
                if ($.fn.select2) {
                    var $waSkipSelect = $(waSkipCategory);
                    if (!$waSkipSelect.hasClass('select2-hidden-accessible')) {
                        $waSkipSelect.select2({
                            width: '100%',
                            placeholder: waSkipCategory.getAttribute('data-placeholder') || 'Select reason',
                            allowClear: true,
                            minimumResultsForSearch: 0,
                            dropdownParent: $modal,
                        });
                        $waSkipSelect.on('change.mclWaSkip select2:select.mclWaSkip select2:clear.mclWaSkip', evaluateForm);
                        $waSkipSelect.on('select2:open.mclWaSkip', function () {
                            var search = document.querySelector('.select2-container--open .select2-search__field');
                            if (search) {
                                search.placeholder = 'Search reason';
                                search.focus();
                            }
                        });
                    }
                }
            }
            if (waSkipDetails) {
                waSkipDetails.addEventListener('input', evaluateForm);
            }
            if (waDraftBtn && waMessageEl) {
                waDraftBtn.addEventListener('click', function () {
                    var draftUrl = waBox.getAttribute('data-wa-draft-url');
                    if (!draftUrl || waDraftBtn.disabled) return;
                    waDraftBtn.disabled = true;
                    var originalHtml = waDraftBtn.innerHTML;
                    waDraftBtn.textContent = 'Drafting…';
                    fetch(draftUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken(),
                        },
                        body: JSON.stringify({
                            call_status: callStatusInput ? callStatusInput.value : 'connected',
                            remarks: remarksEl ? remarksEl.value : '',
                            next_followup_at: followupAtEl ? followupAtEl.value : '',
                            next_followup_reason: followupReasonEl ? followupReasonEl.value : '',
                        }),
                        credentials: 'same-origin',
                    }).then(function (r) {
                        return r.json().catch(function () { return null; });
                    }).then(function (res) {
                        if (res && res.ok && res.draft) {
                            waMessageEl.value = res.draft;
                            evaluateForm();
                        } else {
                            notify('error', 'Could not draft WhatsApp message.');
                        }
                    }).catch(function () {
                        notify('error', 'Could not draft WhatsApp message.');
                    }).finally(function () {
                        waDraftBtn.disabled = false;
                        waDraftBtn.innerHTML = originalHtml;
                    });
                });
            }
        }

        // Document delegated triggers (Add / Edit / Delete / Party toggle)
        $(document).off('change.mclParty', '.js-call-log-party-type').on('change.mclParty', '.js-call-log-party-type', togglePartyPanels);

        $(document).off('click.mclAdd', '.js-add-call-log-btn').on('click.mclAdd', '.js-add-call-log-btn', function () {
            window.configureCallLogModal('add');
        });

        $(document).off('click.mclEdit', '.js-edit-call-log-btn').on('click.mclEdit', '.js-edit-call-log-btn', function () {
            var $btn = $(this);
            window.configureCallLogModal('edit', $btn.data('followup-id'), {
                partyType: $btn.data('party-type'),
                providerId: $btn.data('provider-id'),
                calledName: $btn.data('called-name'),
                calledNumber: $btn.data('called-number'),
                calledAt: $btn.data('called-at'),
                remarks: $btn.data('remarks'),
                callMedium: $btn.data('call-medium'),
                calledFromNumber: $btn.data('called-from-number'),
                callDirection: $btn.data('call-direction'),
                callFormat: $btn.data('call-format'),
                conferenceParticipants: $btn.attr('data-conference-participants') || '[]',
                callStatus: $btn.data('call-status'),
                durationSeconds: $btn.data('duration-seconds'),
                whatsappStatusLabel: $btn.data('whatsapp-status-label'),
                whatsappSkipReason: $btn.data('whatsapp-skip-reason'),
                hasRecording: String($btn.data('has-recording') || '0'),
                recordingName: $btn.data('recording-name') || '',
            });
        });

        $(document).off('click.mclDelete', '.js-delete-call-log-btn').on('click.mclDelete', '.js-delete-call-log-btn', function () {
            var $btn = $(this);
            var url = $btn.data('url');
            if (!url) return;
            var ask = typeof window.adminConfirm === 'function'
                ? window.adminConfirm('Are you sure?', { danger: true })
                : Promise.resolve(false);
            ask.then(function (ok) {
            if (!ok) {
                return;
            }

            $btn.prop('disabled', true);
            fetch(url, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            }).then(function (response) {
                if (!response.ok) throw new Error('delete failed');
                window.location.reload();
            }).catch(function () {
                $btn.prop('disabled', false);
                notify('error', 'Failed to delete call log.');
            });
            });
        });

        $modal.on('shown.bs.modal', function () {
            if (currentFormat() === 'conference') {
                setCallFormat('conference', confRowsEl && confRowsEl.children.length > 0);
            } else {
                togglePartyPanels();
            }
            evaluateForm();
        });

        $modal.on('hidden.bs.modal', function () {
            destroyProviderSelect2();
            destroyConfProviderSelects();
            $providerPreview.addClass('d-none').text('');
            if (waHelper()) waHelper().closeMenu();
        });

        if (currentFormat() === 'conference' && confJsonInput && confJsonInput.value.trim()) {
            try {
                var initialConf = JSON.parse(confJsonInput.value);
                if (Array.isArray(initialConf) && initialConf.length > 0) {
                    resetConferenceParticipants(initialConf);
                }
            } catch (_e) {
                // ignore malformed old JSON
            }
        }

        if (String($modal.data('has-errors')) === '1') {
            var oldMode = String($modal.data('old-mode') || 'add');
            var oldFollowupId = $modal.data('old-followup-id') || '';
            if (oldMode === 'edit' && oldFollowupId) {
                $('#call-log-mode-input').val('edit');
                $('#call-log-followup-id-input').val(oldFollowupId);
                $('#call-log-method-input').val('PUT').prop('disabled', false);
                $form.attr('action', ($form.data('update-url-template') || '').replace('__FOLLOWUP__', oldFollowupId));
                $('#addCallLogModalLabel').text(labels.editTitle);
            }
            togglePartyPanels();
            evaluateForm();
            if (typeof window.leadShowModal === 'function') {
                window.leadShowModal($modal);
            } else if (typeof $modal.modal === 'function') {
                $modal.modal('show');
            }
        } else {
            togglePartyPanels();
            evaluateForm();

            // Support deep-linking from Staff Away Gap modal/timeline (?open_call_log=1&call_medium=direct&called_at=...&call_dur_min=...&call_dur_sec=...)
            try {
                var qs = new URLSearchParams(window.location.search || '');
                if (qs.get('open_call_log') === '1') {
                    var prefMedium = qs.get('call_medium') || 'direct';
                    var $mediumBtn = $modal.find('.mcl-pill-btn[data-mcl-medium="' + prefMedium + '"]');
                    if ($mediumBtn.length) {
                        $mediumBtn.trigger('click');
                    }
                    var prefCalledAt = qs.get('called_at');
                    if (prefCalledAt) {
                        $('#call-log-called-at-input').val(prefCalledAt);
                    }
                    var prefMin = qs.get('call_dur_min');
                    var prefSec = qs.get('call_dur_sec');
                    if (prefMin !== null && prefMin !== '') {
                        $('#mcl-duration-min').val(prefMin);
                    }
                    if (prefSec !== null && prefSec !== '') {
                        $('#mcl-duration-sec').val(prefSec);
                    }
                    togglePartyPanels();
                    evaluateForm();
                    setTimeout(function () {
                        if (typeof window.leadShowModal === 'function') {
                            window.leadShowModal($modal);
                        } else if (typeof $modal.modal === 'function') {
                            $modal.modal('show');
                        }
                    }, 180);
                }
            } catch (_e) {
                // ignore URLSearchParams errors
            }
        }
    });
})(jQuery);
