<?php

namespace App\Services\Payments;

use App\Models\User;

class PaymentRetryService
{
    public function __construct(
        private readonly PaymentService $paymentService
    ) {}

    /**
     * Start a new payment after an earlier one ended.
     *
     * Not wrapped in a transaction: a rollback would delete our record of a
     * payment the provider has already created.
     */
    public function retry(
        User $user,
        int $orderId,
        string $gateway,
        string $idempotencyKey
    ): array {
        return $this->paymentService->createForOrder(
            $user,
            $orderId,
            $gateway,
            $idempotencyKey
        );
    }
}
