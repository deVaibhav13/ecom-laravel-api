<?php

// Addresses of the three frontend apps. Emails link to them.
return [
    'website' => env('FRONTEND_WEBSITE_URL', 'http://localhost:5173'),
    'vendor' => env('FRONTEND_VENDOR_URL', 'http://localhost:5174'),
    'admin' => env('FRONTEND_ADMIN_URL', 'http://localhost:5175'),

    // Page paths inside those apps. {id} is replaced with the real id.
    'paths' => [
        'reset_password' => '/reset-password',
        'email_verified' => '/email-verified',
        'customer_order' => '/account/orders/{id}',
        'vendor_order' => '/orders/{id}',
        'vendor_login' => '/login',
        'admin_vendors' => '/vendors',
    ],
];
