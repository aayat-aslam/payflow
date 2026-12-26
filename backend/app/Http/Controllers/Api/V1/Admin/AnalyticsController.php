<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\User;
use App\Services\RevenueAnalyticsService;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnalyticsController extends Controller
{
    public function __invoke(
        Request $request,
        RevenueAnalyticsService $analytics,
        SubscriptionService $subscriptions
    ): JsonResponse {
        $input = $request->validate([
            'range' => ['nullable', Rule::in(array_keys(RevenueAnalyticsService::RANGES))],
            // Browsers may send older names, such as Asia/Calcutta.
            'timezone' => ['nullable', 'timezone:all_with_bc'],
        ]);

        $timezone = $input['timezone'] ?? 'UTC';
        $revenue = $analytics->summarize($input['range'] ?? '30d', $timezone);
        $start = CarbonImmutable::parse($revenue['start'], $timezone)->utc();
        $customers = User::query()->where('is_admin', false);

        return response()->json([
            'data' => [
                ...$revenue,
                'customers_count' => (clone $customers)->count(),
                'new_customers_count' => (clone $customers)->where('created_at', '>=', $start)->count(),
                'active_subscriptions_count' => $subscriptions->all()->where('is_active', true)->count(),
                'pending_refunds_count' => Refund::query()->where('status', Refund::STATUS_PENDING)->count(),
            ],
        ]);
    }
}
