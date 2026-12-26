<?php

use App\Models\Payment;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(
    'payments.{paymentId}',
    function ($user, int $paymentId) {
        return Payment::query()
            ->whereKey($paymentId)
            ->where('user_id', $user->id)
            ->exists();
    }
);
