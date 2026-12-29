<?php

return [
    'name' => 'LeadManagement',

    /**
     * Days after non-responsive close when an inbound call/WhatsApp may auto-reopen
     * a customer or unknown lead. Provider leads always reopen (ignore this window).
     */
    'inbound_non_responsive_reopen_days' => (int) env('INBOUND_NR_REOPEN_DAYS', 7),

    'progress' => [
        'strict_close' => (bool) env('LEAD_PROGRESS_STRICT_CLOSE', true),
        'min_customer_attempts' => (int) env('LEAD_PROGRESS_MIN_ATTEMPTS', 3),
        'min_providers_tried' => (int) env('LEAD_PROGRESS_MIN_PROVIDERS', 3),
        'min_remark_chars' => (int) env('LEAD_PROGRESS_MIN_REMARK', 20),
        'first_contact_sla_minutes' => (int) env('LEAD_PROGRESS_FIRST_CONTACT_SLA', 15),
        'ai_enabled' => (bool) env('LEAD_PROGRESS_AI', true),
        'ai_lookback_days' => (int) env('LEAD_PROGRESS_AI_LOOKBACK_DAYS', 3),
        'ai_review_days' => (int) env('LEAD_PROGRESS_AI_REVIEW_DAYS', 90),
        'min_call_seconds' => (int) env('LEAD_PROGRESS_MIN_CALL_SECONDS', 10),
        'confirm_after_hours' => (int) env('LEAD_PROGRESS_CONFIRM_AFTER_HOURS', 2),
        'confirm_template' => (string) env('LEAD_PROGRESS_CONFIRM_TEMPLATE', ''),
        'confirm_template_lang' => (string) env('LEAD_PROGRESS_CONFIRM_TEMPLATE_LANG', 'en'),
        'official_phone' => (string) env('LEAD_PROGRESS_OFFICIAL_PHONE', '+91-8899881555'),
    ],
];
