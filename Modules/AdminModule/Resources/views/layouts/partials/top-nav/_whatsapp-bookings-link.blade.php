@can('whatsapp_chat_view')
    @include('adminmodule::layouts.partials.top-nav._link', [
        'href' => route('admin.whatsapp.conversations.index', ['channel' => 'whatsapp', 'tab' => 'bookings']),
        'label' => translate('WhatsApp_Bookings'),
        'active' => request()->is('admin/social-inbox/whatsapp/conversations') && request()->query('tab') === 'bookings',
        'count' => $whatsapp_bookings_pending_count ?? 0,
    ])
@endcan
