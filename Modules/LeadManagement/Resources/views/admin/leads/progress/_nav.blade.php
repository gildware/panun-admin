<div class="d-flex flex-wrap gap-2 mb-3 lp-progress-nav">
    <a href="{{ route('admin.lead.progress.board') }}" class="btn btn-sm {{ request()->routeIs('admin.lead.progress.board') ? 'btn--primary' : 'btn--secondary' }}">Open leads</a>
    @if(\Modules\LeadManagement\Services\LeadProgressService::isManager())
        <a href="{{ route('admin.lead.progress.reviews') }}" class="btn btn-sm {{ request()->routeIs('admin.lead.progress.reviews') ? 'btn--primary' : 'btn--secondary' }}">Manager review</a>
    @endif
    @can('lead_report_view')
        <a href="{{ route('admin.lead.progress.report') }}" class="btn btn-sm {{ request()->routeIs('admin.lead.progress.report') ? 'btn--primary' : 'btn--secondary' }}">Insights report</a>
    @endcan
</div>
