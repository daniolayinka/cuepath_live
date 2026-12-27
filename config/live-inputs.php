<?php

return [
    'buffer_enabled' => (bool) env('STUDIO_PROGRAMME_BUFFER_ENABLED', false),
    'buffer_internal_location' => env('STUDIO_PROGRAMME_BUFFER_INTERNAL_LOCATION'),
    'buffer_directory' => env('STUDIO_PROGRAMME_BUFFER_DIRECTORY', storage_path('app/private/programme-buffers')),
    // Independent Studio pictures. Production delivery requires explicit enablement and validated capacity.
    'delivery_enabled' => (bool) env('STUDIO_LIVE_INPUTS_DELIVERY_ENABLED', env('APP_ENV') === 'local'),
    'receiver_limit' => env('STUDIO_LIVE_INPUTS_RECEIVER_LIMIT', env('APP_ENV') === 'local' ? 4 : null),
    'enabled' => (bool) env('STUDIO_LIVE_INPUTS_ENABLED', env('APP_ENV') === 'local'),
    'prepared_limit' => env('STUDIO_LIVE_INPUTS_PREPARED_LIMIT', env('APP_ENV', 'production') === 'production' ? null : 2),
    'lease_seconds' => 45,
];
