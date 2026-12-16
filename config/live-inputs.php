<?php

return [
    // Local setup/Preview surface only. Production stays off pending media delivery acceptance.
    'delivery_enabled' => (bool) env('STUDIO_LIVE_INPUTS_DELIVERY_ENABLED', env('APP_ENV') === 'local'),
    'receiver_limit' => env('STUDIO_LIVE_INPUTS_RECEIVER_LIMIT', env('APP_ENV') === 'local' ? 4 : null),
    'enabled' => (bool) env('STUDIO_LIVE_INPUTS_ENABLED', env('APP_ENV') === 'local'),
    'prepared_limit' => env('STUDIO_LIVE_INPUTS_PREPARED_LIMIT', env('APP_ENV', 'production') === 'production' ? null : 2),
    'lease_seconds' => 45,
];
