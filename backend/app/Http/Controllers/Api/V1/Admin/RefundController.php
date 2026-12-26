<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\Payments\PaymentConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateRefundRequest;
use App\Http\Resources\Admin\RefundResource;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payments\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([Refund::STATUS_PENDING, Refund::STATUS_SUCCEEDED, Refund::STATUS_FAILED])],
        ]);

        return RefundResource::collection(
            Refund::query()
                ->with(['payment.order', 'payment.user', 'creator'])
                ->when($input['search'] ?? null, fn ($query, $search) => $query
                    ->whereHas('payment', fn ($query) => $query->search($search)))
                ->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->latest()
                ->latest('id')
                ->paginate(20)
        );
    }

    /**
     * Start a refund. The result can be succeeded, pending or failed.
     */
    public function store(
        CreateRefundRequest $request,
        int $payment,
        RefundService $refunds
    ): JsonResponse {
        try {
            $refund = $refunds->create(
                Payment::query()->findOrFail($payment),
                $request->user(),
                $request->integer('amount'),
                $request->validated('reason'),
                $request->validated('idempotency_key')
            );
        } catch (PaymentConflictException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return (new RefundResource($refund->load('creator')))
            ->response()
            ->setStatusCode($refund->wasRecentlyCreated ? 201 : 200);
    }
}
