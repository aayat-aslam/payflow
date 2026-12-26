<?php

namespace App\Services;

use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money received and refunded over time.
 *
 * Amounts in different currencies are never added together. A refund counts on
 * the day it was made, not on the day of the original payment.
 */
class RevenueAnalyticsService
{
    /** Range => [chart step, number of steps]. */
    public const RANGES = [
        '7d' => ['day', 7],
        '30d' => ['day', 30],
        '13w' => ['week', 13],
        '12m' => ['month', 12],
    ];

    public function summarize(string $range, string $timezone): array
    {
        [$step, $count] = self::RANGES[$range];

        $now = CarbonImmutable::now($timezone);
        $start = $now->startOf($step)->sub($step, $count - 1);

        // The same stretch of time directly before this one, up to now, so an
        // unfinished day is not compared with a whole one.
        $previousStart = $start->sub($step, $count);
        $previousEnd = $now->sub($step, $count);

        $received = $this->perStep($this->received($start), 'paid_at', $step, $timezone);
        $refunded = $this->perStep($this->refunded($start), 'processed_at', $step, $timezone);
        $previousReceived = $this->totals($this->received($previousStart, $previousEnd));
        $previousRefunded = $this->totals($this->refunded($previousStart, $previousEnd));

        $counts = $this->received($start)
            ->selectRaw('currency, count(*) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency');

        $steps = collect(range(0, $count - 1))
            ->map(fn (int $index) => $start->add($step, $index)->toDateString());

        return [
            'range' => $range,
            'step' => $step,
            'start' => $start->toDateString(),
            'currencies' => $received->keys()
                ->merge($refunded->keys())
                ->merge($previousReceived->keys())
                ->unique()
                // The currency with the most payments comes first.
                ->sortBy([
                    fn ($a, $b) => ($counts[$b] ?? 0) <=> ($counts[$a] ?? 0),
                    fn ($a, $b) => $a <=> $b,
                ])
                ->values()
                ->map(function (string $currency) use (
                    $received, $refunded, $previousReceived, $previousRefunded, $counts, $steps, $start
                ) {
                    $in = $received->get($currency, collect());
                    $out = $refunded->get($currency, collect());

                    return [
                        'currency' => $currency,
                        'received' => (int) $in->sum(),
                        'refunded' => (int) $out->sum(),
                        'net' => (int) ($in->sum() - $out->sum()),
                        'previous_net' => ($previousReceived[$currency] ?? 0) - ($previousRefunded[$currency] ?? 0),
                        'payments_count' => (int) ($counts[$currency] ?? 0),
                        'series' => $steps->map(fn (string $date) => [
                            'date' => $date,
                            'received' => (int) ($in[$date] ?? 0),
                            'refunded' => (int) ($out[$date] ?? 0),
                        ]),
                        'gateways' => $this->byGateway($currency, $start),
                        'products' => $this->topProducts($currency, $start),
                    ];
                }),
        ];
    }

    private function received(CarbonImmutable $start, ?CarbonImmutable $end = null): Builder
    {
        return Payment::query()
            ->whereIn('status', Payment::PAID_STATUSES)
            ->where('paid_at', '>=', $start->utc())
            ->when($end, fn ($query) => $query->where('paid_at', '<', $end->utc()))
            ->toBase();
    }

    private function refunded(CarbonImmutable $start, ?CarbonImmutable $end = null): Builder
    {
        return Refund::query()
            ->where('status', Refund::STATUS_SUCCEEDED)
            ->where('processed_at', '>=', $start->utc())
            ->when($end, fn ($query) => $query->where('processed_at', '<', $end->utc()))
            ->toBase();
    }

    /**
     * @return Collection<string, int> Currency => total.
     */
    private function totals(Builder $query): Collection
    {
        return $query
            ->selectRaw('currency, sum(amount) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * @return Collection<string, Collection<string, int>> Currency => [date => total].
     */
    private function perStep(Builder $query, string $column, string $step, string $timezone): Collection
    {
        // Times are stored in UTC; days start at midnight in the given timezone.
        return $query
            ->selectRaw(
                "currency, to_char(date_trunc(?, {$column} at time zone 'UTC' at time zone ?), 'YYYY-MM-DD') as step, sum(amount) as total",
                [$step, $timezone]
            )
            ->groupByRaw('1, 2')
            ->get()
            ->groupBy('currency')
            ->map(fn (Collection $rows) => $rows->pluck('total', 'step')->map(fn ($total) => (int) $total));
    }

    private function byGateway(string $currency, CarbonImmutable $start): Collection
    {
        return $this->received($start)
            ->where('currency', $currency)
            ->selectRaw('gateway as name, sum(amount) as amount')
            ->groupBy('gateway')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'amount' => (int) $row->amount]);
    }

    private function topProducts(string $currency, CarbonImmutable $start): Collection
    {
        return OrderItem::query()
            ->toBase()
            ->where('currency', $currency)
            ->whereIn('order_id', $this->received($start)->select('order_id'))
            ->select('product_name as name', DB::raw('sum(total_amount) as amount'))
            ->groupBy('product_name')
            ->orderByDesc('amount')
            ->orderBy('name')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'amount' => (int) $row->amount]);
    }
}
