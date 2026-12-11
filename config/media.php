<?php

return [
    'max_upload_bytes' => (int) env('R2_MAX_UPLOAD_BYTES', 524288000),
    'library_limit_bytes' => (int) env('R2_LIBRARY_LIMIT_BYTES', 2000000000),
    'hard_library_limit_bytes' => (int) env('R2_HARD_LIBRARY_LIMIT_BYTES', 1000000000000),
    'allowed_mimes' => ['video/mp4', 'video/webm', 'image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
];
