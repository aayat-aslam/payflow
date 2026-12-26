<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * An invoice is a paid order, so it can't be changed after payment.
 */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payment = $this->paidPayment;

        return [
            'id' => $this->id,
            'invoice_number' => 'INV-'.Str::after($this->order_number, 'PF-'),
            'order_number' => $this->order_number,
            'status' => $payment->status,
            'issued_at' => $payment->paid_at?->toISOString(),

            'subtotal_amount' => $this->subtotal_amount,
            'tax_amount' => $this->tax_amount,
            'total_amount' => $this->total_amount,
            'refunded_amount' => $payment->refunded_amount,
            'currency' => $this->currency,

            'customer' => $this->whenLoaded('user', fn () => [
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),

            'items' => OrderItemResource::collection($this->whenLoaded('items')),

            'payment' => [
                'id' => $payment->id,
                'gateway' => $payment->gateway,
                'payment_method' => $payment->payment_method,
                'payment_reference' => $payment->payment_reference,
            ],
        ];
    }
}
