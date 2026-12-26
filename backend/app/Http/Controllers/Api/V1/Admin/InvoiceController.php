<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Payment::PAID_STATUSES)],
        ]);

        // INV-ABC is the invoice of order PF-ABC.
        $search = $input['search'] ?? null;
        $number = preg_replace('/^INV-/i', 'PF-', (string) $search);

        return InvoiceResource::collection(
            Order::query()
                ->whereHas('paidPayment', fn ($query) => $query->when(
                    $input['status'] ?? null,
                    fn ($query, $status) => $query->where('status', $status)
                ))
                ->when($search, fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('order_number', '%'.addcslashes($number, '%_\\').'%')
                    ->orWhereHas('user', fn ($query) => $query->search($search))))
                ->with(['paidPayment', 'user'])
                ->withMin('paidPayment as paid_at', 'paid_at')
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->paginate(20)
        );
    }

    public function show(int $order): InvoiceResource
    {
        return new InvoiceResource(
            Order::query()
                ->whereHas('paidPayment')
                ->with(['paidPayment', 'items', 'user'])
                ->findOrFail($order)
        );
    }
}
