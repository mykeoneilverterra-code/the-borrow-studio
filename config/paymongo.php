<?php
return [
    'test_mode' => env('PAYMONGO_TEST_MODE', false),
    'secret_key' => env('PAYMONGO_SECRET_KEY', ''),
    'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET', ''),
    'base_url' => 'https://api.paymongo.com',
    'hold_minutes' => (int) env('PAYMONGO_HOLD_MINUTES', 15),
    'methods' => ['gcash', 'qrph'], // Availability depends on your PayMongo test account
];
