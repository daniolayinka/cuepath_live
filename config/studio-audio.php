<?php

return [
    // Local integration candidate. Production adoption requires explicit configuration.
    'main_transport_enabled' => (bool) env('STUDIO_MAIN_AUDIO_ENABLED', env('APP_ENV') === 'local'),
    'enabled' => (bool) env('STUDIO_AUDIO_ENABLED', true),
    'url' => env('LIVEKIT_URL'),
    'key' => env('LIVEKIT_API_KEY'),
    'secret' => env('LIVEKIT_API_SECRET'),
    // A development allowance, not measured production capacity.
    'receiver_limit' => env('STUDIO_AUDIO_RECEIVER_LIMIT', env('APP_ENV', 'production') === 'production' ? null : 4),
    'lease_seconds' => 45,
];
