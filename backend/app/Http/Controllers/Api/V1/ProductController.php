<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::query()
            ->where('is_active', true)
            ->with('activePrices')
            ->latest()
            ->paginate(12);

        return ProductResource::collection($products);
    }

    public function show(string $slug)
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with('activePrices')
            ->firstOrFail();

        return new ProductResource($product);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = DB::transaction(function () use ($request) {
            $data = $request->validated();

            $prices = $data['prices'];
            unset($data['prices']);

            $product = Product::create($data);

            foreach ($prices as $price) {
                $product->prices()->create($price);
            }

            // Refresh so database defaults such as is_active are returned.
            return $product->refresh()->load('activePrices');
        });

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => new ProductResource($product),
        ], 201);
    }

    public function update(
        UpdateProductRequest $request,
        Product $product
    ): JsonResponse {
        $this->authorize('update', $product);

        $product = DB::transaction(function () use ($request, $product) {
            $data = $request->validated();

            $prices = $data['prices'] ?? null;
            unset($data['prices']);

            $product->update($data);

            if ($prices !== null) {
                // Keep historical prices intact for existing orders.
                $product->prices()
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                foreach ($prices as $price) {
                    $product->prices()->create($price);
                }
            }

            return $product->load('activePrices');
        });

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => new ProductResource($product),
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        // Soft-deactivate instead of physically deleting historical products.
        $product->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Product deactivated successfully.',
            'data' => null,
        ]);
    }
}
