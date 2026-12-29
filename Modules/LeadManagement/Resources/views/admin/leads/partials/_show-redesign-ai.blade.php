@php
    $lp = $leadProgress ?? null;
    $p = is_array($lp) ? ($lp['progress'] ?? null) : null;
    $C = \Modules\LeadManagement\Support\LeadProgressCatalog::class;
    $closed = $p && $p->step === $C::CLOSED;
    $canEdit = $p && ! $closed && auth()->user()?->can('lead_update');
    $ai = $p ? (array) ($p->ai_facts ?? []) : [];
    $customer = is_array($customerTypeEditData ?? null) ? $customerTypeEditData : [];
    $needsQualify = $p && in_array($p->step, [$C::QUALIFY, $C::FIND_PROVIDER], true) && (! $p->urgency || empty($customer['zone_id']) || empty($customer['service_category']));
    $aiUrgency = $p && ! $p->urgency && ! empty($ai['urgency']) ? $ai['urgency'] : null;
    $aiQuote = $p && ! $p->quoted_price && ! empty($ai['quoted_price']) ? $ai['quoted_price'] : null;
    $aiBudget = $p && ! $p->customer_budget && ! $p->budget_unknown && ! empty($ai['customer_budget']) ? $ai['customer_budget'] : null;
    $recordAiReview = $recordAiReview ?? app(\Modules\LeadManagement\Services\RecordAiReviewService::class)->find('lead', $lead->id);
@endphp
<div class="lead-ai-rail">
    @include('leadmanagement::admin.partials._record-ai-review', [
        'recordAiReview' => $recordAiReview,
        'leadProgress' => $lp,
        'aiReviewCanRun' => auth()->user()?->can('lead_update'),
        'aiReviewRunUrl' => route('admin.lead.ai-review', $lead->id),
        'aiReviewKind' => 'lead',
        'aiReviewCardClass' => 'lead-ai-card',
    ])

    @if($p && $p->ai_summary && $canEdit && ($aiUrgency || $aiQuote || $aiBudget || $needsQualify))
        <section class="panel lead-ai-card" id="lead-ai-from-calls">
            <div class="panel__head">
                <h2 class="panel__title"><span class="material-icons">auto_awesome</span> AI From the calls</h2>
            </div>
            <div class="panel__body">
                <button type="button" class="ld-btn ld-btn-outline" data-lp-apply-ai>Use AI details</button>
            </div>
        </section>
    @endif

    @include('adminmodule::admin.ai-manager._record-banner')
</div>
