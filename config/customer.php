<?php

return [
    'public_url' => env('PUBLIC_SITE_URL', 'https://cuepathlive.com'),
    'app_url' => env('CUSTOMER_APP_URL', 'https://app.cuepathlive.com'),
    'separate_hosts' => (bool) env('CUSTOMER_SEPARATE_HOSTS', false),
];
