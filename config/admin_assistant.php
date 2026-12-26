<?php

return [
    'enabled' => env('ADMIN_ASSISTANT_ENABLED', false),

    'gemini_model' => env('ADMIN_ASSISTANT_MODEL', env('ADMIN_BUSINESS_AI_MODEL', env('GEMINI_MODEL', 'gemini-2.5-flash'))),

    'max_tool_rounds' => 6,

    'max_output_tokens' => 2048,

    'gemini_http_timeout' => 90,

    'context_turn_limit' => 16,

    'session_ttl_minutes' => 1440,

    'catalog_cache_seconds' => 3600,
];
