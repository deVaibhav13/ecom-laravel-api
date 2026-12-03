<?php

return [
    'currency' => env('SHOP_CURRENCY', 'INR'),

    // Flat shipping fee per order. 0 means free shipping.
    'shipping_flat' => env('SHIPPING_FLAT', 0),

    // Orders with a subtotal at or above this amount ship free. Leave empty to disable.
    'free_shipping_above' => env('FREE_SHIPPING_ABOVE'),

    // Tax added on top of the subtotal, in percent. 0 means no tax.
    'tax_percent' => env('TAX_PERCENT', 0),
];
