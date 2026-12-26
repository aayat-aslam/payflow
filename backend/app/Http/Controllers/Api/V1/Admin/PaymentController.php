<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\PaymentResource;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payments\PaymentSyncService;
use App\Services\Payments\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Throwable;

class PaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'gateway' => ['nullable', Rule::in(['stripe', 'razorpay'])],
            'status' => ['nullable', Rule::in(['open', ...Payment::PAID_STATUSES, Payment::STATUS_FAILED, Payment::STATUS_CANCELLED])],
        ]);

        return PaymentResource::collection(
            Payment::query()
                ->with(['order', 'user'])
                ->when($input['search'] ?? null, fn ($query, $search) => $query->search($search))
                ->when($input['gateway'] ?? null, fn ($query, $gateway) => $query->where('gateway', $gateway))
                ->when($input['status'] ?? null, fn ($query, $status) => $query->whereIn(
                    'status',
                    $status === 'open' ? [Payment::STATUS_INITIATED, Payment::STATUS_PENDING] : [$status]
                ))
                ->latest()
                ->latest('id')
                ->paginate(20)
        );
    }

    public function show(int $payment): PaymentResource
    {
        return $this->details(Payment::query()->findOrFail($payment));
    }

    /**
     * Check an unfinished payment and its pending refunds with the provider.
     */
    public function sync(
        int $payment,
        PaymentSyncService $payments,
        RefundService $refunds
    ): PaymentResource|JsonResponse {
        $payment = Payment::query()->findOrFail($payment);

        try {
            $payments->sync($payment);

            $payment->refunds()
                ->where('status', Refund::STATUS_PENDING)
                ->get()
                ->each(fn (Refund $refund) => $refunds->sync($refund));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'The payment could not be checked with the provider. Please try again.',
            ], 502);
        }

        return $this->details($payment->fresh());
    }

    private function details(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load([
            'order',
            'user',
            'refunds' => fn ($query) => $query->latest('id'),
            'refunds.creator',
        ]));
    }
}
