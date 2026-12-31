<?php

return [
    'local_recording' => env('STUDIO_LOCAL_RECORDING_ENABLED', env('APP_ENV') === 'local'),
    'ffmpeg' => env('STUDIO_RECORDING_FFMPEG', 'ffmpeg'),
    'picture_delay_ms' => (int) env('STUDIO_RECORDING_PICTURE_DELAY_MS', 0),
    'recording_slots' => (int) env('STUDIO_RECORDING_SLOTS', 1),
    'node' => env('STUDIO_RECORDING_NODE', 'node'),
    'enabled' => env('STUDIO_EGRESS_ENABLED', env('APP_ENV') === 'production'),
    // The externally reachable origin of this installation, accessible to the Egress worker.
    'origin' => env('STUDIO_EGRESS_OUTPUT_ORIGIN') ?: (env('APP_ENV') === 'production' ? env('CUSTOMER_APP_URL', 'https://app.cuepathlive.com') : null),
];
