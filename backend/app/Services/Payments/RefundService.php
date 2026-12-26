<?php

namespace App\Services\Payments;

use App\DTOs\Payments\GatewayRefundResult;
use App\Exceptions\Payments\PaymentConflictException;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RefundService
{
    /** A refund the provider doesn't know after this long was never created. */
    private const LOST_AFTER_MINUTES = 15;

    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentStateTransitionService $transitions
    ) {}

    /**
     * Refund all or part of a payment.
     *
     * Repeating a call with the same idempotency key returns the first refund.
     * The refund stays pending when the provider's answer didn't arrive.
     */
    public function create(
        Payment $payment,
        User $admin,
        int $amount,
        string $reason,
        string $idempotencyKey
    ): Refund {

        // Saved before the provider is called, so no refund is ever untracked
        // and two refunds at once can't add up to more than the payment.
        $refund = DB::transaction(function () use ($payment, $admin, $amount, $reason, $idempotencyKey) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $existing = Refund::query()->firstWhere('idempotency_key', $idempotencyKey);

            if ($existing) {
                if ($existing->payment_id !== $payment->id || $existing->amount !== $amount) {
                    throw new PaymentConflictException('This refund was already submitted with different details.');
                }

                return $existing;
            }

            if (! $payment->hasBeenPaid()) {
                throw new PaymentConflictException('Only paid payments can be refunded.');
            }

            if (empty($payment->gateway_payment_id)) {
                throw new PaymentConflictException('This payment has no provider ID, so it can only be refunded in the provider dashboard.');
            }

            if ($amount > $payment->refundableAmount()) {
                throw new PaymentConflictException('The amount is more than what can still be refunded.');
            }

            return $payment->refunds()->create([
                'created_by' => $admin->id,
                'refund_reference' => 'RF-'.Str::upper((string) Str::uuid()),
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'currency' => $payment->currency,
                'status' => Refund::STATUS_PENDING,
                'reason' => $reason,
            ]);
        });

        if (! $refund->wasRecentlyCreated) {
            return $refund;
        }

        try {
            $result = $this->gateways->driver($payment->gateway)->refund($refund);
        } catch (PaymentGatewayException $exception) {
            // It may have gone through. sync() finds out later.
            report($exception);

            return $refund;
        }

        return $this->apply($refund, $result);
    }

    /**
     * Update a pending refund with the provider's result.
     */
    public function sync(Refund $refund): Refund
    {
        if ($refund->status !== Refund::STATUS_PENDING) {
            return $refund;
        }

        $result = $this->gateways->driver($refund->payment->gateway)->findRefund($refund);

        if ($result) {
            return $this->apply($refund, $result);
        }

        if (
            empty($refund->gateway_refund_id) &&
            $refund->created_at->lt(now()->subMinutes(self::LOST_AFTER_MINUTES))
        ) {
            return $this->apply($refund, new GatewayRefundResult(
                status: Refund::STATUS_FAILED,
                failureMessage: 'The provider never received this refund.',
            ));
        }

        return $refund;
    }

    /**
     * Apply a verified refund webhook, including refunds that were made in the
     * provider's dashboard.
     */
    public function applyEvent(string $gateway, array $payload): void
    {
        $result = $this->gateways->driver($gateway)->parseRefundEvent($payload);

        if (! $result) {
            return;
        }

        DB::transaction(function () use ($gateway, $result) {
            $payment = empty($result->gatewayPaymentId) ? null : Payment::query()
                ->where('gateway', $gateway)
                ->where(fn ($query) => $query
                    ->where('gateway_payment_id', $result->gatewayPaymentId)
                    ->orWhere('gateway_order_id', $result->gatewayPaymentId))
                ->lockForUpdate()
                ->first();

            // Throwing lets the queue try again, for example when the refund
            // arrives before the payment itself was confirmed.
            if (! $payment || ! $payment->hasBeenPaid()) {
                throw new RuntimeException('Refund webhook could not be matched to a paid payment.');
            }

            $refund = $payment->refunds()->firstWhere('gateway_refund_id', $result->gatewayRefundId)
                ?? ($result->reference ? $payment->refunds()->firstWhere('refund_reference', $result->reference) : null);

            if (! $refund) {
                if (! $result->amount) {
                    throw new RuntimeException('Refund webhook is missing the amount.');
                }

                $refund = $payment->refunds()->create([
                    'refund_reference' => 'RF-'.Str::upper((string) Str::uuid()),
                    'gateway_refund_id' => $result->gatewayRefundId,
                    'amount' => $result->amount,
                    'currency' => $payment->currency,
                    'status' => Refund::STATUS_PENDING,
                ]);
            }

            $this->apply($refund, $result);
        }, attempts: 3);
    }

    /**
     * Save the provider's result and update the payment's refunded amount.
     */
    private function apply(Refund $refund, GatewayRefundResult $result): Refund
    {
        return DB::transaction(function () use ($refund, $result) {
            // Always lock the payment first, so refunds of one payment queue up.
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $refund->refresh();

            if (
                ($result->amount !== null && $result->amount !== $refund->amount) ||
                ($result->currency !== null && strtoupper($result->currency) !== strtoupper($refund->currency))
            ) {
                throw new RuntimeException("Refund {$refund->id} does not match the provider's amount or currency.");
            }

            // A failure confirmed by the provider is final.
            $isFinal = $refund->status === Refund::STATUS_FAILED && $refund->gateway_refund_id;

            // Events can arrive late: a completed refund can still fail, but
            // it doesn't go back to pending.
            $isStale = $refund->status === Refund::STATUS_SUCCEEDED && $result->status === Refund::STATUS_PENDING;

            if ($isFinal || $isStale) {
                return $refund;
            }

            $refund->gateway_refund_id ??= $result->gatewayRefundId;
            $refund->status = $result->status;
            $refund->failure_message = $result->status === Refund::STATUS_FAILED
                ? ($result->failureMessage ?? 'The provider could not complete the refund.')
                : null;
            $refund->processed_at = $result->status === Refund::STATUS_SUCCEEDED
                ? ($refund->processed_at ?? now())
                : null;
            $refund->save();

            $payment->refunded_amount = (int) $payment->refunds()
                ->where('status', Refund::STATUS_SUCCEEDED)
                ->sum('amount');

            $payment->status = match (true) {
                $payment->refunded_amount === 0 => Payment::STATUS_SUCCEEDED,
                $payment->refunded_amount < $payment->amount => Payment::STATUS_PARTIALLY_REFUNDED,
                default => Payment::STATUS_REFUNDED,
            };
            $payment->save();

            $this->transitions->broadcastStatus($payment);

            return $refund;
        }, attempts: 3);
    }
}
