<?php

return [
    'enforce' => (bool) env('BILLING_ENFORCEMENT_ENABLED', true),
    'currency' => 'NGN',
    'prices' => ['monthly' => 500000, 'annual' => 5000000],
    'additional_members' => 2,
    'storage_bytes' => 2000000000,
    'bible_enabled' => (bool) env('BIBLE_ENABLED', false),
    'squad' => [
        'environment' => env('SQUAD_ENVIRONMENT', 'sandbox'),
        'secret_key' => env('SQUAD_SECRET_KEY'),
    ],
];
