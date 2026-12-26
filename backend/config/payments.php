<?php

use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Payments\Gateways\StripeGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Payment Gateway
    |--------------------------------------------------------------------------
    */

    'default' => env('PAYMENT_GATEWAY', 'razorpay'),

    /*
    |--------------------------------------------------------------------------
    | Gateway Configurations
    |--------------------------------------------------------------------------
    */

    'gateways' => [

        'stripe' => [
            'class' => StripeGateway::class,

            'secret_key' => env('STRIPE_SECRET_KEY'),

            'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),

            'api_url' => env(
                'STRIPE_API_URL',
                'https://api.stripe.com/v1'
            ),
        ],

        'razorpay' => [
            'class' => RazorpayGateway::class,

            'key_id' => env('RAZORPAY_KEY_ID'),

            'key_secret' => env('RAZORPAY_KEY_SECRET'),

            'api_url' => env(
                'RAZORPAY_API_URL',
                'https://api.razorpay.com/v1'
            ),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Configuration
    |--------------------------------------------------------------------------
    */

    'http' => [
        'timeout' => 15,
        'connect_timeout' => 5,
    ],

];
