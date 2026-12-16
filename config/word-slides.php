<?php

return [
    'max_upload_kb' => 10240,
    'max_image_bytes' => 2097152,
    'queue_connection' => env('WORD_SLIDES_QUEUE_CONNECTION', 'database'),
    'queue' => 'documents',
    'timeout' => 60,
    'temporary_hours' => 24,
];
