<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Validation\ValidationException;

class PaymentRetryPolicy
{
    public const MAX_ATTEMPTS = 3;

    public function validate(Order $order): int
    {
        if ($order->status !== 'pending_payment') {
            throw ValidationException::withMessages([
                'order' => [
                    'This order is not eligible for payment.',
                ],
            ]);
        }

        $payments = Payment::query()
            ->where('order_id', $order->id)
            ->orderByDesc('attempt_number')
            ->lockForUpdate()
            ->get();

        $successful = $payments->contains(
            fn (Payment $payment) => $payment->status === 'succeeded'
        );

        if ($successful) {
            throw ValidationException::withMessages([
                'payment' => [
                    'This order has already been paid.',
                ],
            ]);
        }

        $active = $payments->contains(
            fn (Payment $payment) => in_array(
                $payment->status,
                ['initiated', 'pending', 'processing'],
                true
            )
        );

        if ($active) {
            throw ValidationException::withMessages([
                'payment' => [
                    'A payment attempt is already active.',
                    'Check its status before starting another attempt.',
                ],
            ]);
        }

        // Refused by the provider or abandoned, so the customer never got to
        // pay or never tried.
        $attemptCount = $payments
            ->where('checkout_status', '!==', Payment::CHECKOUT_EXPIRED)
            ->where('failure_code', '!==', Payment::FAILURE_NOT_CREATED)
            ->count();

        if ($attemptCount >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'payment' => [
                    'This order has reached the limit of '.self::MAX_ATTEMPTS.' payment attempts.',
                ],
            ]);
        }

        $latestPayment = $payments->first();

        if (
            $latestPayment &&
            $latestPayment->retry_allowed_at &&
            now()->lt($latestPayment->retry_allowed_at)
        ) {
            throw ValidationException::withMessages([
                'payment' => [
                    'Please wait before retrying payment.',
                ],
            ]);
        }

        return ($latestPayment?->attempt_number ?? 0) + 1;
    }
}
