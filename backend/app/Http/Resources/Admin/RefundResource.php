<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'refund_reference' => $this->refund_reference,
            'gateway_refund_id' => $this->gateway_refund_id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'reason' => $this->reason,
            'failure_message' => $this->failure_message,
            'processed_at' => $this->processed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            // Null when the refund was made in the provider's dashboard.
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'payment' => new PaymentResource($this->whenLoaded('payment')),
        ];
    }
}
