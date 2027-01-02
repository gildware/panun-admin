@php
    $waPhoneRaw = $phone ?? '';
    $waPhoneText = $text ?? \Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay::format($waPhoneRaw);
@endphp
{!! \Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay::html($waPhoneRaw, $waPhoneText) !!}
