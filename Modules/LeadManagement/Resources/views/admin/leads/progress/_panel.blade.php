@php
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $lp = $leadProgress;
    $p = $lp['progress'];
    $closed = $p->step === $C::CLOSED;
    $canEdit = ! $closed && auth()->user()?->can('lead_update');
    $currentIdx = $C::stepIndex($closed ? $p->closed_from_step : $p->step);
    $ai = (array) ($p->ai_facts ?? []);
    $money = fn ($v) => $v ? '₹'.number_format((float) $v) : '—';
    $discussionAttempt = $lp['attempts']->first(fn ($a) => $p->discussion_provider_name && ($p->discussion_provider_id ? $a->provider_id === $p->discussion_provider_id : $a->provider_name === $p->discussion_provider_name));
    $hasAvailable = $lp['attempts']->contains(fn ($a) => $a->response === 'available');
    $confirmLink = null;
    if (class_exists(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class)) {
        $confirmLink = app(\Modules\PaymentModule\Services\PaymentLinkSettlementService::class)->syncLeadConfirmation($lead);
        $p = $p->fresh() ?? $p;
        $lp['progress'] = $p;
    }
    $advanceStatus = $p->advance_status ?: 'not_asked';
    $advanceDone = in_array($advanceStatus, $C::confirmationSettledStatuses(), true);
    $advanceWaitingPay = in_array($advanceStatus, ['qr_sent', 'requested'], true);
    $confirmLinkPending = $confirmLink && $confirmLink->status === \Modules\PaymentModule\Entities\PaymentLink::STATUS_PENDING;
    $showConfirmLinkBox = in_array($advanceStatus, ['pay_now', 'requested'], true);
    $advanceTrail = [
        ['key' => 'ask', 'label' => 'Ask customer'],
        ['key' => 'collect', 'label' => $advanceStatus === 'pay_on_site' ? 'Pay on site' : 'Collect payment'],
        ['key' => 'paid', 'label' => $advanceStatus === 'waived' ? 'Waived' : ($advanceStatus === 'waiver_requested' ? 'Waiver requested' : ($advanceStatus === 'refused' ? 'Does not want to pay' : ($advanceStatus === 'pay_on_site' ? 'Pay on site' : 'Payment received')))],
        ['key' => 'book', 'label' => 'Create booking'],
    ];
    $advanceAt = match ($advanceStatus) {
        'pay_now' => 1,
        'qr_sent', 'requested', 'waiver_requested', 'refused' => 2,
        'paid', 'waived', 'pay_on_site' => 3,
        default => 0,
    };
    $customer = is_array($customerTypeEditData ?? null) ? $customerTypeEditData : [];
    $progressService = app(\Modules\LeadManagement\Services\LeadProgressService::class);
    $qualifyFacts = $progressService->qualifyFacts($lead, $p);
    $qualified = collect($qualifyFacts)->every(fn ($fact) => ! empty($fact['ok']));
    $qualifySaved = collect($qualifyFacts)->filter(fn ($fact) => ! empty($fact['ok']))->count();
    $qualifyTotal = count($qualifyFacts);
    $quoteWaiting = $progressService->progressQuoteWaiting($p);
    $quoteNotNeeded = $progressService->progressQuoteNotNeeded($p);
    $quoteWaitCopy = $C::quoteWaitCopy($p->discussion_mode);
    $discussionChoice = $p->discussion_mode === 'not_needed' ? 'book_direct' : ($p->discussion_mode ? 'yes' : '');
    $confirmationSettled = $progressService->confirmationSettled($p);
    $aiQuote = ! $p->quoted_price && ! empty($ai['quoted_price']) ? $ai['quoted_price'] : null;
    $aiBudget = ! $p->customer_budget && ! $p->budget_unknown && ! empty($ai['customer_budget']) ? $ai['customer_budget'] : null;
    $quoteAfterVisit = $progressService->progressQuotesAfterVisit($p);
    $priceQuotedYes = ! $quoteWaiting && ! $quoteNotNeeded && ! empty($p->quoted_price);
    $customerSaid = $progressService->progressCustomerPriceNote($p);
    $priceAgreedNo = $priceQuotedYes && ! $p->price_agreed && $customerSaid !== '';
    $confirmAmount = $C::confirmationMoney();
    $confirmAmountValue = old('return_lead_id') == ($lead->id ?? null) && old('amount') !== null
        ? old('amount')
        : (function_exists('booking_confirmation_amount_per_service')
            ? round((float) booking_confirmation_amount_per_service(), 2)
            : 100.0);
    $pendingConfirmLink = $confirmLinkPending ? $confirmLink : null;
    $shareConfirmUrl = $pendingConfirmLink ? $pendingConfirmLink->shareUrl() : null;
    $confirmLinkStatus = $confirmLink?->status;
    $confirmLinkAmount = $confirmLink ? '₹'.number_format((float) $confirmLink->amount, 2) : $confirmAmount;
    $confirmCustomerPhone = trim((string) ($lead->phone_number ?? ''));
    $confirmOtherPhones = collect(($linkedPhoneInfo ?? [])['other_phones'] ?? [])
        ->map(fn ($row) => trim((string) ($row['display'] ?? $row['phone_digits'] ?? '')))
        ->filter(fn ($phone) => $phone !== '' && $phone !== $confirmCustomerPhone)
        ->unique()
        ->values();
    $stepHelp = [
        $C::NEW => 'Call or WhatsApp the customer. Recorded calls and the official WhatsApp count as proof.',
        $C::QUALIFY => 'Save the full job before finding a provider: urgency, zone, area, category, subcategory, when they need it, and job details.',
        $C::FIND_PROVIDER => 'Add each provider you tried. One available provider moves the lead on.',
        $C::DISCUSSION => 'Ask whether the customer and provider talked about the job.',
        $C::NEGOTIATION => $quoteNotNeeded
            ? 'No quote is needed. Continue to confirm the booking.'
            : ($quoteWaiting
                ? $quoteWaitCopy['save']
                : ($priceAgreedNo
                    ? 'The customer did not agree. Keep negotiating, or cancel the lead.'
                    : 'Enter the quote, then ask whether the customer agreed.')),
        $C::CONFIRM => match ($p->advance_status) {
            'pay_now' => 'Customer will pay '.$confirmAmount.' before booking. Generate a payment link, or share the QR.',
            'qr_sent' => 'QR is with the customer. Mark payment received when '.$confirmAmount.' arrives.',
            'requested' => 'Share the payment link. Status updates when the customer pays.',
            'paid' => $confirmAmount.' received. Create the booking.',
            'pay_on_site' => 'Customer will pay '.$confirmAmount.' on the site visit. Create the booking.',
            'waived' => 'Confirmation amount waived. Create the booking.',
            'waiver_requested' => 'Waiver is waiting for a manager.',
            'refused' => 'Customer does not want to pay. Cancel the lead, or ask again.',
            default => 'Ask how the customer wants to pay the '.$confirmAmount.' confirmation amount.',
        },
    ];
@endphp
<section class="panel lp" id="lead-progress">
    <div class="panel__head lp-panel-head">
        <h2 class="panel__title"><span class="material-icons">route</span> Lead progress</h2>
        <div class="lp-head-current">
            <span class="lp-kicker" data-lp-now-kicker>{{ $closed ? 'Closed' : 'Current' }}</span>
            <strong data-lp-now-title>{{ $closed ? $C::label($C::OUTCOMES, $p->outcome) : $C::stepLabel($p->step) }}</strong>
        </div>
        @if($canEdit)
            <div class="lp-nav" id="lp-nav">
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-nav="back"><span class="material-icons" aria-hidden="true">chevron_left</span>Back</button>
                <button type="button" class="ld-btn ld-btn-ghost d-none" data-lp-nav="current"><span class="material-icons" aria-hidden="true">flag</span>Lead step</button>
                <button type="button" class="ld-btn ld-btn-ghost" data-lp-nav="next">Next<span class="material-icons" aria-hidden="true">chevron_right</span></button>
            </div>
        @endif
    </div>
    <div class="panel__body">
        <div class="lp-notice d-none" id="lp-notice" role="status"></div>
        <ol class="lp-steps">
            @foreach($C::STEPS as $key => $label)
                @php
                    $i = $C::stepIndex($key);
                    $state = $key === $p->step ? 'is-current' : ($i < $currentIdx || ($closed && $i === $currentIdx) ? 'is-done' : '');
                    $reachable = ! $closed && $key !== $C::CLOSED && $i <= $currentIdx;
                    $nowLabel = '';
                    if ($state === 'is-current') {
                        $nowLabel = ($key === $C::CONFIRM && $advanceStatus !== 'not_asked')
                            ? $C::label($C::ADVANCE, $advanceStatus)
                            : 'Current';
                    }
                @endphp
                <li class="lp-step {{ $state }} {{ $reachable ? 'is-reachable' : 'is-locked' }}">
                    @if($reachable)
                        <button type="button" class="lp-step__btn" data-lp-step="{{ $key }}" aria-label="Open {{ $label }}">
                            <span class="lp-step__dot">{{ $state === 'is-done' ? '✓' : $i + 1 }}</span>
                            <span class="lp-step__label">{{ $label }}</span>
                            <span class="lp-step__now">{{ $nowLabel }}</span>
                        </button>
                    @else
                        <span class="lp-step__dot">{{ $state === 'is-done' ? '✓' : $i + 1 }}</span>
                        <span class="lp-step__label">{{ $label }}</span>
                        <span class="lp-step__now">{{ $nowLabel }}</span>
                    @endif
                </li>
            @endforeach
        </ol>

        @if($closed)
            <div class="lp-box">
                <div class="lp-kicker">Outcome</div>
                <div class="lp-big">{{ $C::label($C::OUTCOMES, $p->outcome) }}</div>
                <div class="lp-sub">Closed from <strong>{{ $C::stepLabel($p->closed_from_step) }}</strong> · {{ $p->closed_at?->format('d M Y, h:i A') }}@if($p->closed_by && isset($lp['names'][$p->closed_by])) · {{ $lp['names'][$p->closed_by] }}@endif</div>
            </div>
        @endif
        @if(!empty($lp['risks']))
            <div class="d-flex flex-wrap gap-1 mb-2">
                @foreach($lp['risks'] as $risk)
                    <span class="chip chip--warning">{{ $risk }}</span>
                @endforeach
            </div>
        @endif
        @if(! $closed)
            <div class="lp-sub mb-2" data-lp-now-help>{{ $stepHelp[$p->step] ?? '' }}</div>
        @endif

        @if($p->advance_status === 'waiver_requested' && ! $closed)
            <div class="alert alert-warning py-2 px-3 mt-2 mb-0 d-flex flex-wrap align-items-center gap-2 small">
                <span class="me-auto">Waiver requested by {{ $lp['names'][(string) $p->waiver_requested_by] ?? 'staff' }}: {{ $p->advance_note }}</span>
                @if($lp['manager'])
                    <button type="button" class="ld-btn ld-btn-success" data-lp-post="{{ route('admin.lead.progress.waiver', $lead->id) }}" data-decision="approve"><span class="material-icons" aria-hidden="true">check</span>Approve</button>
                    <button type="button" class="ld-btn ld-btn-danger-outline" data-lp-post="{{ route('admin.lead.progress.waiver', $lead->id) }}" data-decision="reject"><span class="material-icons" aria-hidden="true">close</span>Reject</button>
                @endif
            </div>
        @endif

        @if($canEdit)
            <div class="lp-fixing d-none" id="lp-fixing"></div>
            <div class="lp-work" id="lp-work">
                <div class="lp-step-panel {{ $p->step === $C::NEW ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::NEW }}">
                    <div class="lp-form lp-form--step">
                        <div class="lp-step-intro">
                            <div>
                                <div class="lp-kicker">First contact</div>
                                <div class="lp-q__label mb-1">Reach the customer, then save proof</div>
                                <div class="lp-sub mb-0">A recorded call or the official WhatsApp counts. If you spoke another way, add that contact here.</div>
                            </div>
                            <span class="lp-step-badge">Step 1</span>
                        </div>
                        <div class="lp-actions">
                            <a href="{{ request()->fullUrlWithQuery(['activity' => 'proof']) }}#lead-activity" class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">add_comment</span>Add other contact</a>
                        </div>
                    </div>
                </div>

                <div class="lp-step-panel {{ $p->step === $C::QUALIFY ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::QUALIFY }}">
                    <div class="lp-form lp-form--step">
                        <div class="lp-step-intro">
                            <div>
                                <div class="lp-kicker">Qualify the job</div>
                                <div class="lp-q__label mb-1">Save the full job before finding a provider</div>
                                <div class="lp-sub mb-0">{{ $qualifySaved }} of {{ $qualifyTotal }} facts saved</div>
                            </div>
                            <span class="lp-step-badge {{ $qualified ? 'is-ready' : '' }}">{{ $qualified ? 'Ready' : $qualifySaved.'/'.$qualifyTotal }}</span>
                        </div>
                        <div class="lp-qualify-meter" aria-hidden="true"><span style="width: {{ $qualifyTotal ? round(($qualifySaved / $qualifyTotal) * 100) : 0 }}%"></span></div>
                        <div class="lp-facts lp-facts--qualify">
                            @foreach($qualifyFacts as $fact)
                                <div class="{{ ! empty($fact['ok']) ? 'is-saved' : 'is-missing' }}">
                                    <span>{{ $fact['label'] }}</span>
                                    <strong>{{ ! empty($fact['ok']) ? ($fact['value'] !== '' ? $fact['value'] : 'Saved') : 'Missing' }}</strong>
                                </div>
                            @endforeach
                        </div>
                        <div class="lp-actions lp-actions--bar">
                            @if(! $qualified)
                                <div class="lp-actions__main">
                                    <button type="button" class="ld-btn ld-btn-primary" data-bs-toggle="modal" data-bs-target="#leadCustomerModal"><span class="material-icons" aria-hidden="true">edit_note</span>Fill missing details</button>
                                </div>
                            @else
                                <div class="lp-ready mb-0"><span class="material-icons" aria-hidden="true">check_circle</span>The job is ready. Find a provider next.</div>
                                <div class="lp-actions__main">
                                    <button type="button" class="ld-btn ld-btn-success" data-lp-step="{{ $C::FIND_PROVIDER }}"><span class="material-icons" aria-hidden="true">person_search</span>Find provider</button>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="lp-step-panel {{ $p->step === $C::FIND_PROVIDER ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::FIND_PROVIDER }}">
                    @if(! $qualified)
                        <div class="lp-form lp-form--step">
                            <div class="lp-step-intro">
                                <div>
                                    <div class="lp-kicker">Find provider</div>
                                    <div class="lp-q__label mb-1">Finish qualify first</div>
                                    <div class="lp-sub mb-0">Save the full job, then add the providers you tried.</div>
                                </div>
                            </div>
                            <div class="lp-actions">
                                <button type="button" class="ld-btn ld-btn-primary" data-bs-toggle="modal" data-bs-target="#leadCustomerModal"><span class="material-icons" aria-hidden="true">edit_note</span>Fill missing details</button>
                            </div>
                        </div>
                    @else
                        @include('leadmanagement::admin.leads.progress._add-provider-form', [
                            'lead' => $lead,
                            'C' => $C,
                            'kicker' => 'Add a provider you tried',
                            'callLogs' => $callLogs ?? collect(),
                            'leadProgress' => $lp,
                        ])
                        @foreach($lp['attempts'] as $a)
                            @include('leadmanagement::admin.leads.progress._attempt-row', [
                                'a' => $a,
                                'lead' => $lead,
                                'C' => $C,
                                'canEdit' => $canEdit,
                                'showRemove' => true,
                                'callLogs' => $callLogs ?? collect(),
                                'leadProgress' => $lp,
                            ])
                        @endforeach
                    @endif
                </div>

                <div class="lp-step-panel {{ $p->step === $C::DISCUSSION ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::DISCUSSION }}">
                    <form class="lp-form lp-form--step" action="{{ route('admin.lead.progress.details', $lead->id) }}" id="lp-discussion">
                        <div class="lp-step-intro">
                            <div>
                                <div class="lp-kicker">Provider discussion</div>
                                <div class="lp-q__label mb-0">Did the customer and provider talk about the job?</div>
                            </div>
                            <span class="lp-step-badge">Step 4</span>
                        </div>
                        <div class="lp-q">
                            <div class="lp-q__label d-none">Did the customer and provider talk about the job?</div>
                            <div class="lp-choice-grid lp-choice-grid--3">
                                <label class="lp-choice lp-choice--pay">
                                    <input type="radio" name="discussion_choice" value="yes" data-lp-discussion-choice @checked($discussionChoice === 'yes')>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">forum</span>
                                        <strong>Yes, they talked</strong>
                                        <small>Save how they spoke and which provider</small>
                                    </span>
                                </label>
                                <label class="lp-choice lp-choice--site">
                                    <input type="radio" name="discussion_choice" value="not_yet" data-lp-discussion-choice @checked($discussionChoice === '')>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">schedule</span>
                                        <strong>Not yet</strong>
                                        <small>Stay here and arrange the talk</small>
                                    </span>
                                </label>
                                <label class="lp-choice lp-choice--info">
                                    <input type="radio" name="discussion_choice" value="book_direct" data-lp-discussion-choice @checked($discussionChoice === 'book_direct')>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">event_available</span>
                                        <strong>Book without talking</strong>
                                        <small>Skip the provider talk</small>
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="lp-grid lp-grid--2 {{ $discussionChoice === 'yes' ? '' : 'd-none' }}" data-lp-discussion-talked>
                            <div>
                                <label class="form-label">How they spoke</label>
                                <select name="discussion_mode" class="form-select js-select" data-dropdown-parent="#lead-progress" data-lp-discussion-mode>
                                    <option value="">Select</option>
                                    @foreach($C::DISCUSSION_TALKED_MODES as $k => $v)<option value="{{ $k }}" @selected($p->discussion_mode === $k)>{{ $v }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label">Provider</label>
                                <select name="discussion_attempt_id" class="form-select js-select" data-dropdown-parent="#lead-progress" data-lp-discussion-provider>
                                    <option value="">{{ $lp['attempts']->isEmpty() ? 'Add a provider first' : 'Select' }}</option>
                                    @foreach($lp['attempts'] as $a)<option value="{{ $a->id }}" @selected($discussionAttempt?->id === $a->id)>{{ $a->provider_name }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="lp-sub {{ $discussionChoice === 'book_direct' ? '' : 'd-none' }}" data-lp-discussion-direct>The customer will book without talking to the provider. Next, quote a price only if they need one.</div>
                        <div class="lp-sub {{ $discussionChoice === '' ? '' : 'd-none' }}" data-lp-discussion-wait>They have not talked yet. Save this, then arrange the discussion.</div>
                        <div class="lp-actions lp-actions--bar">
                            <div class="lp-actions__side">
                                <button type="button" class="ld-btn ld-btn-ghost" data-lp-step="{{ $C::FIND_PROVIDER }}"><span class="material-icons" aria-hidden="true">swap_horiz</span>Change provider</button>
                            </div>
                            <div class="lp-actions__main">
                                <button class="ld-btn ld-btn-primary"><span class="material-icons" aria-hidden="true">save</span>Save</button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="lp-step-panel {{ $p->step === $C::NEGOTIATION ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::NEGOTIATION }}">
                    <form class="lp-form lp-form--step" action="{{ route('admin.lead.progress.details', $lead->id) }}" id="lp-price" data-lp-site-visit="{{ $p->discussion_mode === 'site_visit' ? '1' : '0' }}">
                        <div class="lp-step-intro">
                            <div>
                                <div class="lp-kicker">Price negotiation</div>
                                <div class="lp-q__label mb-0">{{ $quoteNotNeeded ? 'No quote is needed. Continue to confirm the booking.' : ($quoteWaiting ? $quoteWaitCopy['save'] : 'Enter the quote, then ask whether the customer agreed.') }}</div>
                            </div>
                            <span class="lp-step-badge">Step 5</span>
                        </div>
                        <input type="hidden" name="quote_after_visit" value="{{ $quoteAfterVisit ? '1' : '0' }}" data-lp-quote-after-visit>
                        <input type="hidden" name="price_agreed" value="{{ $p->price_agreed ? '1' : '0' }}" data-lp-price-agreed>
                        <div class="lp-q">
                            <div class="lp-q__label">Has the price been quoted?</div>
                            <div class="lp-choice-grid lp-choice-grid--3">
                                <label class="lp-choice lp-choice--pay">
                                    <input type="radio" name="price_quoted_choice" value="yes" data-lp-price-quoted @checked($priceQuotedYes)>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">request_quote</span>
                                        <strong>Yes</strong>
                                        <small>Enter the quoted price</small>
                                    </span>
                                </label>
                                <label class="lp-choice lp-choice--site">
                                    <input type="radio" name="price_quoted_choice" value="wait" data-lp-price-quoted @checked($quoteWaiting)>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">hourglass_top</span>
                                        <strong>{{ $quoteWaitCopy['choice'] }}</strong>
                                        <small>{{ $quoteWaitCopy['help'] }}</small>
                                    </span>
                                </label>
                                <label class="lp-choice lp-choice--info">
                                    <input type="radio" name="price_quoted_choice" value="none" data-lp-price-quoted @checked($quoteNotNeeded)>
                                    <span>
                                        <span class="lp-choice__icon material-icons" aria-hidden="true">money_off</span>
                                        <strong>No quote needed</strong>
                                        <small>Customer does not need a price</small>
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="lp-sub mb-2 {{ $quoteWaiting ? '' : 'd-none' }}" data-lp-quote-after-visit-help>{{ $quoteWaitCopy['save'] }}</div>
                        <div class="lp-sub mb-2 {{ $quoteNotNeeded ? '' : 'd-none' }}" data-lp-quote-not-needed-help>No price will be saved. Continue to confirm the booking.</div>
                        <div data-lp-quote-fields class="{{ $priceQuotedYes ? '' : 'd-none' }}">
                            <div class="lp-q lp-q--sub">
                                <div class="lp-q__label">Quoted price (₹)</div>
                                <input type="number" min="0" step="1" name="quoted_price" class="form-control" value="{{ $p->quoted_price ? (float) $p->quoted_price : ($aiQuote ?: '') }}" data-lp-quoted-price>
                            </div>
                            @if($aiQuote && ! $p->quoted_price)<div class="lp-sub mt-1">AI heard a quote of {{ $money($aiQuote) }}. Check it, then save.</div>@endif
                            <div class="lp-q {{ ($priceQuotedYes && ($p->quoted_price || $aiQuote)) ? '' : 'd-none' }}" data-lp-agreed-question>
                                <div class="lp-q__label">Did the customer agree to this price?</div>
                                <div class="lp-choice-grid">
                                    <label class="lp-choice lp-choice--pay">
                                        <input type="radio" name="price_agreed_choice" value="yes" data-lp-price-agreed-choice @checked($p->price_agreed)>
                                        <span>
                                            <span class="lp-choice__icon material-icons" aria-hidden="true">thumb_up</span>
                                            <strong>Yes</strong>
                                            <small>They accepted the quote</small>
                                        </span>
                                    </label>
                                    <label class="lp-choice lp-choice--refuse">
                                        <input type="radio" name="price_agreed_choice" value="no" data-lp-price-agreed-choice @checked($priceAgreedNo)>
                                        <span>
                                            <span class="lp-choice__icon material-icons" aria-hidden="true">thumb_down</span>
                                            <strong>No</strong>
                                            <small>Write what they said</small>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="lp-q lp-q--sub {{ $priceAgreedNo ? '' : 'd-none' }}" data-lp-customer-said>
                                <div class="lp-q__label">What did the customer say?</div>
                                <textarea name="customer_price_note" class="form-control" rows="3" maxlength="500" placeholder="Write what the customer said about the price" data-lp-customer-price-note>{{ $customerSaid }}</textarea>
                            </div>
                        </div>
                        <div class="lp-disagree {{ $priceAgreedNo ? '' : 'd-none' }}" data-lp-disagree-next>
                            <div class="lp-callout lp-callout--warn">
                                <span class="material-icons" aria-hidden="true">info</span>
                                <div>
                                    <strong>Customer did not agree</strong>
                                    <span>Change the quote to keep negotiating, or cancel the lead.</span>
                                </div>
                            </div>
                            <div class="lp-actions">
                                <button type="button" class="ld-btn ld-btn-danger" data-lp-cancel-lead><span class="material-icons" aria-hidden="true">cancel</span>Cancel lead</button>
                            </div>
                        </div>
                        <div class="lp-actions lp-actions--bar {{ ($quoteWaiting || $quoteNotNeeded || $p->price_agreed || $priceAgreedNo) ? '' : 'd-none' }}" data-lp-price-save>
                            <div class="lp-actions__main">
                                <button class="ld-btn ld-btn-primary" data-lp-price-save-label>
                                    <span class="material-icons" aria-hidden="true">save</span>
                                    <span data-lp-btn-text>{{ ($quoteWaiting || $quoteNotNeeded) ? 'Save' : 'Save price' }}</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="lp-step-panel {{ $p->step === $C::CONFIRM ? '' : 'd-none' }}" data-lp-step-panel="{{ $C::CONFIRM }}">
                    <form class="lp-form lp-form--step lp-form--confirm" action="{{ route('admin.lead.progress.advance', $lead->id) }}" id="lp-advance">
                        <div class="lp-step-intro">
                            <div>
                                <div class="lp-kicker">Confirm booking</div>
                                <div class="lp-q__label mb-0">Collect {{ $confirmAmount }}, then create the booking</div>
                            </div>
                            <div class="lp-step-intro__meta">
                                <span class="lp-amount-chip">{{ $confirmAmount }}</span>
                                <span class="lp-step-badge {{ $advanceDone ? 'is-ready' : '' }}">{{ $advanceDone ? 'Ready' : 'Step 6' }}</span>
                            </div>
                        </div>
                        <input type="hidden" name="advance_status" value="{{ $advanceStatus }}">
                        <ol class="lp-advance">
                            @foreach($advanceTrail as $i => $item)
                                @php
                                    $done = $i < $advanceAt;
                                    $current = $i === $advanceAt;
                                    $blocked = in_array($advanceStatus, ['refused', 'waiver_requested'], true) && $i === 2;
                                @endphp
                                <li class="lp-advance__step {{ $done ? 'is-done' : '' }} {{ $current ? 'is-current' : '' }} {{ $blocked ? 'is-blocked' : '' }}">
                                    <span class="lp-advance__dot">{{ $done ? '✓' : $i + 1 }}</span>
                                    <span class="lp-advance__label">{{ $item['label'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                        @if($advanceDone)
                            <div class="lp-callout lp-callout--ok">
                                <span class="material-icons" aria-hidden="true">verified</span>
                                <div>
                                    @if($advanceStatus === 'waived')
                                        <strong>Confirmation amount waived</strong>
                                        <span>Create the booking for this lead.</span>
                                    @elseif($advanceStatus === 'pay_on_site')
                                        <strong>Pay on site visit</strong>
                                        <span>Collect {{ $confirmAmount }} when the provider visits, then create the booking.</span>
                                    @else
                                        <strong>{{ $confirmAmount }} received</strong>
                                        <span>Create the booking for this lead.</span>
                                    @endif
                                </div>
                            </div>
                            <div class="lp-actions lp-actions--bar">
                                <div class="lp-actions__side">
                                    @if($advanceStatus === 'pay_on_site')
                                        <button type="button" class="ld-btn ld-btn-ghost" data-lp-advance="not_asked"><span class="material-icons" aria-hidden="true">replay</span>Ask again</button>
                                    @endif
                                </div>
                                <div class="lp-actions__main">
                                    <a href="{{ route('admin.booking.create-from-lead', ['lead' => $lead->id, 'context' => 'lead']) }}" class="ld-btn ld-btn-success workflow-gated-link js-lead-create-booking" data-workflow-action="{{ \Modules\AdminModule\Support\WorkflowStepDefinitions::ACTION_LEAD_CREATE_BOOKING }}" data-ai-focus="create_booking"><span class="material-icons" aria-hidden="true">event_available</span>Create booking</a>
                                </div>
                            </div>
                        @elseif($advanceStatus === 'waiver_requested')
                            <div class="lp-callout lp-callout--warn">
                                <span class="material-icons" aria-hidden="true">hourglass_top</span>
                                <div>
                                    <strong>Waiver requested</strong>
                                    <span>A manager needs to approve it before the booking.</span>
                                </div>
                            </div>
                        @elseif($advanceStatus === 'refused')
                            <div class="lp-callout lp-callout--danger">
                                <span class="material-icons" aria-hidden="true">money_off</span>
                                <div>
                                    <strong>Customer does not want to pay {{ $confirmAmount }}</strong>
                                    <span>Cancel the lead, or ask again if they change their mind.</span>
                                </div>
                            </div>
                            <div class="lp-actions lp-actions--bar">
                                <div class="lp-actions__side">
                                    <button type="button" class="ld-btn ld-btn-ghost" data-lp-advance="not_asked"><span class="material-icons" aria-hidden="true">replay</span>Ask again</button>
                                </div>
                                <div class="lp-actions__main">
                                    <button type="button" class="ld-btn ld-btn-danger" data-lp-cancel-lead><span class="material-icons" aria-hidden="true">cancel</span>Cancel lead</button>
                                </div>
                            </div>
                            @if($lp['manager'])
                                <div class="lp-manager-box">
                                    <label class="form-label">Manager waiver note</label>
                                    <input name="advance_note" class="form-control" maxlength="500" value="{{ $p->advance_note }}" placeholder="Required for a waiver">
                                    <div class="lp-actions lp-actions--bar">
                                        <span class="lp-sub">A waiver needs a manager. Write why, then waive it.</span>
                                        <button type="button" class="ld-btn ld-btn-warning" data-lp-advance="waived"><span class="material-icons" aria-hidden="true">gavel</span>Waive confirmation amount</button>
                                    </div>
                                </div>
                            @endif
                        @elseif($advanceStatus === 'qr_sent')
                            <div class="lp-callout lp-callout--wait">
                                <span class="material-icons" aria-hidden="true">qr_code_2</span>
                                <div>
                                    <strong>QR shared with customer</strong>
                                    <span>When {{ $confirmAmount }} arrives, mark payment received, then create the booking.</span>
                                </div>
                            </div>
                            <div class="lp-actions lp-actions--bar">
                                <div class="lp-actions__side">
                                    <button type="button" class="ld-btn ld-btn-ghost" data-lp-advance="pay_now"><span class="material-icons" aria-hidden="true">swap_horiz</span>Change how they pay</button>
                                    <button type="button" class="ld-btn ld-btn-danger-outline" data-lp-advance="refused"><span class="material-icons" aria-hidden="true">money_off</span>Does not want to pay</button>
                                </div>
                                <div class="lp-actions__main">
                                    <button type="button" class="ld-btn ld-btn-success" data-lp-advance="paid"><span class="material-icons" aria-hidden="true">payments</span>Payment received</button>
                                </div>
                            </div>
                        @elseif($advanceStatus === 'requested' || $advanceStatus === 'pay_now')
                            @if($advanceStatus === 'pay_now')
                                <div class="lp-q">
                                    <div class="lp-q__label">How will the customer pay {{ $confirmAmount }}?</div>
                                    <div class="lp-choice-grid">
                                        <label class="lp-choice lp-choice--pay">
                                            <input type="radio" name="confirm_collect_choice" value="link" data-lp-confirm-collect @checked($shareConfirmUrl || $advanceStatus === 'requested')>
                                            <span>
                                                <span class="lp-choice__icon material-icons" aria-hidden="true">link</span>
                                                <strong>Generate payment link</strong>
                                                <small>Enter the amount, generate the link, then copy it</small>
                                            </span>
                                        </label>
                                        <label class="lp-choice lp-choice--info">
                                            <input type="radio" name="confirm_collect_choice" value="qr_sent" data-lp-confirm-collect>
                                            <span>
                                                <span class="lp-choice__icon material-icons" aria-hidden="true">qr_code_2</span>
                                                <strong>QR share with customer</strong>
                                                <small>Share the QR, then mark payment received</small>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                                <div class="lp-actions lp-actions--bar d-none" data-lp-confirm-qr>
                                    <div class="lp-actions__main">
                                        <button type="button" class="ld-btn ld-btn-info" data-lp-advance="qr_sent"><span class="material-icons" aria-hidden="true">qr_code_2</span>QR shared with customer</button>
                                    </div>
                                </div>
                            @endif
                        @else
                            <div class="lp-q">
                                <div class="lp-q__label">How does the customer want to pay {{ $confirmAmount }}?</div>
                                <div class="lp-choice-grid lp-choice-grid--3">
                                    <label class="lp-choice lp-choice--pay">
                                        <input type="radio" name="confirm_ask_choice" value="pay_now" data-lp-confirm-ask>
                                        <span>
                                            <span class="lp-choice__icon material-icons" aria-hidden="true">payments</span>
                                            <strong>Ready to pay now</strong>
                                            <small>Customer will pay before the booking</small>
                                        </span>
                                    </label>
                                    <label class="lp-choice lp-choice--site">
                                        <input type="radio" name="confirm_ask_choice" value="pay_on_site" data-lp-confirm-ask>
                                        <span>
                                            <span class="lp-choice__icon material-icons" aria-hidden="true">home_work</span>
                                            <strong>Pay on site visit</strong>
                                            <small>Collect the amount when the provider visits</small>
                                        </span>
                                    </label>
                                    <label class="lp-choice lp-choice--refuse">
                                        <input type="radio" name="confirm_ask_choice" value="refused" data-lp-confirm-ask>
                                        <span>
                                            <span class="lp-choice__icon material-icons" aria-hidden="true">money_off</span>
                                            <strong>Does not want to pay</strong>
                                            <small>Cancel the lead</small>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="lp-actions lp-actions--bar d-none" data-lp-confirm-ask-save>
                                <div class="lp-actions__main">
                                    <button class="ld-btn ld-btn-primary" data-lp-confirm-ask-save-btn>
                                        <span class="material-icons" aria-hidden="true">arrow_forward</span>
                                        <span data-lp-btn-text>Continue</span>
                                    </button>
                                </div>
                            </div>
                        @endif
                        @if($p->advance_note && ($advanceDone || $advanceStatus === 'waiver_requested' || $advanceWaitingPay || $advanceStatus === 'pay_now'))
                            <input type="hidden" name="advance_note" value="{{ $p->advance_note }}">
                        @endif
                    </form>
                    @if($showConfirmLinkBox)
                        <div class="lp-pay-box {{ $advanceStatus === 'requested' || $shareConfirmUrl ? '' : 'd-none' }}" data-lp-confirm-link>
                            @can('payment_link_manage')
                                @if($shareConfirmUrl && $pendingConfirmLink)
                                    <div class="lp-pay-box__head">
                                        <div>
                                            <div class="lp-kicker">Share payment link</div>
                                            <div class="lp-sub mb-0">Copy it, or send it on WhatsApp to this number or another number.</div>
                                        </div>
                                    </div>
                                    <div class="lp-link-row">
                                        <input type="text" class="form-control" id="lead-confirm-share" value="{{ $shareConfirmUrl }}" readonly aria-label="Payment link">
                                        <button type="button" class="ld-btn ld-btn-info" id="lead-confirm-copy"><span class="material-icons" aria-hidden="true">content_copy</span><span data-lp-btn-text>Copy</span></button>
                                    </div>
                                    <div class="lp-wa-share" data-lp-wa-share data-send-url="{{ route('admin.payment-links.whatsapp', $pendingConfirmLink->id) }}">
                                        <div class="lp-wa-share__label">WhatsApp</div>
                                        <div class="lp-wa-share__choices">
                                            <label class="lp-wa-chip">
                                                <input type="radio" name="lead_confirm_wa_to" value="this" checked data-lp-wa-to>
                                                <span>This number{{ $confirmCustomerPhone !== '' ? ' · '.$confirmCustomerPhone : '' }}</span>
                                            </label>
                                            @foreach($confirmOtherPhones as $otherPhone)
                                                <label class="lp-wa-chip">
                                                    <input type="radio" name="lead_confirm_wa_to" value="saved:{{ $otherPhone }}" data-lp-wa-to data-phone="{{ $otherPhone }}">
                                                    <span>{{ $otherPhone }}</span>
                                                </label>
                                            @endforeach
                                            <label class="lp-wa-chip">
                                                <input type="radio" name="lead_confirm_wa_to" value="other" data-lp-wa-to>
                                                <span>Other number</span>
                                            </label>
                                        </div>
                                        <div class="lp-wa-share__other d-none" data-lp-wa-other>
                                            <input type="text" class="form-control" id="lead-confirm-wa-phone" maxlength="32" inputmode="tel" autocomplete="off" placeholder="Enter the other number" aria-label="Other WhatsApp number">
                                        </div>
                                        <button type="button" class="ld-btn ld-btn-success" id="lead-confirm-wa-send"><span class="material-icons" aria-hidden="true">chat</span><span data-lp-btn-text>Send WhatsApp</span></button>
                                    </div>
                                @else
                                    <div class="lp-pay-box__head">
                                        <div>
                                            <div class="lp-kicker">Generate payment link</div>
                                            <div class="lp-sub mb-0">Enter the amount, then generate the link.</div>
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('admin.payment-links.store') }}" id="lead-confirm-payment-form" class="lp-pay-generate">
                                        @csrf
                                        <input type="hidden" name="purpose" value="lead_confirmation">
                                        <input type="hidden" name="lead_id" value="{{ $lead->id }}">
                                        <input type="hidden" name="return_lead_id" value="{{ $lead->id }}">
                                        @if(! empty($inModal))
                                            <input type="hidden" name="in_modal" value="1">
                                        @endif
                                        <div class="lp-pay-generate__row">
                                            <div>
                                                <label class="form-label" for="lead-confirm-amount">Amount</label>
                                                <input type="number" name="amount" id="lead-confirm-amount" class="form-control" min="1" step="0.01" value="{{ $confirmAmountValue }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label" for="lead-confirm-note">Note</label>
                                                <input type="text" name="note" id="lead-confirm-note" class="form-control" maxlength="500" value="{{ old('return_lead_id') == $lead->id ? old('note') : '' }}" placeholder="Optional">
                                            </div>
                                            <button type="submit" class="ld-btn ld-btn-info"><span class="material-icons" aria-hidden="true">add_link</span>Generate link</button>
                                        </div>
                                    </form>
                                @endif
                            @else
                                <div class="lp-sub">Ask someone who can manage payment links to generate the link.</div>
                            @endcan
                            <div class="lp-status-box {{ $confirmLinkStatus === 'paid' ? 'is-paid' : ($confirmLinkStatus === 'pending' ? 'is-pending' : ($confirmLink ? 'is-bad' : '')) }}" data-lp-link-status data-status-url="{{ route('admin.lead.progress.confirmation-link', $lead->id) }}" data-pending="{{ $confirmLinkPending ? '1' : '0' }}">
                                <div class="lp-status-box__row">
                                    <span class="lp-kicker">Payment link status</span>
                                    @if($confirmLink)
                                        <strong data-lp-link-status-label>
                                            @if($confirmLinkStatus === 'paid')
                                                Paid
                                            @elseif($confirmLinkStatus === 'pending')
                                                Pending
                                            @elseif($confirmLinkStatus === 'expired')
                                                Expired
                                            @elseif($confirmLinkStatus === 'cancelled')
                                                Cancelled
                                            @else
                                                {{ ucfirst((string) $confirmLinkStatus) }}
                                            @endif
                                        </strong>
                                        <span>{{ $confirmLinkAmount }}</span>
                                    @else
                                        <strong>Not generated</strong>
                                        <span>{{ $confirmAmount }}</span>
                                    @endif
                                    @if($pendingConfirmLink)
                                        @can('payment_link_manage')
                                            <button type="button" class="ld-btn ld-btn-danger-outline" data-bs-toggle="modal" data-bs-target="#leadDeletePaymentLinkModal"><span class="material-icons" aria-hidden="true">delete</span>Delete</button>
                                        @endcan
                                    @endif
                                </div>
                                <div class="lp-sub" data-lp-link-status-help>
                                    @if(! $confirmLink)
                                        Enter the amount and generate the payment link.
                                    @elseif($confirmLinkStatus === 'paid')
                                        Payment received. Create the booking.
                                    @elseif($confirmLinkStatus === 'pending')
                                        Waiting for payment. This updates automatically.
                                    @else
                                        Generate a new payment link to collect the confirmation amount.
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                    @if(in_array($advanceStatus, ['pay_now', 'requested'], true))
                        <div class="lp-actions lp-actions--bar lp-confirm-foot">
                            <div class="lp-actions__side">
                                @if($advanceStatus === 'requested')
                                    <button type="button" class="ld-btn ld-btn-ghost" data-lp-advance="pay_now"><span class="material-icons" aria-hidden="true">swap_horiz</span>Change how they pay</button>
                                @else
                                    <button type="button" class="ld-btn ld-btn-ghost" data-lp-advance="not_asked"><span class="material-icons" aria-hidden="true">replay</span>Ask again</button>
                                @endif
                                <button type="button" class="ld-btn ld-btn-danger-outline" data-lp-advance="refused"><span class="material-icons" aria-hidden="true">money_off</span>Does not want to pay</button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

        @endif
    </div>
</section>

@can('payment_link_manage')
    @if($lead->lead_type === \Modules\LeadManagement\Entities\Lead::TYPE_CUSTOMER && $pendingConfirmLink)
            <div class="modal fade lead-status-modal" id="leadDeletePaymentLinkModal" tabindex="-1" aria-labelledby="leadDeletePaymentLinkModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content lead-status-modal__card">
                        <div class="modal-header lead-status-modal__head">
                            <div class="lead-status-modal__brand">
                                <span class="lead-status-modal__icon" aria-hidden="true">
                                    <span class="material-icons">delete</span>
                                </span>
                                <div>
                                    <h5 class="modal-title" id="leadDeletePaymentLinkModalLabel">{{ translate('Delete_link') }}</h5>
                                    <p class="lead-status-modal__sub">{{ translate('Lead_confirmation') }} · {{ $confirmAmount }}</p>
                                </div>
                            </div>
                            <button type="button" class="lead-status-modal__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}">
                                <span class="material-icons" aria-hidden="true">close</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            {{ translate('Delete_payment_link_confirm') }}
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn--secondary" data-bs-dismiss="modal">{{ translate('Keep_link') }}</button>
                            <form method="POST" action="{{ route('admin.payment-links.delete', $pendingConfirmLink->id) }}">
                                @csrf
                                <input type="hidden" name="return_lead_id" value="{{ $lead->id }}">
                                @if(! empty($inModal))
                                    <input type="hidden" name="in_modal" value="1">
                                @endif
                                <button type="submit" class="btn btn-danger">{{ translate('Delete_link') }}</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
    @endif
@endcan

@push('css_or_js')
<style>
    #lead-progress.lp { font-size: .8125rem; scroll-margin-top: var(--lead-flow-offset, calc(var(--top-chrome-height, 11rem) + 10.5rem)); overflow: visible; color: var(--ld-text, #18181a); }
    #lead-progress .lp-step-panel { scroll-margin-top: calc(var(--lead-flow-offset, 18rem) + 8px); }
    #lead-progress .ld-btn {
        min-height: 38px; padding: .45rem .85rem; border-radius: 10px; gap: .35rem;
        font-size: .78rem; font-weight: 700; box-shadow: none;
    }
    #lead-progress .ld-btn .material-icons { font-size: 18px; line-height: 1; }
    #lead-progress .ld-btn:disabled { opacity: .45; cursor: not-allowed; }
    #lead-progress .ld-btn-primary { background: #25274D; color: #fff; border-color: #25274D; }
    #lead-progress .ld-btn-primary:hover { background: #1A1C38; color: #fff; }
    #lead-progress .ld-btn-success { background: #15803d; color: #fff; border-color: #15803d; }
    #lead-progress .ld-btn-success:hover { background: #166534; color: #fff; }
    #lead-progress .ld-btn-info { background: #0f766e; color: #fff; border-color: #0f766e; }
    #lead-progress .ld-btn-info:hover { background: #115e59; color: #fff; }
    #lead-progress .ld-btn-warning { background: #fff7ed; color: #9a3412; border-color: #fdba74; }
    #lead-progress .ld-btn-warning:hover { background: #ffedd5; color: #9a3412; }
    #lead-progress .ld-btn-danger { background: #dc2626; color: #fff; border-color: #dc2626; }
    #lead-progress .ld-btn-danger:hover { background: #b91c1c; color: #fff; }
    #lead-progress .ld-btn-danger-outline { background: #fff; color: #b91c1c; border-color: #fecaca; }
    #lead-progress .ld-btn-danger-outline:hover { background: #fef2f2; color: #991b1b; border-color: #f87171; }
    #lead-progress .ld-btn-ghost, #lead-progress .ld-btn-outline { background: #fff; color: #334155; border-color: #dbe2ea; }
    #lead-progress .ld-btn-ghost:hover, #lead-progress .ld-btn-outline:hover { background: #f8fafc; color: #25274D; border-color: #94a3b8; }
    #lead-progress .ld-btn:focus-visible { outline: 2px solid #25274D; outline-offset: 2px; }
    .lead-status-modal .btn { display: inline-flex; align-items: center; gap: .3rem; }
    .lead-status-modal .btn .material-icons { font-size: 16px; }
    .lp-panel-head { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem .75rem; }
    .lp-head-current { min-width: 0; }
    .lp-head-current strong { display: block; font-size: .82rem; line-height: 1.2; color: var(--ld-text, #18181a); }
    .lp-nav { display: flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; }
    .lp-steps { display: flex; list-style: none; margin: 0 0 .45rem; padding: .45rem .2rem .35rem; overflow-x: auto; }
    .lp-step { flex: 1 0 78px; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; color: #94a3b8; font-size: .66rem; padding: .2rem .15rem .15rem; }
    .lp-step + .lp-step::before { content: ''; position: absolute; top: 16px; right: 50%; width: 100%; height: 2px; background: #e2e8f0; z-index: 0; }
    .lp-step.is-done + .lp-step::before, .lp-step.is-current::before { background: #16a34a; }
    .lp-step__btn { display: flex; flex-direction: column; align-items: center; width: 100%; border: 0; background: transparent; color: inherit; padding: 0; cursor: pointer; }
    .lp-step.is-locked { cursor: default; }
    .lp-step__dot { position: relative; z-index: 1; width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; background: #f8fafc; border: 2px solid #dbe2ea; font-weight: 700; margin-bottom: .18rem; font-size: .65rem; }
    .lp-step.is-done { color: #166534; }
    .lp-step.is-done .lp-step__dot { background: #16a34a; border-color: #16a34a; color: #fff; }
    .lp-step.is-current { color: var(--ld-primary, #25274D); font-weight: 700; }
    .lp-step.is-current .lp-step__dot { background: var(--ld-primary, #25274D); border-color: var(--ld-primary, #25274D); color: #fff; box-shadow: 0 0 0 4px rgba(37, 39, 77, .14); }
    .lp-step.is-current .lp-step__label { color: var(--ld-primary, #25274D); }
    .lp-step.is-viewing:not(.is-current) .lp-step__dot { box-shadow: 0 0 0 4px rgba(37, 39, 77, .16); }
    .lp-step.is-viewing:not(.is-current) .lp-step__label { color: var(--ld-primary, #25274D); font-weight: 700; }
    .lp-step__now { display: block; margin-top: .1rem; font-size: .56rem; letter-spacing: .04em; text-transform: uppercase; color: var(--ld-primary, #25274D); font-weight: 700; }
    .lp-step__now:empty { display: none; }
    .lp-advance { display: flex; list-style: none; margin: 0 0 .55rem; padding: .15rem 0 .1rem; }
    .lp-advance__step { flex: 1 1 0; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; color: #94a3b8; font-size: .68rem; }
    .lp-advance__step + .lp-advance__step::before { content: ''; position: absolute; top: 11px; right: 50%; width: 100%; height: 2px; background: #e2e8f0; }
    .lp-advance__step.is-done + .lp-advance__step::before, .lp-advance__step.is-current::before { background: #16a34a; }
    .lp-advance__dot { position: relative; z-index: 1; width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; background: #f8fafc; border: 2px solid #dbe2ea; font-weight: 700; margin-bottom: .2rem; font-size: .64rem; }
    .lp-advance__step.is-done { color: #166534; }
    .lp-advance__step.is-done .lp-advance__dot { background: #16a34a; border-color: #16a34a; color: #fff; }
    .lp-advance__step.is-current { color: var(--ld-primary, #25274D); font-weight: 700; }
    .lp-advance__step.is-current .lp-advance__dot { background: var(--ld-primary, #25274D); border-color: var(--ld-primary, #25274D); color: #fff; box-shadow: 0 0 0 4px rgba(37, 39, 77, .14); }
    .lp-advance__step.is-blocked { color: #b45309; }
    .lp-advance__step.is-blocked .lp-advance__dot { background: #fff7ed; border-color: #f59e0b; color: #b45309; }
    .lp-call-log-row { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
    .lp-call-log-row .form-select, .lp-call-log-row .select2-container { flex: 1 1 220px; min-width: 0; }
    .lp-fixing { margin-top: .45rem; padding: .4rem .6rem; border-radius: 8px; background: #fffbeb; border: 1px solid #f1d48a; font-size: .78rem; }
    .lp-status { min-width: 0; flex: 1 1 220px; }
    .lp-status strong { display: block; font-size: .9rem; line-height: 1.25; }
    .lp-status .lp-sub { display: block; margin-top: .1rem; }
    .lp-kicker { font-size: .64rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 700; color: var(--ld-muted, #5e6472); }
    .lp-big { font-size: 1.05rem; font-weight: 700; color: var(--ld-text, #18181a); overflow-wrap: anywhere; }
    .lp-sub { color: var(--ld-muted, #5e6472); font-size: .72rem; }
    .lp-help { margin: .3rem 0 0; color: #334155; }
    .lp-box { border: 1px solid var(--ld-border, #e2e5eb); border-radius: 10px; padding: .75rem .85rem; background: #fff; }
    .lp-todo { margin-top: .7rem; border: 1px solid #f1d48a; border-radius: 10px; overflow: hidden; background: #fffbeb; }
    .lp-todo__head { display: flex; justify-content: space-between; align-items: center; padding: .5rem .75rem; }
    .lp-todo ul { list-style: none; margin: 0; padding: 0; }
    .lp-todo li { display: flex; align-items: center; gap: .6rem; padding: .55rem .75rem; border-top: 1px solid #f1d48a; background: #fff; }
    .lp-todo__text { flex: 1; min-width: 0; }
    .lp-todo__text strong, .lp-todo__text span { display: block; }
    .lp-todo__text span { color: var(--ld-muted, #5e6472); font-size: .74rem; }
    .lp-ready { margin-top: .7rem; padding: .55rem .75rem; border-radius: 10px; background: #f0fdf4; color: #166534; display: flex; align-items: center; gap: .4rem; }
    .lp-ready .material-icons { font-size: 18px; }
    .lp-step-intro__meta { display: flex; align-items: center; gap: .4rem; flex: 0 0 auto; }
    .lp-amount-chip { display: inline-flex; align-items: center; padding: .22rem .6rem; border-radius: 999px; background: #ecfdf5; color: #166534; font-size: .78rem; font-weight: 800; }
    .lp-callout { display: flex; align-items: flex-start; gap: .65rem; margin: .15rem 0 .75rem; padding: .7rem .8rem; border-radius: 12px; border: 1px solid transparent; }
    .lp-callout .material-icons { font-size: 22px; margin-top: .05rem; }
    .lp-callout strong, .lp-callout span { display: block; }
    .lp-callout strong { font-size: .86rem; }
    .lp-callout span { margin-top: .12rem; font-size: .76rem; font-weight: 500; }
    .lp-callout--ok { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
    .lp-callout--wait { background: #f0fdfa; border-color: #99f6e4; color: #115e59; }
    .lp-callout--warn { background: #fff7ed; border-color: #fed7aa; color: #9a3412; }
    .lp-callout--danger { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
    .lp-manager-box { margin-top: .75rem; padding: .75rem; border: 1px dashed #fdba74; border-radius: 12px; background: #fffbeb; }
    .lp-step-panel[data-lp-step-panel="confirm_booking"] {
        padding: .8rem .85rem .75rem; border: 1px solid var(--ld-border, #e2e5eb); border-radius: 14px;
        background: linear-gradient(180deg, #fff 0%, #fbfcfe 100%);
    }
    .lp-form--confirm { padding: 0; border: 0; background: transparent; margin: 0; }
    .lp-form--confirm .lp-step-intro { margin-bottom: .55rem; }
    .lp-form--confirm .lp-advance { margin-bottom: .65rem; }
    .lp-form--confirm .lp-q { margin-bottom: .55rem; }
    .lp-form--confirm .lp-choice-grid,
    .lp-form--confirm .lp-choice-grid--3 { grid-template-columns: 1fr; gap: .4rem; }
    .lp-form--confirm .lp-choice > span {
        flex-direction: row; align-items: center; gap: .6rem;
        min-height: 58px; padding: .55rem .7rem; border-radius: 12px;
    }
    .lp-form--confirm .lp-choice strong,
    .lp-form--confirm .lp-choice small { white-space: normal; }
    .lp-form--confirm .lp-choice__icon { width: 32px; height: 32px; font-size: 18px; margin: 0; flex: 0 0 auto; }
    .lp-form--confirm .lp-choice strong { font-size: .84rem; }
    .lp-form--confirm .lp-choice small { font-size: .72rem; }
    .lp-form--confirm .lp-callout { margin: .1rem 0 .55rem; padding: .6rem .7rem; }
    .lp-form--confirm .lp-actions--bar { margin-top: .55rem; }
    .lp-confirm-foot { margin-top: .65rem; }
    .lp-pay-box { margin-top: .65rem; padding: .7rem .75rem; border: 1px solid #dbe2ea; border-radius: 12px; background: #fff; }
    .lp-pay-box__head { margin-bottom: .5rem; }
    .lp-pay-box .form-label { font-size: .72rem; font-weight: 600; color: var(--ld-muted, #5e6472); margin-bottom: .18rem; }
    .lp-pay-box .form-control {
        height: 38px; border-radius: 9px; border: 1px solid #dce0ea; background: #fbfcfe; font-size: .83rem; color: #1f2937;
    }
    .lp-pay-box .form-control:focus { background: #fff; border-color: var(--ld-primary, #25274D); box-shadow: 0 0 0 3px rgba(37, 39, 77, .12); }
    .lp-pay-generate__row { display: grid; grid-template-columns: 120px minmax(0, 1fr) auto; gap: .5rem; align-items: end; }
    .lp-link-row { display: flex; gap: .4rem; align-items: center; }
    .lp-link-row .form-control { flex: 1; min-width: 0; }
    .lp-wa-share {
        display: flex; flex-wrap: wrap; gap: .4rem; align-items: center;
        margin-top: .55rem; padding: .5rem .55rem; border: 1px solid #dcfce7; border-radius: 10px; background: #f8fffb;
    }
    .lp-wa-share__label { font-size: .72rem; font-weight: 700; color: #166534; }
    .lp-wa-share__choices { display: flex; flex-wrap: wrap; gap: .3rem; }
    .lp-wa-chip { margin: 0; position: relative; }
    .lp-wa-chip input { position: absolute; opacity: 0; pointer-events: none; }
    .lp-wa-chip span { display: inline-flex; align-items: center; min-height: 30px; padding: .2rem .55rem; border: 1px solid #dbe2ea; border-radius: 999px; background: #fff; font-size: .74rem; font-weight: 600; cursor: pointer; text-transform: none; }
    .lp-wa-chip input:checked + span, .lp-wa-chip input:focus-visible + span { border-color: #16a34a; background: #f0fdf4; color: #166534; }
    .lp-wa-share__other { flex: 1 1 170px; min-width: 150px; }
    .lp-wa-share .ld-btn { margin-left: auto; }
    .lp-status-box { margin-top: .55rem; padding: .5rem .6rem; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; }
    .lp-status-box__row { display: flex; flex-wrap: wrap; gap: .35rem .55rem; align-items: center; }
    .lp-status-box__row .lp-kicker { margin-right: auto; }
    .lp-status-box__row strong { font-size: .82rem; }
    .lp-status-box .lp-sub { margin-top: .18rem; }
    .lp-status-box.is-pending { background: #f0fdfa; border-color: #99f6e4; }
    .lp-status-box.is-paid { background: #f0fdf4; border-color: #bbf7d0; }
    .lp-status-box.is-bad { background: #fff7ed; border-color: #fed7aa; }
    @media (max-width: 700px) {
        .lp-pay-generate__row { grid-template-columns: 1fr; }
        .lp-wa-share .ld-btn { margin-left: 0; width: 100%; justify-content: center; }
        .lp-form--confirm .lp-choice > span { min-height: 0; }
    }
    .lp-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .45rem; margin-top: .55rem; }
    .lp-facts > div { background: #f8fafc; border: 1px solid var(--ld-border, #e2e5eb); border-radius: 8px; padding: .4rem .55rem; }
    .lp-facts > div > span:first-child { display: block; font-size: .68rem; color: var(--ld-muted, #5e6472); }
    .lp-facts--qualify { margin-top: .7rem; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .55rem; }
    .lp-facts--qualify > div { min-height: 74px; padding: .6rem .7rem; border-radius: 12px; }
    .lp-facts--qualify > div.is-saved { background: #f0fdf4; border-color: #bbf7d0; }
    .lp-facts--qualify > div.is-missing { background: #fff7ed; border-color: #fed7aa; }
    .lp-facts--qualify strong { display: block; margin-top: .2rem; font-size: .82rem; overflow-wrap: anywhere; }
    .lp-form--step { padding: .85rem .9rem; border-radius: 14px; background: linear-gradient(180deg, #fff 0%, #fbfcfe 100%); }
    .lp-step-intro { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; margin-bottom: .75rem; }
    .lp-step-badge { flex: 0 0 auto; padding: .22rem .55rem; border-radius: 999px; background: #f4f5fb; color: #25274D; font-size: .7rem; font-weight: 700; }
    .lp-step-badge.is-ready { background: #dcfce7; color: #166534; }
    .lp-qualify-meter { height: 6px; border-radius: 999px; background: #eef1f6; overflow: hidden; }
    .lp-qualify-meter span { display: block; height: 100%; background: #25274D; border-radius: inherit; }
    .lp-ai { margin-top: .45rem; padding: .4rem .6rem; border: 1px solid #e9d5ff; border-left: 3px solid #8b5cf6; background: #faf5ff; border-radius: 8px; }
    .lp-ai__row { display: flex; gap: .6rem; align-items: flex-start; }
    .lp-ai__text { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .lp-ai .ld-btn { flex: 0 0 auto; margin-top: .15rem; }
    .lp-work { margin-top: .15rem; }
    .lp-form { margin: .45rem 0 0; padding: .55rem .65rem; border: 1px solid var(--ld-border, #e2e5eb); border-radius: 8px; background: #fff; overflow: visible; }
    .lp-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .4rem .5rem; }
    .lp-grid--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .lp-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .lp-grid .form-select, .lp-grid .form-control, .lp-form .form-control, .lp-form .form-select { width: 100%; min-width: 0; }
    @media (max-width: 700px) { .lp-grid, .lp-grid--2, .lp-grid--3, .lp-ai__row { grid-template-columns: 1fr; display: grid; } }
    .lp-form .form-label, .lp-field .form-label { font-size: .72rem; font-weight: 600; color: var(--ld-muted, #5e6472); margin-bottom: .2rem; }
    .lp-form .form-control, .lp-when .form-control {
        height: 38px; border-radius: 9px; border: 1px solid #dce0ea; background: #fbfcfe; font-size: .83rem; color: #1f2937;
    }
    .lp-form .form-control:focus, .lp-when .form-control:focus { background: #fff; border-color: var(--ld-primary, #25274D); box-shadow: 0 0 0 3px rgba(37, 39, 77, .12); }
    .lp-form input[type=file].form-control { height: auto; padding: .4rem .65rem; }
    .lp-form textarea.form-control { height: auto; min-height: 72px; padding: .45rem .65rem; resize: vertical; line-height: 1.35; }
    .lp-actions { display: flex; flex-wrap: wrap; justify-content: flex-start; align-items: center; gap: .5rem; margin-top: .45rem; }
    .lp-actions .me-auto { margin-right: auto; }
    .lp-actions--bar { justify-content: space-between; gap: .65rem; margin-top: .85rem; padding-top: .75rem; border-top: 1px solid #e8edf3; }
    .lp-actions__side, .lp-actions__main { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
    .lp-actions__main { margin-left: auto; }
    .lp-field { margin-top: .65rem; }
    .lp-when { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, .8fr); gap: .4rem; }
    .lp-field > .lp-when { margin-top: 0; }
    .lp-date:has(input:disabled) { opacity: .65; cursor: default; }
    .lp-date, .lp-file {
        position: relative; display: flex; align-items: center; gap: .4rem; height: 38px; margin: 0;
        padding: 0 .65rem; border-radius: 9px; border: 1px solid #dce0ea; background: #fbfcfe;
        font-size: .83rem; color: #1f2937; cursor: pointer;
    }
    .lp-date input, .lp-file input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    .lp-date span, .lp-file span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .lp-date .material-icons, .lp-file .material-icons { font-size: 18px; color: #5e6472; }
    .lp-date:focus-within, .lp-file:focus-within { background: #fff; border-color: var(--ld-primary, #25274D); box-shadow: 0 0 0 3px rgba(37, 39, 77, .12); }
    .lp-presets { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .5rem; }
    .lp-q { margin: 0 0 .7rem; }
    .lp-q__label { font-size: .82rem; font-weight: 700; color: var(--ld-text, #18181a); margin-bottom: .35rem; }
    .lp-q--sub { margin-left: .15rem; padding-left: .7rem; border-left: 2px solid #e2e5eb; }
    .lp-choice-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
    .lp-choice-grid--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .lp-choice { margin: 0; position: relative; }
    .lp-choice input { position: absolute; opacity: 0; pointer-events: none; }
    .lp-choice > span {
        display: flex; flex-direction: column; align-items: flex-start; gap: .2rem;
        min-height: 108px; padding: .75rem .8rem; border: 1px solid var(--ld-border, #e2e5eb);
        border-radius: 12px; background: #fff; cursor: pointer;
        transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
    }
    .lp-choice__icon {
        width: 32px; height: 32px; border-radius: 9px; display: grid; place-items: center;
        font-size: 18px; margin-bottom: .2rem; background: #f1f5f9; color: #475569;
    }
    .lp-choice strong, .lp-choice small { display: block; text-transform: none; }
    .lp-choice strong { font-size: .86rem; color: var(--ld-text, #18181a); }
    .lp-choice small { margin-top: .1rem; font-size: .74rem; font-weight: 500; color: var(--ld-muted, #5e6472); }
    .lp-choice input:checked + span, .lp-choice input:focus-visible + span {
        border-color: var(--ld-primary, #25274D); background: #f4f5fb; box-shadow: 0 0 0 3px rgba(37, 39, 77, .08);
    }
    .lp-choice--pay .lp-choice__icon { background: #dcfce7; color: #166534; }
    .lp-choice--pay input:checked + span, .lp-choice--pay input:focus-visible + span { border-color: #16a34a; background: #f0fdf4; box-shadow: 0 0 0 3px rgba(22, 163, 74, .12); }
    .lp-choice--site .lp-choice__icon { background: #ffedd5; color: #c2410c; }
    .lp-choice--site input:checked + span, .lp-choice--site input:focus-visible + span { border-color: #f59e0b; background: #fffbeb; box-shadow: 0 0 0 3px rgba(245, 158, 11, .14); }
    .lp-choice--refuse .lp-choice__icon { background: #fee2e2; color: #b91c1c; }
    .lp-choice--refuse input:checked + span, .lp-choice--refuse input:focus-visible + span { border-color: #ef4444; background: #fef2f2; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
    .lp-choice--info .lp-choice__icon { background: #ccfbf1; color: #0f766e; }
    .lp-choice--info input:checked + span, .lp-choice--info input:focus-visible + span { border-color: #0f766e; background: #f0fdfa; box-shadow: 0 0 0 3px rgba(15, 118, 110, .12); }
    .lp-disagree { margin: .2rem 0 .55rem; padding: .55rem .65rem; border-radius: 8px; background: #fff7ed; }
    @media (max-width: 700px) { .lp-choice-grid, .lp-choice-grid--3 { grid-template-columns: 1fr; } }
    .lp-checks { display: flex; flex-direction: column; align-items: flex-start; gap: .4rem; }
    .lp-check { display: inline-flex; align-items: center; gap: .45rem; margin: 0; font-size: .82rem; font-weight: 600; color: var(--ld-text, #18181a); cursor: pointer; }
    .lp-check .form-check-input { margin: 0; width: 1rem; height: 1rem; flex: 0 0 auto; cursor: pointer; }
    .lp-pills { display: flex; flex-wrap: wrap; gap: .4rem; }
    .lp-pill { margin: 0; position: relative; }
    .lp-pill input { position: absolute; opacity: 0; pointer-events: none; }
    .lp-pill span, button.lp-pill {
        display: inline-flex; align-items: center; gap: .25rem; padding: .38rem .7rem;
        border: 1px solid var(--ld-border, #e2e5eb); border-radius: 999px; background: #fff;
        color: var(--ld-text, #18181a); font-size: .75rem; font-weight: 600; cursor: pointer; line-height: 1.2;
        text-transform: none;
    }
    .lp-pill .material-icons { font-size: 15px; }
    .lp-pill input:checked + span, .lp-pill input:focus-visible + span, button.lp-pill:hover, button.lp-pill.is-active {
        border-color: var(--ld-primary, #25274D); background: var(--ld-primary, #25274D); color: #fff;
    }
    .lp-more { margin-top: .45rem; }
    .lp-toggle {
        display: inline-flex; align-items: center; gap: .3rem; border: 1px solid var(--ld-border, #e2e5eb);
        background: #fff; color: var(--ld-primary, #25274D); border-radius: 999px; padding: .35rem .75rem;
        font-size: .75rem; font-weight: 700; cursor: pointer;
    }
    .lp-toggle::before { content: '▸'; font-size: .7rem; }
    .lp-toggle.is-open::before { content: '▾'; }
    .lp-toggle-panel { margin-top: .45rem; }
    .lp-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .4rem 0; border-bottom: 1px solid #f1f5f9; }
    .lp-notice { margin: 0 0 .45rem; padding: .4rem .6rem; border-radius: 8px; font-size: .78rem; }
    .lp-notice.is-error { background: #fff5f5; color: #b42318; border: 1px solid #f1aeb5; }
    .lp-notice.is-success { background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; }
    .lp-attempt {
        display: grid;
        grid-template-columns: minmax(0, 1.05fr) minmax(6.5rem, 8.2rem) minmax(8.5rem, 10.5rem) minmax(0, 1.3fr) auto;
        gap: .4rem .55rem;
        align-items: end;
        margin-top: .45rem;
    }
    .lp-attempt__who { min-width: 0; padding-bottom: .35rem; }
    .lp-attempt__who strong { display: block; overflow-wrap: anywhere; }
    .lp-attempt__actions { display: flex; flex-wrap: wrap; gap: .4rem; padding-bottom: .05rem; }
    .lp-attempt .chip { display: inline-flex; white-space: nowrap; }
    .lp-attempt__call { min-height: 2.1rem; display: flex; align-items: center; }
    .lp-attempt-wrap { margin-top: .45rem; }
    .lp-attempt--read {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .35rem .55rem;
    }
    .lp-attempt--read .lp-attempt__who { flex: 1 1 150px; min-width: 0; padding-bottom: 0; }
    .lp-attempt--read > .lp-sub { flex: 1 1 100%; min-width: 0; overflow-wrap: anywhere; }
    .lp-attempt--read .lp-attempt__actions { margin-left: auto; flex: 0 0 auto; }
    .lp-attempt-change, .lp-attempt-edit { margin-top: .35rem; }
    .lp-attempt .form-select, .lp-attempt .form-control { width: 100%; min-width: 0; }
    @media (max-width: 700px) {
        .lp-attempt, .lp-attempt--read { grid-template-columns: 1fr; align-items: stretch; }
        .lp-panel-head { align-items: flex-start; }
        .lp-nav { width: 100%; justify-content: flex-end; }
        .lp-attempt__who, .lp-attempt__actions { padding-bottom: 0; }
    }
    .lp-timeline { max-height: 420px; overflow: auto; margin-top: .35rem; }
    .lp-tl { border-left: 3px solid #cbd5e1; padding: .3rem .6rem; margin-bottom: .3rem; }
    .lp-tl--call { border-color: #0ea5e9; } .lp-tl--whatsapp { border-color: #22c55e; } .lp-tl--comment { border-color: #f59e0b; }
    .lp-tl--step { border-color: #8b5cf6; } .lp-tl--provider { border-color: #6366f1; } .lp-tl--proof { border-color: #ef4444; }
    .lp-tl__head { display: flex; flex-wrap: wrap; gap: .5rem; align-items: baseline; }
    .lp-tl__body { white-space: pre-wrap; color: #334155; overflow-wrap: anywhere; }
    #lead-progress .select2-container { width: 100% !important; }
    #lead-progress .select2-container--default .select2-selection--single {
        height: 38px !important; min-height: 38px !important; border-radius: 9px !important;
        border: 1px solid #dce0ea !important; background: #fbfcfe !important; display: flex !important; align-items: center !important;
    }
    #lead-progress .select2-container--default.select2-container--open .select2-selection--single,
    #lead-progress .select2-container--default.select2-container--focus .select2-selection--single {
        background: #fff !important; border-color: #25274d !important; box-shadow: 0 0 0 3px rgba(37, 39, 77, .12) !important;
    }
    #lead-progress .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important; padding-left: .65rem !important; padding-right: 2.2rem !important; font-size: .83rem !important; color: #1f2937 !important;
    }
    #lead-progress .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px !important; top: 1px !important; right: 6px !important; }
    .select2-dropdown.lp-select2 { border-color: #dce0ea; border-radius: 9px; overflow: hidden; }
    @media (max-width: 576px) {
        .lp-todo li { align-items: flex-start; flex-wrap: wrap; }
        .lp-when { grid-template-columns: 1fr; }
        .lp-actions--bar, .lp-actions__side, .lp-actions__main { width: 100%; }
        .lp-actions__main { margin-left: 0; }
        .lp-actions__main .ld-btn, .lp-actions__side .ld-btn { flex: 1 1 auto; justify-content: center; }
    }
</style>
@endpush

@push('script')
<script>
(function () {
    var root = document.getElementById('lead-progress');
    if (!root) return;
    function syncLeadFlowOffset() {
        var hero = document.querySelector('.lead-hero');
        var offset = 12;
        if (hero) {
            var stickyTop = parseFloat(window.getComputedStyle(hero).top) || 0;
            offset = stickyTop + hero.offsetHeight + 10;
        }
        document.documentElement.style.setProperty('--lead-flow-offset', offset + 'px');
    }
    syncLeadFlowOffset();
    window.addEventListener('resize', syncLeadFlowOffset);
    var nextAvailableMap = @json(\Modules\LeadManagement\Support\LeadProgressCatalog::PROVIDER_NEXT_AVAILABLE);
    document.getElementById('lead-confirm-copy')?.addEventListener('click', async function () {
        var input = document.getElementById('lead-confirm-share');
        if (!input) return;
        var copyLabel = this.querySelector('[data-lp-btn-text]');
        try {
            await navigator.clipboard.writeText(input.value);
        } catch (e) {
            input.select();
            document.execCommand('copy');
        }
        if (copyLabel) copyLabel.textContent = 'Copied';
    });
    var token = @json(csrf_token());
    var storeKey = 'lp-tab-{{ $lead->id }}';

    function notify(type, msg) {
        if (window.toastr) window.toastr[type](msg);
        var box = document.getElementById('lp-notice');
        if (!box) return;
        box.textContent = msg;
        box.classList.remove('d-none', 'is-error', 'is-success');
        box.classList.add(type === 'error' ? 'is-error' : 'is-success');
    }
    (function () {
        var box = document.querySelector('[data-lp-wa-share]');
        if (!box) return;
        var otherWrap = box.querySelector('[data-lp-wa-other]');
        var otherInput = document.getElementById('lead-confirm-wa-phone');
        var sendBtn = document.getElementById('lead-confirm-wa-send');
        var defaultPhone = @json($confirmCustomerPhone);
        function selectedTo() {
            return box.querySelector('[data-lp-wa-to]:checked');
        }
        function syncOther() {
            var choice = selectedTo();
            var isOther = choice && choice.value === 'other';
            if (otherWrap) otherWrap.classList.toggle('d-none', !isOther);
            if (isOther && otherInput) otherInput.focus();
        }
        box.addEventListener('change', syncOther);
        syncOther();
        sendBtn?.addEventListener('click', function () {
            var choice = selectedTo();
            var phone = defaultPhone;
            if (choice && choice.value === 'other') phone = (otherInput && otherInput.value || '').trim();
            else if (choice && choice.getAttribute('data-phone')) phone = choice.getAttribute('data-phone');
            if (!phone) {
                notify('error', 'Enter the WhatsApp number.');
                if (otherInput) otherInput.focus();
                return;
            }
            var fd = new FormData();
            fd.append('phone', phone);
            sendBtn.disabled = true;
            fetch(box.getAttribute('data-send-url'), {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
            }).then(function (res) {
                sendBtn.disabled = false;
                if (!res.ok || !res.j.success) {
                    var errs = res.j.errors ? Object.values(res.j.errors).flat() : [];
                    notify('error', errs[0] || res.j.message || 'WhatsApp could not be sent.');
                    return;
                }
                var label = sendBtn.querySelector('[data-lp-btn-text]');
                if (label) label.textContent = 'Sent';
                notify('success', res.j.message || 'WhatsApp sent.');
            }).catch(function () {
                sendBtn.disabled = false;
                notify('error', 'WhatsApp could not be sent.');
            });
        });
    })();
    function send(url, body, method, btn) {
        if (btn) btn.disabled = true;
        if (method && method !== 'POST') body.append('_method', method);
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok || !res.j.success) {
                    if (btn) btn.disabled = false;
                    var errs = res.j.errors ? Object.values(res.j.errors).flat() : [];
                    notify('error', errs[0] || res.j.message || 'Something went wrong.');
                    return;
                }
                try {
                    sessionStorage.setItem(storeKey + '-msg', res.j.message);
                    sessionStorage.removeItem(storeKey + '-step');
                } catch (e) {}
                window.location.reload();
            })
            .catch(function () { if (btn) btn.disabled = false; notify('error', 'Network error. Try again.'); });
    }
    try {
        var msg = sessionStorage.getItem(storeKey + '-msg');
        if (msg) { sessionStorage.removeItem(storeKey + '-msg'); setTimeout(function () { notify('success', msg); }, 600); }
    } catch (e) {}

    root.querySelectorAll('form.lp-form .form-label').forEach(function (l, i) {
        var input = l.parentNode.querySelector('select, textarea, input:not([type=hidden])');
        if (input) { input.id = input.id || 'lp-field-' + i; l.htmlFor = input.id; }
    });
    function resetSelect2(select) {
        var $el = jQuery(select);
        if ($el.hasClass('select2-hidden-accessible') || $el.data('select2')) {
            try { $el.select2('destroy'); } catch (e) {}
        }
        jQuery(select.parentNode).children('.select2-container').remove();
        select.classList.remove('select2-hidden-accessible');
        select.removeAttribute('data-select2-id');
        select.removeAttribute('aria-hidden');
        select.removeAttribute('tabindex');
    }
    function initSelects(scope) {
        if (!window.jQuery || !jQuery.fn.select2) return;
        jQuery(scope).find('select.js-select').each(function () {
            var $el = jQuery(this);
            if ($el.is('[data-lp-provider-select]') || $el.closest('.d-none').length) return;
            resetSelect2(this);
            $el.select2({
                width: '100%',
                dropdownParent: jQuery(root),
                dropdownCssClass: 'lp-select2',
                minimumResultsForSearch: 0,
                templateResult: function (state) {
                    if (state.element && (state.element.hidden || state.element.disabled) && state.id) return null;
                    return state.text;
                }
            });
        });
        jQuery(scope).find('[data-lp-provider-select]').each(function () {
            var $el = jQuery(this);
            if ($el.closest('.d-none').length) return;
            resetSelect2(this);
            $el.select2({
                width: '100%',
                dropdownParent: jQuery(root),
                dropdownCssClass: 'lp-select2',
                placeholder: 'Search or type a provider',
                tags: true,
                createTag: function (params) {
                    var term = jQuery.trim(params.term || '');
                    return term ? { id: term, text: term, name: term, newTag: true } : null;
                },
                ajax: {
                    url: @json(route('admin.lead.search-providers')),
                    dataType: 'json',
                    delay: 200,
                    data: function (params) { return { q: params.term || '' }; },
                    processResults: function (data) {
                        return { results: (data.results || []).map(function (r) { return { id: r.id, text: r.text, name: r.name || r.text }; }) };
                    }
                }
            });
        });
    }
    function fillProviderName(form) {
        var select = form.querySelector('[data-lp-provider-select]');
        var nameInput = form.querySelector('[data-lp-provider-name]');
        if (!select || !nameInput) return;
        var text = '';
        if (window.jQuery && jQuery(select).data('select2')) {
            var data = jQuery(select).select2('data')[0];
            text = data ? (data.name || data.text || '') : '';
        } else if (select.selectedOptions[0]) {
            text = select.selectedOptions[0].text;
        }
        nameInput.value = text;
        form.querySelectorAll('[data-lp-other-who]').forEach(function (el) { el.value = text; });
        if (select.value && !/^[0-9a-f-]{36}$/i.test(select.value)) {
            select.disabled = true;
        }
    }
    root.querySelectorAll('form.lp-form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            fillProviderName(f);
            if (f.id === 'lp-add-provider' || f.classList.contains('lp-attempt-edit')) {
                syncContactForm(f);
            }
            syncNextAvailable(f);
            syncNextAvailableValue(f);
            var providerSelect = f.querySelector('[data-lp-provider-select]');
            if (providerSelect) providerSelect.disabled = false;
            if (!f.checkValidity()) {
                f.reportValidity();
                return;
            }
            send(f.action, new FormData(f), 'POST', f.querySelector('button:not([type=button])'));
        });
    });
    root.querySelectorAll('[data-lp-advance]').forEach(function (b) {
        b.addEventListener('click', function () {
            var form = document.getElementById('lp-advance');
            if (!form) return;
            var status = form.querySelector('[name=advance_status]');
            var note = form.querySelector('[name=advance_note]');
            var next = b.getAttribute('data-lp-advance');
            if ((next === 'waiver_requested' || next === 'waived') && (!note || note.value.trim().length < 5)) {
                notify('error', 'Explain why the booking confirmation amount should be waived.');
                if (note) note.focus();
                return;
            }
            if (status) status.value = next;
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        });
    });
    (function () {
        var form = document.getElementById('lp-advance');
        if (!form) return;
        function selectedConfirm(name) {
            var el = form.querySelector('[name="' + name + '"]:checked');
            return el ? el.value : '';
        }
        function syncConfirmAsk() {
            var choice = selectedConfirm('confirm_ask_choice');
            var save = form.querySelector('[data-lp-confirm-ask-save]');
            var btn = form.querySelector('[data-lp-confirm-ask-save-btn]');
            var label = btn ? btn.querySelector('[data-lp-btn-text]') : null;
            if (save) save.classList.toggle('d-none', choice === '');
            if (label) {
                label.textContent = choice === 'pay_now' ? 'Continue to payment' : (choice === 'pay_on_site' ? 'Save pay on site' : (choice === 'refused' ? 'Continue to cancel' : 'Continue'));
            }
            if (btn) {
                btn.classList.toggle('ld-btn-danger', choice === 'refused');
                btn.classList.toggle('ld-btn-success', choice === 'pay_on_site');
                btn.classList.toggle('ld-btn-primary', choice !== 'refused' && choice !== 'pay_on_site');
            }
        }
        function syncConfirmCollect() {
            var choice = selectedConfirm('confirm_collect_choice');
            var qr = form.querySelector('[data-lp-confirm-qr]');
            var link = document.querySelector('[data-lp-confirm-link]');
            var requested = @json($advanceStatus === 'requested');
            if (qr) qr.classList.toggle('d-none', choice !== 'qr_sent');
            if (link) link.classList.toggle('d-none', !(requested || choice === 'link'));
        }
        form.addEventListener('change', function () {
            syncConfirmAsk();
            syncConfirmCollect();
        });
        form.addEventListener('submit', function (e) {
            if (!form.querySelector('[data-lp-confirm-ask]')) return;
            var choice = selectedConfirm('confirm_ask_choice');
            var status = form.querySelector('[name=advance_status]');
            if (!choice) {
                e.preventDefault();
                e.stopImmediatePropagation();
                notify('error', 'Ask the customer, then choose how they want to pay.');
                return;
            }
            if (status) status.value = choice;
        }, true);
        syncConfirmAsk();
        syncConfirmCollect();
    })();
    (function () {
        var box = document.querySelector('[data-lp-link-status]');
        if (!box || box.getAttribute('data-pending') !== '1') return;
        var url = box.getAttribute('data-status-url');
        if (!url) return;
        var tries = 0;
        function poll() {
            if (tries > 40) return;
            tries += 1;
            fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json().catch(function () { return {}; }); })
                .then(function (j) {
                    if (j && (j.paid || j.advance_status === 'paid' || j.link_status === 'paid')) {
                        try {
                            sessionStorage.setItem(storeKey + '-msg', 'Payment received. Create the booking.');
                            sessionStorage.removeItem(storeKey + '-step');
                        } catch (e) {}
                        window.location.reload();
                    }
                })
                .catch(function () {});
        }
        setInterval(poll, 8000);
    })();
    document.querySelectorAll('[data-lp-post]').forEach(function (b) {
        b.addEventListener('click', function () {
            var fd = new FormData();
            if (b.dataset.decision) fd.append('decision', b.dataset.decision);
            send(b.dataset.lpPost, fd, b.dataset.method || 'POST', b);
        });
    });
    var currentStep = @json($p->step);
    var stepOrder = @json(array_values(array_filter(array_keys($C::STEPS), fn ($step) => $step !== $C::CLOSED)));
    var stepLabels = @json($C::STEPS);
    var stepHelp = @json($stepHelp);
    var currentIdx = stepOrder.indexOf(currentStep);
    var viewedStep = currentStep;
    var stepStoreKey = storeKey + '-step';
    function reachable(step) {
        var idx = stepOrder.indexOf(step);
        return idx >= 0 && idx <= currentIdx;
    }
    function showStep(step) {
        if (!reachable(step)) step = currentStep;
        viewedStep = step;
        root.querySelectorAll('[data-lp-step-panel]').forEach(function (panel) {
            panel.classList.toggle('d-none', panel.getAttribute('data-lp-step-panel') !== step);
        });
        root.querySelectorAll('.lp-step').forEach(function (item) {
            var btn = item.querySelector('[data-lp-step]');
            var key = btn ? btn.getAttribute('data-lp-step') : '';
            var filling = key === step;
            item.classList.toggle('is-current', key === currentStep);
            item.classList.toggle('is-lead-step', key === currentStep);
            item.classList.toggle('is-viewing', filling);
            var now = item.querySelector('.lp-step__now');
            if (now) now.textContent = key === currentStep ? 'Current' : (filling ? 'Viewing' : '');
        });
        var fixing = document.getElementById('lp-fixing');
        var currentBtn = root.querySelector('[data-lp-nav="current"]');
        var backBtn = root.querySelector('[data-lp-nav="back"]');
        var nextBtn = root.querySelector('[data-lp-nav="next"]');
        var viewingEarlier = step !== currentStep;
        var nowKicker = root.querySelector('[data-lp-now-kicker]');
        var nowTitle = root.querySelector('[data-lp-now-title]');
        var nowHelp = root.querySelector('[data-lp-now-help]');
        if (nowKicker) nowKicker.textContent = viewingEarlier ? 'Viewing' : 'Current';
        if (nowTitle) nowTitle.textContent = stepLabels[step] || step;
        if (nowHelp) nowHelp.textContent = stepHelp[step] || '';
        if (fixing) {
            fixing.classList.toggle('d-none', !viewingEarlier);
            fixing.textContent = viewingEarlier
                ? 'Lead is on ' + (stepLabels[currentStep] || currentStep) + '. You are filling ' + (stepLabels[step] || step) + '.'
                : '';
        }
        if (currentBtn) currentBtn.classList.toggle('d-none', !viewingEarlier);
        if (backBtn) backBtn.disabled = stepOrder.indexOf(step) <= 0;
        if (nextBtn) nextBtn.disabled = stepOrder.indexOf(step) >= currentIdx;
        var panel = root.querySelector('[data-lp-step-panel="' + step + '"]');
        if (panel) {
            panel.querySelectorAll('form.lp-form').forEach(function (form) { syncNextAvailable(form); });
            initSelects(panel);
            if (window.jQuery) jQuery(panel).find('.select2-container').css('width', '100%');
        }
        try { sessionStorage.setItem(stepStoreKey, step); } catch (e) {}
    }
    root.querySelectorAll('[data-lp-step]').forEach(function (b) {
        b.addEventListener('click', function () { showStep(b.getAttribute('data-lp-step')); });
    });
    root.querySelectorAll('[data-lp-nav]').forEach(function (b) {
        b.addEventListener('click', function () {
            var idx = stepOrder.indexOf(viewedStep);
            if (b.dataset.lpNav === 'back') showStep(stepOrder[Math.max(0, idx - 1)]);
            if (b.dataset.lpNav === 'next') showStep(stepOrder[Math.min(currentIdx, idx + 1)]);
            if (b.dataset.lpNav === 'current') showStep(currentStep);
        });
    });
    try {
        var savedStep = sessionStorage.getItem(stepStoreKey);
        if (savedStep && reachable(savedStep)) viewedStep = savedStep;
    } catch (e) {}
    function setRequired(el, on) {
        if (!el) return;
        if (on) el.setAttribute('required', 'required');
        else el.removeAttribute('required');
    }
    function syncContactForm(form) {
        if (!form) return;
        var methodEl = form.querySelector('[data-lp-contact-method]');
        var method = methodEl ? methodEl.value : '';
        var callBox = form.querySelector('[data-lp-contact-call]');
        var otherBox = form.querySelector('[data-lp-contact-other]');
        if (callBox) callBox.classList.toggle('d-none', method !== 'call');
        if (otherBox) otherBox.classList.toggle('d-none', method !== 'other');
        var callRef = form.querySelector('[data-lp-call-ref]');
        var proofId = form.querySelector('[data-lp-proof-id]');
        var otherNew = form.querySelector('[data-lp-other-new]');
        var usingExistingProof = !!(proofId && proofId.value);
        if (otherNew) otherNew.classList.toggle('d-none', usingExistingProof);
        setRequired(callRef, method === 'call' && form.id === 'lp-add-provider');
        setRequired(form.querySelector('[data-lp-other-channel]'), method === 'other' && !usingExistingProof);
        setRequired(form.querySelector('[data-lp-other-file]'), method === 'other' && !usingExistingProof);
        [callBox, otherBox, otherNew].forEach(function (box) {
            if (!box) return;
            box.querySelectorAll('input, select, textarea').forEach(function (el) {
                var hide = box.classList.contains('d-none') || (box === otherNew && usingExistingProof);
                if (el.hasAttribute('data-lp-keep-name')) return;
                el.disabled = hide;
            });
        });
        if (methodEl) setRequired(methodEl, true);
        setRequired(form.querySelector('[data-lp-attempt-response]') || form.querySelector('[name=response]'), true);
        syncNextAvailable(form);
    }
    function formatLeadDate(ymd) {
        if (!ymd) return 'Pick a date';
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var parts = String(ymd).split('-');
        if (parts.length !== 3) return ymd;
        return String(parseInt(parts[2], 10)) + ' ' + months[parseInt(parts[1], 10) - 1] + ' ' + parts[0];
    }
    function syncNextAvailableValue(form) {
        if (!form) return;
        var box = form.querySelector('[data-lp-next-available]');
        if (!box) return;
        var hidden = box.querySelector('[data-lp-next-available-input]');
        var date = box.querySelector('[data-lp-next-available-date]');
        var time = box.querySelector('[data-lp-next-available-time]');
        var dateLabel = box.querySelector('[data-lp-next-available-date-label]');
        if (dateLabel) dateLabel.textContent = formatLeadDate(date ? date.value : '');
        if (hidden) hidden.value = (date && date.value && time && time.value) ? (date.value + 'T' + time.value) : '';
    }
    function syncNextAvailable(form) {
        if (!form) return;
        var responseEl = form.querySelector('[data-lp-attempt-response]') || form.querySelector('[name=response]');
        var box = form.querySelector('[data-lp-next-available]');
        if (!box) return;
        var meta = responseEl ? nextAvailableMap[responseEl.value] : null;
        var hidden = box.querySelector('[data-lp-next-available-input]');
        var date = box.querySelector('[data-lp-next-available-date]');
        var time = box.querySelector('[data-lp-next-available-time]');
        var label = box.querySelector('[data-lp-next-available-label]');
        box.classList.toggle('d-none', !meta);
        if (label) label.textContent = meta ? meta.label : 'Next available time';
        var afterProvider = form.closest('[data-lp-after-provider]');
        var hiddenForm = form.classList.contains('d-none')
            || (afterProvider && afterProvider.classList.contains('d-none'))
            || box.classList.contains('d-none');
        var disable = !meta || hiddenForm;
        [hidden, date, time].forEach(function (el) {
            if (el) el.disabled = disable;
        });
        var need = !!(meta && meta.required && !hiddenForm);
        setRequired(date, need);
        setRequired(time, need);
        if (!meta) {
            if (date) date.value = '';
            if (time) time.value = '';
            if (hidden) hidden.value = '';
            if (window.jQuery && time && jQuery(time).hasClass('select2-hidden-accessible')) {
                jQuery(time).val('').trigger('change.select2');
            }
        }
        syncNextAvailableValue(form);
    }
    root.addEventListener('change', function (e) {
        if (!e.target.matches('[data-lp-next-available-date], [data-lp-next-available-time]')) return;
        syncNextAvailableValue(e.target.closest('form'));
    });
    root.addEventListener('input', function (e) {
        if (!e.target.matches('[data-lp-next-available-date]')) return;
        syncNextAvailableValue(e.target.closest('form'));
    });
    if (window.jQuery) {
        jQuery(root).on('select2:select select2:clear change', '[data-lp-next-available-time]', function () {
            syncNextAvailableValue(this.closest('form'));
        });
    }
    function revealAddProvider(form) {
        if (!form) return;
        var select = form.querySelector('[data-lp-provider-select]');
        var ready = !!(select && select.value);
        form.querySelectorAll('[data-lp-after-provider]').forEach(function (box) {
            box.classList.toggle('d-none', !ready);
            box.querySelectorAll('input, select, textarea, button').forEach(function (el) {
                if (el.matches('[data-lp-provider-select], [data-lp-provider-name]')) return;
                el.disabled = !ready;
            });
        });
        if (ready) {
            fillProviderName(form);
            filterCallLogs(form);
            syncContactForm(form);
            syncNextAvailable(form);
            initSelects(form);
        }
    }
    function providerMatch(form) {
        var wrap = form.closest('[data-lp-attempt]');
        var select = form.querySelector('[data-lp-provider-select]');
        var nameInput = form.querySelector('[data-lp-provider-name]');
        var id = select ? String(select.value || '') : String((wrap && wrap.getAttribute('data-lp-provider-id')) || '');
        var name = nameInput ? String(nameInput.value || '') : String((wrap && wrap.getAttribute('data-lp-provider-label')) || '');
        if (id && !/^[0-9a-f-]{36}$/i.test(id)) {
            name = name || id;
            id = '';
        }
        return { id: id, name: name };
    }
    function filterCallLogs(form) {
        var select = form.querySelector('[data-lp-call-ref]');
        if (!select) return;
        var match = providerMatch(form);
        var visible = 0;
        Array.prototype.forEach.call(select.options, function (opt) {
            if (!opt.value) {
                opt.hidden = false;
                return;
            }
            var ids = String(opt.getAttribute('data-provider-id') || '').split(',').filter(Boolean);
            var optName = String(opt.getAttribute('data-provider-name') || '');
            var ok = (match.id && ids.indexOf(match.id) !== -1)
                || (match.name && optName && optName.toLowerCase() === match.name.toLowerCase());
            opt.hidden = !ok;
            opt.disabled = !ok;
            if (ok) visible += 1;
        });
        if (select.value && select.selectedOptions[0] && select.selectedOptions[0].hidden) {
            select.value = '';
        }
        var empty = form.querySelector('[data-lp-call-empty]');
        if (empty) empty.classList.toggle('d-none', visible > 0);
    }
    function closeAttemptEditors(wrap) {
        if (!wrap) return;
        wrap.querySelectorAll('.lp-attempt-change, .lp-attempt-edit').forEach(function (form) {
            form.classList.add('d-none');
        });
        var read = wrap.querySelector('.lp-attempt--read');
        if (read) read.classList.remove('d-none');
    }
    var addProvider = document.getElementById('lp-add-provider');
    if (addProvider) {
        revealAddProvider(addProvider);
        var providerSelect = addProvider.querySelector('[data-lp-provider-select]');
        if (providerSelect) {
            providerSelect.addEventListener('change', function () { revealAddProvider(addProvider); });
            if (window.jQuery) {
                jQuery(providerSelect).on('select2:select select2:clear', function () { revealAddProvider(addProvider); });
            }
        }
        addProvider.addEventListener('change', function (e) {
            if (e.target.matches('[data-lp-contact-method], [data-lp-proof-id]')) {
                syncContactForm(addProvider);
                initSelects(addProvider);
            }
            if (e.target.matches('[data-lp-attempt-response], [name=response]')) {
                syncNextAvailable(addProvider);
                initSelects(addProvider);
            }
        });
        if (window.jQuery) {
            jQuery(addProvider).on('select2:select select2:clear', '[data-lp-contact-method], [data-lp-proof-id]', function () {
                syncContactForm(addProvider);
                initSelects(addProvider);
            });
            jQuery(addProvider).on('select2:select select2:clear', '[data-lp-attempt-response], [name=response]', function () {
                syncNextAvailable(addProvider);
                initSelects(addProvider);
            });
        }
    }
    root.querySelectorAll('[data-lp-attempt]').forEach(function (wrap) {
        var changeBtn = wrap.querySelector('[data-lp-attempt-change]');
        var editBtn = wrap.querySelector('[data-lp-attempt-edit]');
        wrap.querySelectorAll('[data-lp-attempt-cancel]').forEach(function (btn) {
            btn.addEventListener('click', function () { closeAttemptEditors(wrap); });
        });
        if (changeBtn) changeBtn.addEventListener('click', function () {
            closeAttemptEditors(wrap);
            var form = wrap.querySelector('.lp-attempt-change');
            if (form) {
                form.classList.remove('d-none');
                syncNextAvailable(form);
                initSelects(form);
            }
        });
        if (editBtn) editBtn.addEventListener('click', function () {
            closeAttemptEditors(wrap);
            var form = wrap.querySelector('.lp-attempt-edit');
            if (form) {
                form.classList.remove('d-none');
                filterCallLogs(form);
                syncContactForm(form);
                syncNextAvailable(form);
                initSelects(form);
            }
        });
        wrap.querySelectorAll('.lp-attempt-change, .lp-attempt-edit').forEach(function (form) {
            form.addEventListener('change', function (e) {
                if (e.target.matches('[data-lp-contact-method], [data-lp-proof-id]')) {
                    syncContactForm(form);
                    initSelects(form);
                }
                if (e.target.matches('[data-lp-attempt-response], [name=response]')) {
                    syncNextAvailable(form);
                    initSelects(form);
                }
            });
            if (window.jQuery) {
                jQuery(form).on('select2:select select2:clear', '[data-lp-contact-method], [data-lp-proof-id]', function () {
                    syncContactForm(form);
                    initSelects(form);
                });
                jQuery(form).on('select2:select select2:clear', '[data-lp-attempt-response], [name=response]', function () {
                    syncNextAvailable(form);
                    initSelects(form);
                });
            }
        });
    });

    root.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-lp-add-call-log]');
        if (!btn || !root.contains(btn)) return;
        var form = btn.closest('form');
        var match = form ? providerMatch(form) : { id: '', name: '' };
        if (window.configureCallLogModal) window.configureCallLogModal('add');
        if (window.jQuery) {
            var $form = jQuery('#add-call-log-form');
            jQuery('#call-log-provider-select').data('selected', match.id || '');
            $form.find('input[name="called_party_type"][value="provider"]').prop('checked', true).trigger('change');
        }
        var modalEl = document.getElementById('addCallLogModal');
        if (modalEl && window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        else if (modalEl && window.jQuery) jQuery(modalEl).modal('show');
    });

    initSelects(root);
    if (root.querySelector('[data-lp-step-panel]')) showStep(viewedStep);

    var details = document.getElementById('lp-price');
    function selectedValue(form, name) {
        var el = form.querySelector('[name="' + name + '"]:checked');
        return el ? el.value : '';
    }
    function setBox(el, show) {
        if (el) el.classList.toggle('d-none', !show);
    }
    function clearRadios(form, name) {
        form.querySelectorAll('[name="' + name + '"]').forEach(function (el) { el.checked = false; });
    }
    function syncDiscussionFlow(form) {
        if (!form) return;
        var choice = selectedValue(form, 'discussion_choice');
        var talked = form.querySelector('[data-lp-discussion-talked]');
        var mode = form.querySelector('[data-lp-discussion-mode]');
        var provider = form.querySelector('[data-lp-discussion-provider]');
        setBox(talked, choice === 'yes');
        setBox(form.querySelector('[data-lp-discussion-direct]'), choice === 'book_direct');
        setBox(form.querySelector('[data-lp-discussion-wait]'), choice === 'not_yet');
        if (mode) {
            mode.disabled = choice !== 'yes';
            setRequired(mode, choice === 'yes');
            if (choice !== 'yes') mode.value = '';
        }
        if (provider) {
            provider.disabled = choice !== 'yes';
            setRequired(provider, choice === 'yes');
        }
    }
    root.querySelectorAll('#lp-discussion').forEach(function (form) {
        form.addEventListener('change', function () { syncDiscussionFlow(form); });
        form.addEventListener('submit', function (e) {
            var choice = selectedValue(form, 'discussion_choice');
            var error = '';
            if (!choice) error = 'Choose whether they talked about the job.';
            else if (choice === 'yes' && !form.querySelector('[data-lp-discussion-mode]')?.value) error = 'Choose how they talked about the job.';
            else if (choice === 'yes' && !form.querySelector('[data-lp-discussion-provider]')?.value) error = 'Choose the provider they talked with.';
            if (!error) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            notify('error', error);
        }, true);
        syncDiscussionFlow(form);
    });
    function syncPriceFlow(form) {
        if (!form || form.dataset.lpPriceSyncing === '1') return;
        form.dataset.lpPriceSyncing = '1';
        try {
        syncPriceFlowNow(form);
        } finally {
            form.dataset.lpPriceSyncing = '0';
        }
    }
    function syncPriceFlowNow(form) {
        if (!form) return;
        var quotedChoice = selectedValue(form, 'price_quoted_choice');
        var agreedChoice = selectedValue(form, 'price_agreed_choice');
        var price = form.querySelector('[data-lp-quoted-price]');
        var said = form.querySelector('[data-lp-customer-price-note]');
        var after = form.querySelector('[data-lp-quote-after-visit]');
        var agreed = form.querySelector('[data-lp-price-agreed]');
        var help = form.querySelector('[data-lp-quote-after-visit-help]');
        var save = form.querySelector('[data-lp-price-save]');
        var saveLabel = form.querySelector('[data-lp-price-save-label]');
        var waiting = quotedChoice === 'visit' || quotedChoice === 'wait';
        var skipped = quotedChoice === 'none';
        var quotedYes = quotedChoice === 'yes';
        var hasPrice = !!(price && String(price.value || '').trim() !== '');
        var hasSaid = !!(said && String(said.value || '').trim() !== '');
        if (waiting || skipped) {
            if (price) price.value = '';
            if (said) said.value = '';
            clearRadios(form, 'price_agreed_choice');
            agreedChoice = '';
            hasPrice = false;
            hasSaid = false;
        }
        if (!quotedYes || !hasPrice) {
            clearRadios(form, 'price_agreed_choice');
            agreedChoice = '';
        }
        if (agreedChoice !== 'no' && said) said.value = '';
        hasSaid = !!(said && String(said.value || '').trim() !== '');
        if (after) after.value = (waiting && form.getAttribute('data-lp-site-visit') === '1') ? '1' : '0';
        if (agreed) agreed.value = (!waiting && !skipped && agreedChoice === 'yes') ? '1' : '0';
        setBox(help, waiting);
        setBox(form.querySelector('[data-lp-quote-not-needed-help]'), skipped);
        form.querySelectorAll('[data-lp-quote-fields]').forEach(function (box) {
            box.classList.toggle('d-none', !quotedYes);
        });
        setBox(form.querySelector('[data-lp-agreed-question]'), quotedYes && hasPrice);
        setBox(form.querySelector('[data-lp-customer-said]'), quotedYes && hasPrice && agreedChoice === 'no');
        setBox(form.querySelector('[data-lp-disagree-next]'), quotedYes && hasPrice && agreedChoice === 'no' && hasSaid);
        setBox(save, waiting || skipped || (quotedYes && hasPrice && (agreedChoice === 'yes' || (agreedChoice === 'no' && hasSaid))));
        if (saveLabel) {
            var saveText = (waiting || skipped) ? 'Save' : (agreedChoice === 'no' ? 'Save what the customer said' : 'Save price');
            var saveTextNode = saveLabel.querySelector('[data-lp-btn-text]');
            if (saveTextNode) saveTextNode.textContent = saveText;
            else saveLabel.textContent = saveText;
        }
        if (price) {
            price.disabled = !quotedYes;
            setRequired(price, quotedYes);
        }
        if (said) {
            said.disabled = !(quotedYes && hasPrice && agreedChoice === 'no');
            setRequired(said, quotedYes && hasPrice && agreedChoice === 'no');
        }
    }
    function priceFlowError(form) {
        var quotedChoice = selectedValue(form, 'price_quoted_choice');
        if (!quotedChoice) return 'Choose whether the price has been quoted.';
        if (quotedChoice === 'visit' || quotedChoice === 'wait' || quotedChoice === 'none') return '';
        var price = form.querySelector('[data-lp-quoted-price]');
        var said = form.querySelector('[data-lp-customer-price-note]');
        var agreedChoice = selectedValue(form, 'price_agreed_choice');
        if (!price || String(price.value || '').trim() === '') return 'Enter the quoted price.';
        if (agreedChoice !== 'yes' && agreedChoice !== 'no') return 'Choose whether the customer agreed to the price.';
        if (agreedChoice === 'no' && (!said || String(said.value || '').trim() === '')) return 'Write what the customer said.';
        return '';
    }
    root.querySelectorAll('#lp-price').forEach(function (form) {
        form.addEventListener('change', function () { syncPriceFlow(form); });
        var price = form.querySelector('[data-lp-quoted-price]');
        var said = form.querySelector('[data-lp-customer-price-note]');
        if (price) price.addEventListener('input', function () { syncPriceFlow(form); });
        if (said) said.addEventListener('input', function () { syncPriceFlow(form); });
        form.addEventListener('submit', function (e) {
            syncPriceFlow(form);
            var error = priceFlowError(form);
            if (!error) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            notify('error', error);
        }, true);
        syncPriceFlow(form);
    });
    root.querySelectorAll('[data-lp-cancel-lead]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var pill = document.querySelector('#lead-status-actions .lead-status-pill[data-base-type="cancel"]');
            if (pill) {
                pill.click();
                return;
            }
            if (typeof window.openCustomerCancelModal === 'function') window.openCustomerCancelModal();
        });
    });
    var apply = document.querySelector('[data-lp-apply-ai]');
    if (apply) apply.addEventListener('click', function () {
        var ai = @json($ai);
        var customerModal = document.getElementById('leadCustomerModal');
        var needsCustomer = @json(! $qualified);
        if (needsCustomer && customerModal) {
            var urgency = customerModal.querySelector('[name="urgency"]');
            if (ai.urgency && urgency && !urgency.value) urgency.value = ai.urgency;
            if (window.jQuery) jQuery(customerModal).modal('show');
            else customerModal.classList.add('show');
            return;
        }
        if (details) {
            ['quoted_price'].forEach(function (k) {
                if (ai[k] && details[k] && !details[k].value && !details[k].disabled) details[k].value = ai[k];
            });
            syncPriceFlow(details);
            details.scrollIntoView({ block: 'center' });
        }
    });

})();
</script>
@endpush
