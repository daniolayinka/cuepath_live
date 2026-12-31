<?php

return [
    'enforce' => (bool) env('BILLING_ENFORCEMENT_ENABLED', true),
    'trial_signups' => (bool) env('STUDIO_TRIAL_SIGNUPS_ENABLED', false),
    'currency' => 'NGN',
    'prices' => ['monthly' => 500000, 'annual' => 5000000],
    'additional_members' => 2,
    'storage_bytes' => 2000000000,
    'bible_enabled' => (bool) env('BIBLE_ENABLED', true),
    'test_checkout' => [
        'enabled' => (bool) env('SQUAD_TEST_CHECKOUT_ENABLED', false),
        'one_time_amounts' => array_change_key_case(json_decode(env('SQUAD_TEST_CHECKOUT_ONE_TIME_AMOUNTS', '{}'), true, 512, JSON_THROW_ON_ERROR)),
        'emails' => array_values(array_filter(array_map('trim', explode(',', env('SQUAD_TEST_CHECKOUT_EMAILS', ''))))),
    ],
    'squad' => [
        'environment' => env('SQUAD_ENVIRONMENT', 'sandbox'),
        'secret_key' => env('SQUAD_SECRET_KEY'),
    ],
];
