<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_price_id' => $this->product_price_id,
            'product_name' => $this->product_name,
            'unit_amount' => $this->unit_amount,
            'quantity' => $this->quantity,
            'total_amount' => $this->total_amount,
            'currency' => $this->currency,
        ];
    }
}
