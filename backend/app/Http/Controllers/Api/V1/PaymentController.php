<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Payments\PaymentConflictException;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Exceptions\Payments\PaymentNotCreatedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreatePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly PaymentSyncService $syncService
    ) {}

    /**
     * Create or replay a payment attempt.
     */
    public function store(
        CreatePaymentRequest $request,
        int $order
    ): JsonResponse {

        $idempotencyKey = $request->header(
            'Idempotency-Key'
        );

        $validator = Validator::make(
            ['idempotency_key' => $idempotencyKey],
            [
                'idempotency_key' => [
                    'required',
                    'string',
                    'max:100',
                    'regex:/^[A-Za-z0-9._:-]+$/',
                ],
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'A valid Idempotency-Key header is required.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $result = $this->paymentService->createForOrder(
                $request->user(),
                $order,
                $request->validated('gateway'),
                $idempotencyKey
            );

            $payment = $result['payment'];

            return response()->json([
                'message' => $result['replay']
                    ? 'Existing payment returned.'
                    : 'Payment initialized successfully.',

                'data' => [
                    'payment' => new PaymentResource($payment),

                    'checkout' => $result['checkout'],
                ],

                'meta' => [
                    'idempotent_replay' => $result['replay'],
                ],

            ], $result['replay'] ? 200 : 201);

        } catch (PaymentConflictException $exception) {

            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);

        } catch (PaymentNotCreatedException) {

            // Retrying needs a new idempotency key; the old one returns the
            // failed payment.
            return response()->json([
                'message' => 'The payment could not be started. Please try again or choose another payment method.',
                'code' => 'PAYMENT_NOT_CREATED',
                'retryable' => true,
                'reconciliation_required' => false,
            ], 502);

        } catch (PaymentGatewayException $exception) {

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'PAYMENT_GATEWAY_ERROR',
                'retryable' => false,
                'reconciliation_required' => true,
            ], 502);
        }
    }

    /**
     * List payments belonging to the authenticated user's order.
     */
    public function index(
        Request $request,
        int $order
    ) {
        $ownedOrder = Order::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($order)
            ->firstOrFail();

        $payments = Payment::query()
            ->where('order_id', $ownedOrder->id)
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return PaymentResource::collection($payments);
    }

    /**
     * List all of the authenticated user's payments, newest first.
     */
    public function history(Request $request): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::query()
                ->where('user_id', $request->user()->id)
                ->with('order')
                ->latest()
                ->latest('id')
                ->paginate(10)
        );
    }

    /**
     * Show a payment belonging to the authenticated user.
     */
    public function show(
        Request $request,
        int $payment
    ): PaymentResource {

        $payment = Payment::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($payment)
            ->firstOrFail();

        return new PaymentResource($payment);
    }

    /**
     * Check an unfinished payment with the provider and return it.
     */
    public function sync(
        Request $request,
        int $payment
    ): PaymentResource {

        $payment = Payment::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($payment)
            ->firstOrFail();

        // The page calls this repeatedly; limit requests to the provider.
        if (Cache::add("payment-sync:{$payment->id}", true, 4)) {
            try {
                $payment = $this->syncService->sync($payment);
            } catch (Throwable $exception) {
                // The webhook or the next check can still confirm it.
                report($exception);

                $payment->refresh();
            }
        }

        return new PaymentResource($payment);
    }

    /**
     * Return what the customer needs to continue an unfinished payment.
     */
    public function checkout(
        Request $request,
        int $payment
    ): JsonResponse {

        $payment = Payment::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($payment)
            ->firstOrFail();

        try {
            $result = $this->paymentService->resume($payment);
        } catch (PaymentConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'data' => [
                'payment' => new PaymentResource($result['payment']),
                'checkout' => $result['checkout'],
            ],
        ]);
    }
}
