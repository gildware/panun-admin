<?php

return [
    'enabled' => true,

    'rules' => [
        'lead.no_followup' => [
            'enabled' => true,
            'severity' => 'high',
            'title' => 'Open lead has no follow-up date',
            'steps' => [
                'Open the lead.',
                'Call or WhatsApp the customer.',
                'Set the next follow-up date and save.',
            ],
        ],
        'lead.followup_overdue' => [
            'enabled' => true,
            'severity' => 'high',
            'hours' => 1,
            'title' => 'Lead follow-up is overdue',
            'steps' => [
                'Open the lead.',
                'Contact the customer now.',
                'Log the follow-up, or set a new date if they did not answer.',
            ],
        ],
        'lead.never_contacted' => [
            'enabled' => true,
            'severity' => 'high',
            'hours' => 24,
            'title' => 'Open lead was never contacted',
            'steps' => [
                'Open the lead.',
                'Make the first call or WhatsApp.',
                'Log the follow-up with remarks.',
            ],
        ],
        'lead.unassigned' => [
            'enabled' => true,
            'severity' => 'high',
            'minutes' => 30,
            'title' => 'Open lead has no owner',
            'steps' => [
                'Open the lead.',
                'Assign an owner.',
                'Confirm a follow-up date is set.',
            ],
        ],
        'lead.customer_missing_fields' => [
            'enabled' => true,
            'severity' => 'medium',
            'title' => 'Customer lead is missing details',
            'steps' => [
                'Open the lead.',
                'Fill the missing fields listed on this issue.',
                'Save the lead.',
            ],
        ],
        'lead.booked_without_booking' => [
            'enabled' => true,
            'severity' => 'high',
            'title' => 'Lead is marked booked but has no booking',
            'steps' => [
                'Open the lead.',
                'Create the booking, or link the existing booking.',
                'Save.',
            ],
        ],
        'provider.onboarding_pending' => [
            'enabled' => true,
            'severity' => 'medium',
            'hours' => 48,
            'title' => 'Provider onboarding request is waiting',
            'steps' => [
                'Open the onboarding request.',
                'Check the provider details.',
                'Approve or deny the request.',
            ],
        ],
        'call.awaiting_callback' => [
            'enabled' => true,
            'severity' => 'high',
            'minutes' => 30,
            'title' => 'Missed call has no callback',
            'steps' => [
                'Open the call.',
                'Call the customer back.',
                'Log the callback.',
            ],
        ],
        'call.unlinked' => [
            'enabled' => true,
            'severity' => 'medium',
            'title' => 'Call is not linked to a lead, provider or booking',
            'steps' => [
                'Open the call.',
                'Link it to the right lead, provider or booking, or create a lead.',
                'If it is not relevant, mark it as unmatched.',
            ],
        ],
        'booking.accepted_past_schedule' => [
            'enabled' => true,
            'severity' => 'high',
            'hours' => 2,
            'title' => 'Accepted booking is past its scheduled time',
            'steps' => [
                'Open the booking.',
                'Check whether the visit started.',
                'Move it to ongoing, put it on hold, or reschedule it.',
            ],
        ],
        'booking.followup_overdue' => [
            'enabled' => true,
            'severity' => 'high',
            'hours' => 1,
            'title' => 'Booking follow-up is overdue',
            'steps' => [
                'Open the booking.',
                'Contact the customer or provider.',
                'Log the follow-up.',
            ],
        ],
        'whatsapp.draft_stale' => [
            'enabled' => true,
            'severity' => 'high',
            'hours' => 2,
            'recent_days' => 30,
            'title' => 'WhatsApp booking draft is not converted',
            'steps' => [
                'Open the WhatsApp chat.',
                'Confirm the service, address and time.',
                'Convert the draft to a booking, or cancel it.',
            ],
        ],
        'whatsapp.old_drafts' => [
            'enabled' => true,
            'severity' => 'medium',
            'days' => 30,
            'title' => 'Old WhatsApp booking drafts need a clean-up',
            'steps' => [
                'Open the WhatsApp inbox.',
                'Review drafts older than 30 days.',
                'Convert, cancel, or close each one.',
            ],
        ],
    ],
];
