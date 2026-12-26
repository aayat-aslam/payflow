<?php

use App\Http\Controllers\Api\PaymentRetryController;
use App\Http\Controllers\Api\V1\Admin;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Version 1
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Public Routes
    |--------------------------------------------------------------------------
    */

    Route::get('/health', HealthController::class);

    Route::prefix('auth')->group(function () {

        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1');

        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:5,1');

        // Public so that expired tokens can still be refreshed.
        Route::post('/refresh', [AuthController::class, 'refresh'])
            ->middleware('throttle:10,1');

    });

    // Public product endpoints
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{slug}', [ProductController::class, 'show']);

    /*
    |--------------------------------------------------------------------------
    | Protected Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware(['auth:api', 'not-blocked'])->prefix('auth')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/me', [AuthController::class, 'me']);

    });

    Route::middleware(['auth:api', 'not-blocked'])->group(function () {

        // Administrator-only product management
        Route::post('/products', [ProductController::class, 'store']);
        Route::put('/products/{product}', [ProductController::class, 'update'])
            ->whereNumber('product');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])
            ->whereNumber('product');

        // Customer orders
        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders/{order}', [OrderController::class, 'show'])
            ->whereNumber('order');

        Route::post(
            '/orders/{order}/payments',
            [PaymentController::class, 'store']
        )->whereNumber('order');

        Route::get(
            '/orders/{order}/payments',
            [PaymentController::class, 'index']
        )->whereNumber('order');

        // Customer billing
        Route::get('/payments', [PaymentController::class, 'history']);
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::get('/invoices/{order}', [InvoiceController::class, 'show'])
            ->whereNumber('order');
        Route::get('/subscriptions', [SubscriptionController::class, 'index']);

        Route::get(
            '/payments/{payment}',
            [PaymentController::class, 'show']
        )->whereNumber('payment');

        Route::post(
            '/payments/{payment}/sync',
            [PaymentController::class, 'sync']
        )->whereNumber('payment')->middleware('throttle:60,1');

        Route::get(
            '/payments/{payment}/checkout',
            [PaymentController::class, 'checkout']
        )->whereNumber('payment');

        Route::post(
            '/orders/{orderId}/payments/retry',
            [PaymentRetryController::class, 'store']
        )->whereNumber('orderId');

    });

    /*
    |--------------------------------------------------------------------------
    | Admin Dashboard
    |--------------------------------------------------------------------------
    */

    Route::middleware(['auth:api', 'not-blocked', 'admin'])->prefix('admin')->group(function () {

        Route::get('/analytics', Admin\AnalyticsController::class);

        Route::get('/payments', [Admin\PaymentController::class, 'index']);
        Route::get('/payments/{payment}', [Admin\PaymentController::class, 'show'])
            ->whereNumber('payment');
        Route::post('/payments/{payment}/sync', [Admin\PaymentController::class, 'sync'])
            ->whereNumber('payment')->middleware('throttle:60,1');

        Route::get('/refunds', [Admin\RefundController::class, 'index']);
        Route::post('/payments/{payment}/refunds', [Admin\RefundController::class, 'store'])
            ->whereNumber('payment')->middleware('throttle:30,1');

        Route::get('/invoices', [Admin\InvoiceController::class, 'index']);
        Route::get('/invoices/{order}', [Admin\InvoiceController::class, 'show'])
            ->whereNumber('order');

        Route::get('/subscriptions', [Admin\SubscriptionController::class, 'index']);

        Route::get('/customers', [Admin\CustomerController::class, 'index']);
        Route::get('/customers/{customer}', [Admin\CustomerController::class, 'show'])
            ->whereNumber('customer');
        Route::post('/customers/{customer}/block', [Admin\CustomerController::class, 'block'])
            ->whereNumber('customer');
        Route::delete('/customers/{customer}/block', [Admin\CustomerController::class, 'unblock'])
            ->whereNumber('customer');

    });

});

/*
|--------------------------------------------------------------------------
| Payment Provider Webhooks
|--------------------------------------------------------------------------
|
| Not versioned: these URLs are registered with Stripe and Razorpay.
| Requests are authenticated by signature, not by a user token.
|
*/

Route::prefix('webhooks')->middleware('throttle:120,1')->group(function () {
    Route::post('/stripe', [WebhookController::class, 'stripe']);
    Route::post('/razorpay', [WebhookController::class, 'razorpay']);
});
