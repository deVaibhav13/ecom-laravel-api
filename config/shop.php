<?php

return [
    'currency' => env('SHOP_CURRENCY', 'INR'),

    // Flat shipping fee per order. 0 means free shipping.
    'shipping_flat' => env('SHIPPING_FLAT', 0),

    // Orders with a payable amount at or above this limit ship free. Leave empty to disable.
    'free_shipping_above' => env('FREE_SHIPPING_ABOVE'),

    // Tax added on top of the amount after the discount, in percent. 0 means no tax.
    'tax_percent' => env('TAX_PERCENT', 0),

    // Reports and dashboards cut days at midnight in this timezone
    'timezone' => env('SHOP_TIMEZONE', 'Asia/Kolkata'),

    // A product with this much stock or less counts as "low stock"
    'low_stock_threshold' => (int) env('LOW_STOCK_THRESHOLD', 5),
];
