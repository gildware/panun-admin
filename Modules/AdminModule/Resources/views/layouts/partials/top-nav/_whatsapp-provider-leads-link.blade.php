@can('whatsapp_chat_view')
    @include('adminmodule::layouts.partials.top-nav._link', [
        'href' => route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'leads']),
        'label' => translate('WhatsApp_Provider_Leads'),
        'active' => request()->is('admin/social-inbox/whatsapp/conversations') && request()->query('tab') === 'leads',
        'count' => $whatsapp_provider_leads_pending_count ?? 0,
    ])
@endcan
