<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this['id'],
            'product_name' => $this['product_name'],
            'quantity' => $this['quantity'],
            'status' => $this['is_active'] ? 'active' : 'expired',
            'started_at' => $this['started_at']->toISOString(),
            'ends_at' => $this['ends_at']->toISOString(),
            'last_order_id' => $this['last_order_id'],
            'price' => new ProductPriceResource($this['price']),
            'can_renew' => $this['can_renew'],
        ];
    }
}
