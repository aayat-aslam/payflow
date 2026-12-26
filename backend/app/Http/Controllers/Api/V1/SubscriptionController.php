<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SubscriptionController extends Controller
{
    public function index(
        Request $request,
        SubscriptionService $subscriptions
    ): AnonymousResourceCollection {
        return SubscriptionResource::collection(
            $subscriptions->forUser($request->user())
        );
    }
}
