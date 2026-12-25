<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderService
{
    /**
     * Create an order safely using an idempotency key.
     */
    public function create(
        User $user,
        array $items,
        string $idempotencyKey
    ): array {
        $normalizedItems = collect($items)
            // Cast so "1" and 1 produce the same request hash.
            ->map(fn (array $item): array => [
                'product_price_id' => (int) $item['product_price_id'],
                'quantity' => (int) $item['quantity'],
            ])
            ->sortBy('product_price_id')
            ->values()
            ->all();

        $requestHash = hash(
            'sha256',
            json_encode($normalizedItems, JSON_THROW_ON_ERROR)
        );

        // Fast path: return an existing order for a repeated request.
        $existingOrder = $this->findExistingOrder(
            $user,
            $idempotencyKey,
            $requestHash
        );

        if ($existingOrder) {
            return [$existingOrder, true];
        }

        try {
            $order = DB::transaction(function () use (
                $user,
                $normalizedItems,
                $idempotencyKey,
                $requestHash
            ) {
                $subtotal = 0;
                $currency = null;
                $orderItems = [];

                foreach ($normalizedItems as $item) {
                    $price = ProductPrice::query()
                        ->whereKey($item['product_price_id'])
                        ->lockForUpdate()
                        ->first();

                    if (! $price || ! $price->is_active) {
                        throw ValidationException::withMessages([
                            'items' => [
                                'One or more selected prices are unavailable.',
                            ],
                        ]);
                    }

                    $product = Product::query()
                        ->whereKey($price->product_id)
                        ->first();

                    if (! $product || ! $product->is_active) {
                        throw ValidationException::withMessages([
                            'items' => [
                                'One or more selected products are unavailable.',
                            ],
                        ]);
                    }

                    if ($currency !== null && $currency !== $price->currency) {
                        throw ValidationException::withMessages([
                            'items' => [
                                'An order cannot contain multiple currencies.',
                            ],
                        ]);
                    }

                    $currency = $price->currency;

                    $lineTotal = $price->amount * $item['quantity'];

                    $subtotal += $lineTotal;

                    $orderItems[] = [
                        'product_price_id' => $price->id,
                        'product_name' => $product->name,
                        'unit_amount' => $price->amount,
                        'quantity' => $item['quantity'],
                        'total_amount' => $lineTotal,
                        'currency' => $price->currency,
                    ];
                }

                // Tax is zero in this initial implementation.
                // Tax rules will be added in a separate billing module.
                $tax = 0;

                $order = Order::create([
                    'user_id' => $user->id,
                    'order_number' => 'PF-'.Str::upper(
                        Str::random(12)
                    ),
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $requestHash,
                    'status' => Order::STATUS_PENDING_PAYMENT,
                    'subtotal_amount' => $subtotal,
                    'tax_amount' => $tax,
                    'total_amount' => $subtotal + $tax,
                    'currency' => $currency,
                ]);

                $order->items()->createMany($orderItems);

                return $order->load('items');
            }, attempts: 3);

            return [$order, false];

        } catch (QueryException $exception) {
            // A concurrent request may have inserted the same key.
            $existingOrder = $this->findExistingOrder(
                $user,
                $idempotencyKey,
                $requestHash
            );

            if ($existingOrder) {
                return [$existingOrder, true];
            }

            throw $exception;
        }
    }

    private function findExistingOrder(
        User $user,
        string $idempotencyKey,
        string $requestHash
    ): ?Order {
        $order = Order::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->with('items')
            ->first();

        if (! $order) {
            return null;
        }

        if (! hash_equals($order->request_hash ?? '', $requestHash)) {
            throw new ConflictHttpException(
                'This idempotency key was already used with a different request.'
            );
        }

        return $order;
    }
}
