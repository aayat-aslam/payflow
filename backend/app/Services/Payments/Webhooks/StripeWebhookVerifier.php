<?php

namespace App\Services\Payments\Webhooks;

use RuntimeException;

class StripeWebhookVerifier
{
    /**
     * Verify the Stripe-Signature header.
     *
     * Stripe signs:
     * timestamp + "." + raw request body
     */
    public function verify(
        string $payload,
        ?string $signatureHeader
    ): bool {

        if (empty($signatureHeader)) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) !== 2) {
                continue;
            }

            [$key, $value] = $segments;

            if ($key === 't') {
                $timestamp = $value;
            }

            if ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (
            ! is_string($timestamp) ||
            ! ctype_digit($timestamp) ||
            empty($signatures)
        ) {
            return false;
        }

        $timestampInteger = (int) $timestamp;

        $tolerance = (int) config(
            'payments.webhooks.stripe.tolerance',
            300
        );

        if (
            abs(time() - $timestampInteger) > $tolerance
        ) {
            return false;
        }

        $secrets = config(
            'payments.webhooks.stripe.secrets',
            []
        );

        if (empty($secrets)) {
            throw new RuntimeException(
                'Stripe webhook secret is not configured.'
            );
        }

        $signedPayload = $timestamp.'.'.$payload;

        foreach ($secrets as $secret) {

            $expected = hash_hmac(
                'sha256',
                $signedPayload,
                $secret
            );

            foreach ($signatures as $signature) {
                if (
                    preg_match('/^[a-f0-9]{64}$/i', $signature) &&
                    hash_equals($expected, $signature)
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
