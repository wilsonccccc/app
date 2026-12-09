<?php

return [
    'prices' => [
        'pro' => env('STRIPE_PRICE_PRO'),
        'business' => env('STRIPE_PRICE_BUSINESS'),
        'scale' => env('STRIPE_PRICE_SCALE'),
    ],
];
