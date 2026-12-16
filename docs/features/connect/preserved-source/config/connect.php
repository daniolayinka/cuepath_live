<?php

return [
    'enabled' => (bool) env('CONNECT_ENABLED', true),
    // Production requires an explicitly measured capacity. Five is only a development default.
    'participant_limit' => env('CONNECT_PARTICIPANT_LIMIT', env('APP_ENV', 'production') === 'production' ? null : 5),
    'presence_seconds' => 45,
    'media_stale_seconds' => 15,
    'command_timeout_seconds' => 10,
    'premium_plan_slugs' => array_values(array_filter(array_map('trim', explode(',', env('CONNECT_PREMIUM_PLAN_SLUGS', 'premium'))))),
    'media_url' => env('CONNECT_MEDIA_URL'),
    'media_secret' => env('CONNECT_MEDIA_SECRET'),
];
