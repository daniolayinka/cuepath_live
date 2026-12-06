<?php

return [
    'max_upload_bytes' => (int) env('R2_MAX_UPLOAD_BYTES', 524288000),
    'library_limit_bytes' => (int) env('R2_LIBRARY_LIMIT_BYTES', 9663676416),
    'allowed_mimes' => ['video/mp4', 'video/webm', 'image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
];
