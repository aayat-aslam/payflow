<?php

namespace App\Services\Payments\Webhooks;

use RuntimeException;

class RazorpayWebhookVerifier
{
    /**
     * Verify Razorpay's X-Razorpay-Signature header.
     *
     * Razorpay uses:
     * HMAC-SHA256(raw request body, webhook secret)
     */
    public function verify(
        string $payload,
        ?string $signature
    ): bool {

        if (
            empty($signature) ||
            ! preg_match('/^[a-f0-9]{64}$/i', $signature)
        ) {
            return false;
        }

        $secrets = config(
            'payments.webhooks.razorpay.secrets',
            []
        );

        if (empty($secrets)) {
            throw new RuntimeException(
                'Razorpay webhook secret is not configured.'
            );
        }

        foreach ($secrets as $secret) {

            $expected = hash_hmac(
                'sha256',
                $payload,
                $secret
            );

            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
