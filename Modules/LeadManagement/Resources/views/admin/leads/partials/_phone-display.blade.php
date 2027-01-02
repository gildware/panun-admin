@php
    $leadPhoneStored = $phone ?? '';
    $leadPhoneResolved = \Modules\WhatsAppModule\Support\LeadPhoneDisplay::resolve($leadPhoneStored);
@endphp
@if($leadPhoneResolved === '')
    —
@else
    {!! \Modules\WhatsAppModule\Support\WhatsAppPhoneDisplay::html($leadPhoneResolved) !!}
@endif
