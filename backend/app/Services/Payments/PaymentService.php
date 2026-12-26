<?php

namespace App\Services\Payments;

use App\Exceptions\Payments\PaymentConflictException;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Exceptions\Payments\PaymentNotCreatedException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
        private readonly PaymentRetryPolicy $retryPolicy
    ) {}

    /**
     * Create a payment attempt for an existing customer order.
     *
     * @return array{
     *     payment: Payment,
     *     replay: bool,
     *     checkout: array
     * }
     */
    public function createForOrder(
        User $user,
        int $orderId,
        string $gatewayName,
        string $idempotencyKey
    ): array {

        try {
            /*
             * STEP 1:
             * Create the local payment record inside a transaction.
             *
             * Lock the order to serialize competing checkout requests.
             */
            $result = DB::transaction(function () use (
                $user,
                $orderId,
                $gatewayName,
                $idempotencyKey
            ) {

                $order = Order::query()
                    ->where('user_id', $user->id)
                    ->whereKey($orderId)
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * STEP 2:
                 * Check whether this idempotency key already exists.
                 */
                $existingPayment = Payment::query()
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingPayment) {
                    if (
                        $existingPayment->order_id !== $order->id ||
                        $existingPayment->gateway !== $gatewayName
                    ) {
                        throw new PaymentConflictException(
                            'This idempotency key was already used for a different payment request.'
                        );
                    }

                    return [
                        'payment' => $existingPayment,
                        'replay' => true,
                    ];
                }

                /*
                 * STEP 3:
                 * Validate the order lifecycle.
                 */
                if ($order->status !== 'pending_payment') {
                    throw new PaymentConflictException(
                        'This order is not eligible for a new payment.'
                    );
                }

                if ($order->total_amount <= 0) {
                    throw new PaymentConflictException(
                        'Order amount must be greater than zero.'
                    );
                }

                /*
                 * STEP 4:
                 * Check for another active payment.
                 */
                $activePayment = Payment::query()
                    ->where('order_id', $order->id)
                    ->whereIn('status', [
                        Payment::STATUS_INITIATED,
                        Payment::STATUS_PENDING,
                    ])
                    ->lockForUpdate()
                    ->first();

                if ($activePayment) {
                    throw new PaymentConflictException(
                        'An active payment already exists for this order.'
                    );
                }

                // Limits attempts for every new payment, not only retries.
                $attemptNumber = $this->retryPolicy->validate($order);

                /*
                 * STEP 5:
                 * Create the local payment attempt.
                 *
                 * The frontend never supplies the amount.
                 * We always use the authoritative order total.
                 */
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'user_id' => $user->id,

                    'payment_reference' => 'PF-'.
                        strtoupper(Str::uuid()->toString()),

                    'gateway' => $gatewayName,

                    'attempt_number' => $attemptNumber,

                    'idempotency_key' => $idempotencyKey,

                    'amount' => $order->total_amount,

                    'currency' => strtoupper($order->currency),

                    'status' => Payment::STATUS_INITIATED,

                    'checkout_status' => Payment::CHECKOUT_ACTIVE,
                    'checkout_expires_at' => now()->addMinutes(Payment::CHECKOUT_MINUTES),

                    'initiated_at' => now(),
                ]);

                return [
                    'payment' => $payment,
                    'replay' => false,
                ];
            }, attempts: 3);

        } catch (QueryException $exception) {

            /*
             * PostgreSQL unique constraints are the final defense
             * against concurrent duplicate inserts.
             *
             * After the failed transaction rolls back, recover
             * the existing idempotent payment if one exists.
             */
            $existingPayment = Payment::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingPayment) {
                if (
                    $existingPayment->order_id !== $orderId ||
                    $existingPayment->gateway !== $gatewayName
                ) {
                    throw new PaymentConflictException(
                        'This idempotency key was already used for a different payment request.',
                        previous: $exception
                    );
                }

                return $this->buildExistingResult(
                    $existingPayment
                );
            }

            $activePayment = Payment::query()
                ->where('order_id', $orderId)
                ->whereIn('status', [
                    Payment::STATUS_INITIATED,
                    Payment::STATUS_PENDING,
                ])
                ->first();

            if ($activePayment) {
                throw new PaymentConflictException(
                    'An active payment already exists for this order.',
                    previous: $exception
                );
            }

            throw $exception;
        }

        $payment = $result['payment'];

        /*
         * STEP 6:
         * Return an existing payment without unnecessarily
         * creating a new payment attempt.
         */
        if ($result['replay']) {
            return $this->buildExistingResult($payment);
        }

        /*
         * STEP 7:
         * Call the external gateway OUTSIDE the DB transaction.
         *
         * This avoids holding PostgreSQL locks while waiting
         * for an external HTTP request.
         */
        return $this->initializeGatewayPayment(
            $payment
        );
    }

    /**
     * Initialize the selected payment gateway.
     */
    private function initializeGatewayPayment(
        Payment $payment
    ): array {

        $order = $payment->order;

        try {
            $gateway = $this->gatewayManager->driver(
                $payment->gateway
            );

            $gatewayResult = $gateway->createPayment(
                $payment,
                $order
            );

            /*
             * STEP 8:
             * Persist gateway response in a separate transaction.
             */
            $payment = DB::transaction(function () use (
                $payment,
                $gatewayResult
            ) {

                $lockedPayment = Payment::query()
                    ->lockForUpdate()
                    ->findOrFail($payment->id);

                /*
                 * Do not overwrite a final state that may have
                 * been updated by another trusted process.
                 */
                if (! $lockedPayment->isActive()) {
                    return $lockedPayment;
                }

                $lockedPayment->gateway_order_id =
                    $gatewayResult->gatewayOrderId;

                $lockedPayment->gateway_payment_id =
                    $gatewayResult->gatewayPaymentId;

                $lockedPayment->gateway_client_secret =
                    $gatewayResult->clientSecret;

                /*
                 * Store only safe metadata.
                 * Never store client_secret in raw gateway_response.
                 */
                $lockedPayment->gateway_response =
                    $this->sanitizeGatewayResponse(
                        $gatewayResult->rawResponse
                    );

                $lockedPayment->status =
                    Payment::STATUS_PENDING;

                $lockedPayment->save();

                return $lockedPayment;
            });

            return [
                'payment' => $payment->fresh(),
                'replay' => false,
                'checkout' => [
                    'gateway' => $payment->gateway,

                    'gateway_order_id' => $payment->gateway_order_id,

                    'client_secret' => $payment->gateway_client_secret,

                    'public_key' => $gatewayResult->publicKey,

                    'status' => $payment->status,
                ],
            ];

        } catch (PaymentNotCreatedException $exception) {
            // No payment exists at the provider, so free the order for
            // another attempt with a new idempotency key.
            $this->markAsFailed($payment, $exception);

            report($exception);

            throw $exception;
        } catch (PaymentGatewayException $exception) {

            /*
             * Keep the payment initiated.
             *
             * A timeout does not prove the gateway rejected
             * the request. Reconciliation is required before
             * another external order creation is attempted.
             */
            report($exception);

            throw $exception;
        }
    }

    private function markAsFailed(
        Payment $payment,
        PaymentNotCreatedException $exception
    ): void {
        DB::transaction(function () use ($payment, $exception) {
            $lockedPayment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if (! $lockedPayment->isActive()) {
                return;
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_FAILED,
                'failure_code' => Payment::FAILURE_NOT_CREATED,
                'failure_message' => $exception->getMessage(),
                'failed_at' => now(),
            ]);
        });
    }

    /**
     * Return the checkout details of an unfinished payment.
     */
    public function resume(Payment $payment): array
    {
        if (! $payment->isActive()) {
            throw new PaymentConflictException(
                'This payment is already finished.'
            );
        }

        // Give the customer time to pay before the checkout expires again.
        $payment->update([
            'checkout_status' => Payment::CHECKOUT_ACTIVE,
            'checkout_expires_at' => now()->addMinutes(Payment::CHECKOUT_MINUTES),
            'abandoned_at' => null,
        ]);

        return $this->buildExistingResult($payment);
    }

    /**
     * Return an existing payment safely.
     */
    private function buildExistingResult(
        Payment $payment
    ): array {

        return [
            'payment' => $payment->fresh(),
            'replay' => true,
            'checkout' => [
                'gateway' => $payment->gateway,

                'gateway_order_id' => $payment->gateway_order_id,

                'client_secret' => $payment->gateway_client_secret,

                'public_key' => $this->publicKeyFor(
                    $payment->gateway
                ),

                'status' => $payment->status,
            ],
        ];
    }

    /**
     * Resolve only the public gateway key.
     */
    private function publicKeyFor(string $gateway): ?string
    {
        return match ($gateway) {
            'stripe' => config(
                'payments.gateways.stripe.publishable_key'
            ),

            'razorpay' => config(
                'payments.gateways.razorpay.key_id'
            ),

            default => null,
        };
    }

    /**
     * Keep only safe gateway metadata.
     */
    private function sanitizeGatewayResponse(array $response): array
    {
        $allowedKeys = [
            'id',
            'entity',
            'status',
            'amount',
            'currency',
            'created',
            'capture_method',
            'confirmation_method',
        ];

        return array_intersect_key(
            $response,
            array_flip($allowedKeys)
        );
    }
}
