<?php

return [
    'mailer' => env('CAMPAIGN_MAILER'),
    'queue_connection' => env('CAMPAIGN_QUEUE_CONNECTION', 'database'),
    'queue' => 'campaigns',
    'max_recipients' => (int) env('CAMPAIGN_MAX_RECIPIENTS', 10000),
    'contact_cooldown_hours' => (int) env('CAMPAIGN_CONTACT_COOLDOWN_HOURS', 24),
    'attribution_days' => 7,
    'webhook_secret' => env('CAMPAIGN_EVENT_SECRET'),
];
