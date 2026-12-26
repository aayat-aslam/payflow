<?php

namespace App\Services\Payments\Webhooks;

use App\Events\PaymentStatusUpdated;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PaymentStateTransitionService
{
    /**
     * Apply a trusted gateway event to a local payment.
     */
    public function apply(
        string $gateway,
        string $eventType,
        array $payload
    ): void {

        $targetStatus = $this->targetStatus($gateway, $eventType);

        // Ignore events that don't change a payment, such as customer.created.
        if ($targetStatus === null) {
            return;
        }

        $details = $this->extractPaymentDetails(
            $gateway,
            $payload
        );

        if (! $details) {
            return;
        }

        DB::transaction(function () use (
            $gateway,
            $targetStatus,
            $details
        ) {

            $paymentQuery = Payment::query()
                ->where('gateway', $gateway);

            $payment = null;

            if (! empty($details['payment_id'])) {
                $payment = (clone $paymentQuery)
                    ->where('gateway_payment_id', $details['payment_id'])
                    ->lockForUpdate()
                    ->first();
            }

            if (! $payment && ! empty($details['order_id'])) {
                $payment = (clone $paymentQuery)
                    ->where('gateway_order_id', $details['order_id'])
                    ->lockForUpdate()
                    ->first();
            }

            /*
             * Used when the provider's reference was never saved, for example
             * after a timeout. The reference is unique, unlike the local ID,
             * which can be reused after a database reset.
             */
            if (! $payment && ! empty($details['payment_reference'])) {
                $payment = (clone $paymentQuery)
                    ->where('payment_reference', $details['payment_reference'])
                    ->lockForUpdate()
                    ->first();
            }

            if (! $payment) {
                /*
                 * Throwing allows queue retries and investigation.
                 * Never silently discard a payment-related event
                 * that cannot be associated with a local payment.
                 */
                throw new RuntimeException(
                    'Webhook could not be matched to a local payment.'
                );
            }

            /*
             * Check the gateway order reference whenever available.
             */
            if (
                ! empty($details['order_id']) &&
                ! empty($payment->gateway_order_id) &&
                $payment->gateway_order_id !== $details['order_id']
            ) {
                throw new RuntimeException(
                    'Webhook gateway order ID does not match payment.'
                );
            }

            /*
             * A successful payment must match the amount and currency.
             */
            if ($targetStatus === Payment::STATUS_SUCCEEDED) {

                if (
                    $details['amount'] === null ||
                    $details['currency'] === null
                ) {
                    throw new RuntimeException(
                        'Successful webhook is missing amount or currency.'
                    );
                }

                if (
                    (int) $details['amount'] !== (int) $payment->amount ||
                    strtoupper($details['currency']) !==
                    strtoupper($payment->currency)
                ) {
                    throw new RuntimeException(
                        'Webhook amount or currency does not match payment.'
                    );
                }

                // Repeated success events must not undo a later refund.
                if ($payment->hasBeenPaid()) {
                    return;
                }

                $payment->status = Payment::STATUS_SUCCEEDED;

                $payment->paid_at ??= now();

                $payment->failure_code = null;
                $payment->failure_message = null;

                if (
                    ! empty($details['payment_id']) &&
                    ! empty($payment->gateway_payment_id) &&
                    $payment->gateway_payment_id !== $details['payment_id']
                ) {
                    throw new RuntimeException(
                        'Webhook gateway payment ID does not match payment.'
                    );
                }

                $payment->gateway_payment_id ??= $details['payment_id'];
                $payment->gateway_order_id ??= $details['order_id'];

                if (! empty($details['method'])) {
                    $payment->payment_method =
                        $details['method'];
                }

                $payment->save();

                $this->broadcastStatus($payment);

                $order = Order::query()
                    ->lockForUpdate()
                    ->findOrFail($payment->order_id);

                /*
                 * Only complete an order that is still awaiting payment.
                 * Never overwrite a later order lifecycle state.
                 */
                if ($order->status === 'pending_payment') {
                    $order->status = 'completed';
                    $order->save();
                } else {
                    // The customer may have paid twice and need a refund.
                    Log::critical('Payment received for an order that was not awaiting payment.', [
                        'order_id' => $order->id,
                        'order_status' => $order->status,
                        'payment_id' => $payment->id,
                        'payment_reference' => $payment->payment_reference,
                    ]);
                }

                return;
            }

            /*
             * Ignore failure/cancellation events once the payment
             * has succeeded or otherwise reached a final state.
             */
            if (! $payment->isActive()) {
                return;
            }

            if ($targetStatus === Payment::STATUS_FAILED) {
                /*
                 * A declined attempt is not final: Stripe and Razorpay let
                 * the customer try again on the same payment. Keep it active
                 * so a second payment can't be started and both succeed.
                 */
                $payment->failure_code =
                    $details['failure_code'];

                $payment->failure_message =
                    $details['failure_message'];

                $payment->save();

                return;
            }

            if ($targetStatus === Payment::STATUS_CANCELLED) {
                $payment->status = Payment::STATUS_CANCELLED;
                $payment->cancelled_at = now();
                $payment->save();

                $this->broadcastStatus($payment);
            }
        }, attempts: 3);
    }

    /**
     * Tell the customer's open pages about a new status, once it is committed.
     */
    private function broadcastStatus(Payment $payment): void
    {
        if (! $payment->wasChanged('status')) {
            return;
        }

        $paymentId = (int) $payment->id;
        $userId = (int) $payment->user_id;
        $status = (string) $payment->status;
        $reference = $payment->payment_reference;

        // A broadcasting problem is reported but must not fail the payment.
        DB::afterCommit(fn () => rescue(
            fn () => PaymentStatusUpdated::dispatch(
                $paymentId,
                $userId,
                $status,
                $reference
            )
        ));
    }

    /**
     * Determine the local status for a supported event.
     */
    private function targetStatus(
        string $gateway,
        string $eventType
    ): ?string {

        return match ($gateway.':'.$eventType) {

            'stripe:payment_intent.succeeded',
            'razorpay:payment.captured',
            'razorpay:order.paid' => Payment::STATUS_SUCCEEDED,

            'stripe:payment_intent.payment_failed',
            'razorpay:payment.failed' => Payment::STATUS_FAILED,

            'stripe:payment_intent.canceled' => Payment::STATUS_CANCELLED,

            default => null,
        };
    }

    /**
     * Extract a normalized payment representation.
     */
    private function extractPaymentDetails(
        string $gateway,
        array $payload
    ): ?array {

        if ($gateway === 'stripe') {

            $object = $payload['data']['object'] ?? [];

            if (! is_array($object)) {
                return null;
            }

            return [
                'payment_id' => $object['id'] ?? null,

                // The payment intent ID is stored as the gateway order ID.
                'order_id' => $object['id'] ?? null,

                'payment_reference' => $object['metadata']['payment_reference'] ?? null,

                'amount' => $object['amount_received']
                    ?? $object['amount']
                        ?? null,

                'currency' => $object['currency'] ?? null,

                'method' => null,

                'failure_code' => $object['last_payment_error']['code'] ?? null,

                'failure_message' => $object['last_payment_error']['message'] ?? null,
            ];
        }

        if ($gateway === 'razorpay') {

            $payment = $payload['payload']['payment']['entity'] ?? [];

            $order = $payload['payload']['order']['entity'] ?? [];

            if (! is_array($payment) || ! is_array($order)) {
                return null;
            }

            return [
                'payment_id' => $payment['id'] ?? null,

                'order_id' => $payment['order_id']
                    ?? $order['id']
                        ?? null,

                'payment_reference' => $payment['notes']['payment_reference']
                    ?? $order['notes']['payment_reference']
                        ?? null,

                'amount' => $payment['amount']
                    ?? $order['amount_paid']
                        ?? null,

                'currency' => $payment['currency']
                    ?? $order['currency']
                        ?? null,

                'method' => $payment['method'] ?? null,

                'failure_code' => $payment['error_code'] ?? null,

                'failure_message' => $payment['error_description'] ?? null,
            ];
        }

        return null;
    }
}
