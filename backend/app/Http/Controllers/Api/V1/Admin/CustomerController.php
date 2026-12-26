<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\CustomerResource;
use App\Http\Resources\Admin\PaymentResource;
use App\Http\Resources\Admin\SubscriptionResource;
use App\Models\Payment;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,blocked'],
        ]);

        return CustomerResource::collection(
            User::query()
                ->where('is_admin', false)
                ->when($input['search'] ?? null, fn ($query, $search) => $query->search($search))
                ->when($input['status'] ?? null, fn ($query, $status) => $status === 'blocked'
                    ? $query->whereNotNull('blocked_at')
                    : $query->whereNull('blocked_at'))
                ->withCount('orders')
                ->with(['payments' => $this->paidAmounts(...)])
                ->latest()
                ->latest('id')
                ->paginate(20)
        );
    }

    public function show(int $customer, SubscriptionService $subscriptions): JsonResponse
    {
        $customer = User::query()
            ->withCount('orders')
            ->with(['payments' => $this->paidAmounts(...)])
            ->findOrFail($customer);

        return response()->json([
            'data' => [
                'customer' => new CustomerResource($customer),
                'subscriptions' => SubscriptionResource::collection($subscriptions->forUser($customer)),
                'payments' => PaymentResource::collection(
                    $customer->payments()->with('order')->latest()->latest('id')->limit(10)->get()
                ),
            ],
        ]);
    }

    /**
     * Stop a customer from signing in. Their orders and payments are kept, and
     * payments already in progress still complete.
     */
    public function block(int $customer): CustomerResource|JsonResponse
    {
        $customer = User::query()->findOrFail($customer);

        if ($customer->is_admin) {
            return response()->json(['message' => 'Administrators can\'t be blocked.'], 409);
        }

        $customer->forceFill(['blocked_at' => $customer->blocked_at ?? now()])->save();

        return new CustomerResource($customer);
    }

    public function unblock(int $customer): CustomerResource
    {
        $customer = User::query()->findOrFail($customer);
        $customer->forceFill(['blocked_at' => null])->save();

        return new CustomerResource($customer);
    }

    /**
     * Only the columns needed to add up what a customer spent.
     */
    private function paidAmounts($query): void
    {
        $query->select(['id', 'user_id', 'currency', 'amount', 'refunded_amount'])
            ->whereIn('status', Payment::PAID_STATUSES);
    }
}
