<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService
    ) {}

    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with('items')
            ->latest()
            ->latest('id') // Keeps orders from the same second in a fixed order.
            ->paginate(10);

        return OrderResource::collection($orders);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key');

        if (
            ! is_string($idempotencyKey) ||
            ! preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $idempotencyKey)
        ) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => [
                    'A valid Idempotency-Key header is required.',
                ],
            ]);
        }

        [$order, $replayed] = $this->orderService->create(
            $request->user(),
            $request->validated()['items'],
            $idempotencyKey
        );

        return response()->json([
            'success' => true,
            'message' => $replayed
                ? 'Existing order returned.'
                : 'Order created successfully.',
            'data' => new OrderResource($order),
            'meta' => [
                'idempotent_replay' => $replayed,
            ],
        ], $replayed ? 200 : 201);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        abort_unless(
            $order->user_id === $request->user()->id,
            404
        );

        return new OrderResource($order->load('items'));
    }
}
