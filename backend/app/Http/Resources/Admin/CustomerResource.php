<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_admin' => $this->is_admin,
            'blocked_at' => $this->blocked_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'orders_count' => $this->whenCounted('orders'),
            'spent' => $this->whenLoaded('payments', fn () => $this->payments
                ->groupBy('currency')
                ->map(fn ($payments, $currency) => [
                    'currency' => $currency,
                    'amount' => $payments->sum(fn ($payment) => $payment->amount - $payment->refunded_amount),
                ])
                ->values()),
        ];
    }
}
