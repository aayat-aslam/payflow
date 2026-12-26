<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\SubscriptionResource as CustomerSubscriptionResource;
use Illuminate\Http\Request;

class SubscriptionResource extends CustomerSubscriptionResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            // One plan can have many subscribers.
            'id' => "{$this['user']->id}-{$this['id']}",
            'last_payment_id' => $this['last_payment_id'],
            'customer' => new CustomerResource($this['user']),
        ];
    }
}
