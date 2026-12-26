<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $invoices = $this->paidOrders($request)
            ->withMin('paidPayment as paid_at', 'paid_at')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(10);

        return InvoiceResource::collection($invoices);
    }

    public function show(Request $request, int $order): InvoiceResource
    {
        return new InvoiceResource(
            $this->paidOrders($request)
                ->with(['items', 'user'])
                ->findOrFail($order)
        );
    }

    /**
     * @return Builder<Order>
     */
    private function paidOrders(Request $request): Builder
    {
        return Order::query()
            ->where('user_id', $request->user()->id)
            ->whereHas('paidPayment')
            ->with('paidPayment');
    }
}
