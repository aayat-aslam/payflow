<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\PaymentResource as CustomerPaymentResource;
use Illuminate\Http\Request;

class PaymentResource extends CustomerPaymentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'attempt_number' => $this->attempt_number,
            'customer' => new CustomerResource($this->whenLoaded('user')),
            'refundable_amount' => $this->whenLoaded('refunds', fn () => $this->refundableAmount()),
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
        ];
    }
}
