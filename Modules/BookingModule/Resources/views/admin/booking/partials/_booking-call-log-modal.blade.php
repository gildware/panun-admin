@php
    $customerName = $customerName ?? booking_display_customer_name($booking, $booking->service_address ?? null);
    $customerPhone = $customerPhone ?? booking_display_customer_phone($booking, $booking->service_address ?? null);
    $bookingCanScheduleFollowup = ! $booking->isCustomerNonResponsive() && $booking->isOpenBookingStatus();
    $existingBookingFollowupRow = $bookingCanScheduleFollowup
        ? \Modules\BookingModule\Entities\BookingFollowup::query()
            ->where('booking_id', $booking->id)
            ->where('status', 'scheduled')
            ->where('date', '>', now())
            ->orderBy('date')
            ->first(['date'])
        : null;
    $existingBookingFollowupLabel = $existingBookingFollowupRow?->date
        ? $existingBookingFollowupRow->date->format('d M, h:i A')
        : null;
    $bookingCallLogWaContext = app(\Modules\LeadManagement\Services\CallWrapupWhatsAppService::class)
        ->contextForBooking($booking, null, $customerName, $customerPhone);
@endphp

@include('leadmanagement::admin.calls._manual_call_log_modal', [
    'entityType' => 'booking',
    'storeUrl' => route('admin.booking.call-logs.store', $booking->id),
    'updateUrlTemplate' => route('admin.booking.call-logs.update', [$booking->id, '__FOLLOWUP__']),
    'providerSearchUrl' => route('admin.lead.search-providers'),
    'whatsappTemplatesUrl' => route('admin.booking.call-logs.whatsapp-templates'),
    'whatsappDraftUrl' => route('admin.booking.call-logs.whatsapp-draft', $booking->id),
    'customerName' => $customerName ?: '',
    'customerPhone' => $customerPhone ?: '',
    'customerLabel' => translate('Customer'),
    'canScheduleFollowup' => $bookingCanScheduleFollowup,
    'followupRequiredByDefault' => $bookingCanScheduleFollowup && $booking->requiresMandatoryNextFollowup() && $existingBookingFollowupLabel === null,
    'existingFutureFollowup' => $existingBookingFollowupLabel,
    'whatsappContext' => $bookingCallLogWaContext,
])
