<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class SubscriptionController extends Controller
{
    private const PER_PAGE = 20;

    public function index(
        Request $request,
        SubscriptionService $subscriptions
    ): AnonymousResourceCollection {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,expired'],
        ]);

        $found = $subscriptions->all($input['search'] ?? null);

        if (isset($input['status'])) {
            $found = $found->where('is_active', $input['status'] === 'active')->values();
        }

        // End dates are worked out from past orders, so the database can't
        // sort or page by them.
        $page = LengthAwarePaginator::resolveCurrentPage();

        return SubscriptionResource::collection(new LengthAwarePaginator(
            $found->forPage($page, self::PER_PAGE)->values(),
            $found->count(),
            self::PER_PAGE,
            $page
        ));
    }
}
