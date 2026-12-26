<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'order_id' => $this->order_id,

            'order_number' => $this->whenLoaded('order', fn () => $this->order->order_number),

            'payment_reference' => $this->payment_reference,

            'gateway' => $this->gateway,

            'gateway_order_id' => $this->gateway_order_id,

            'gateway_payment_id' => $this->gateway_payment_id,

            'amount' => $this->amount,

            'refunded_amount' => $this->refunded_amount,

            'currency' => $this->currency,

            'status' => $this->status,

            'checkout_status' => $this->checkout_status,

            'payment_method' => $this->payment_method,

            'failure_code' => $this->failure_code,

            'failure_message' => $this->failure_message,

            'paid_at' => $this->paid_at,

            'created_at' => $this->created_at,

            'updated_at' => $this->updated_at,
        ];
    }
}
