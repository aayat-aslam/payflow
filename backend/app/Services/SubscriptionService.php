<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductPrice;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;

/**
 * Works out subscriptions from the recurring plans that customers paid for.
 *
 * Plans are not charged automatically. Buying the same plan again before it
 * ends adds the new period to the end of the current one.
 */
class SubscriptionService
{
    /**
     * @return Collection<int, array<string, mixed>> Active first, then most recently ended.
     */
    public function forUser(User $user): Collection
    {
        return $this->find(fn ($query) => $query->where('user_id', $user->id));
    }

    /**
     * Every customer's subscriptions, optionally only of customers whose name
     * or email contains the search text.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function all(?string $search = null): Collection
    {
        return $this->find(fn ($query) => $query->when(
            $search,
            fn ($query) => $query->whereHas('user', fn ($query) => $query->search($search))
        ));
    }

    /**
     * @param  Closure  $orders  Limits which orders are used.
     */
    private function find(Closure $orders): Collection
    {
        return OrderItem::query()
            ->whereHas('productPrice', fn ($query) => $query->where('billing_interval', '!=', 'one_time'))
            ->whereHas('order', fn ($query) => $query
                ->tap($orders)
                ->whereHas('paidPayment', fn ($query) => $query->where('status', '!=', Payment::STATUS_REFUNDED)))
            ->with(['order.paidPayment', 'order.user', 'productPrice.product'])
            ->get()
            ->groupBy(fn (OrderItem $item) => "{$item->order->user_id}-{$item->product_price_id}")
            ->map(fn (Collection $items) => $this->summarize($items))
            ->sortBy([
                ['is_active', 'desc'],
                ['ends_at', 'desc'],
            ])
            ->values();
    }

    /**
     * @param  Collection<int, OrderItem>  $items  Every purchase of one plan by one customer.
     */
    private function summarize(Collection $items): array
    {
        $price = $items->first()->productPrice;
        $current = null;

        foreach ($items->sortBy(fn (OrderItem $item) => $item->order->paidPayment->paid_at) as $item) {
            $paidAt = $item->order->paidPayment->paid_at;
            $renewed = $current && $current['ends_at']->greaterThan($paidAt);

            $current = [
                'started_at' => $renewed ? $current['started_at'] : $paidAt,
                'ends_at' => $this->addInterval($renewed ? $current['ends_at'] : $paidAt, $price),
                'item' => $item,
            ];
        }

        return [
            'id' => $price->id,
            'product_name' => $current['item']->product_name,
            'quantity' => $current['item']->quantity,
            'is_active' => $current['ends_at']->isFuture(),
            'started_at' => $current['started_at'],
            'ends_at' => $current['ends_at'],
            'user' => $current['item']->order->user,
            'last_payment_id' => $current['item']->order->paidPayment->id,
            'last_order_id' => $current['item']->order_id,
            'price' => $price,
            'can_renew' => $price->is_active && $price->product->is_active,
        ];
    }

    private function addInterval(CarbonInterface $date, ProductPrice $price): CarbonInterface
    {
        // Without overflow, 31 January plus one month is the end of February.
        return $price->billing_interval === 'yearly'
            ? $date->copy()->addYearsNoOverflow($price->interval_count)
            : $date->copy()->addMonthsNoOverflow($price->interval_count);
    }
}
