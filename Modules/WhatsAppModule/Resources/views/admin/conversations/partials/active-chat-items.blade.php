@php
    $displayPhone = $displayPhone ?? function ($phone) {
        return \Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay::format($phone);
    };
@endphp
@foreach($chats ?? collect() as $chat)
    @include('whatsappmodule::admin.conversations.partials._active-chat-item', [
        'chat' => $chat,
        'displayPhone' => $displayPhone,
        'humanSupportTab' => $humanSupportTab ?? false,
        'selectedPhone' => $selectedPhone ?? '',
    ])
@endforeach
