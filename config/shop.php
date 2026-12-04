<?php

return [
    'currency' => env('SHOP_CURRENCY', 'PHP'),
    'currency_symbol' => env('SHOP_CURRENCY_SYMBOL', '₱'),
    'shipping_fee' => (float) env('SHOP_SHIPPING_FEE', 8.00),
    'tax_rate' => (float) env('SHOP_TAX_RATE', 0.12),
    'free_shipping_threshold' => env('SHOP_FREE_SHIPPING_THRESHOLD', 100.00) !== null
        ? (float) env('SHOP_FREE_SHIPPING_THRESHOLD', 100.00)
        : null,
    'notifications' => [
        'mail_enabled' => (bool) env('SHOP_NOTIFICATIONS_MAIL_ENABLED', false),
    ],
    'reports' => [
        'revenue_statuses' => ['pending', 'processing', 'shipped', 'delivered'],
    ],
];
