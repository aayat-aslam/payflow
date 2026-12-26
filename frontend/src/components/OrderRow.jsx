import { useState } from 'react';
import { Link } from 'react-router-dom';
import { formatDate, formatPrice, formatTime } from '../lib/format';
import { refreshPayment } from '../lib/refreshPayment';
import Alert from './Alert';
import ProductTile from './ProductTile';
import StatusBadge from './StatusBadge';

export default function OrderRow({ order, columns, onUpdate }) {
    const [refreshing, setRefreshing] = useState(false);
    const [notice, setNotice] = useState(null);

    const items = order.items ?? [];
    const firstName = items[0]?.product_name ?? 'Order';
    const moreProducts = items.length - 1;
    const units = items.reduce((sum, item) => sum + item.quantity, 0);

    const checkPayment = async () => {
        setRefreshing(true);
        setNotice(null);

        const result = await refreshPayment(order.id);

        if (result.order) {
            onUpdate(result.order);
        }

        setNotice(result);
        setRefreshing(false);
    };

    return (
        <div
            className={`group relative grid grid-cols-[2.75rem_1fr_auto] items-center gap-y-3 px-4 py-4 transition-colors hover:bg-brand-soft/50 sm:px-6 md:py-5 ${columns}`}
        >
            <ProductTile name={firstName} colorKey={order.id} />

            <div className="min-w-0">
                <p className="flex items-center gap-2 font-semibold">
                    {/* Stretched over the row, so the whole row opens the order. */}
                    <Link
                        to={`/orders/${order.id}`}
                        className="truncate group-hover:text-brand after:absolute after:inset-0"
                    >
                        {firstName}
                    </Link>

                    {moreProducts > 0 && (
                        <span className="hidden shrink-0 rounded-full bg-canvas px-2 py-0.5 text-xs text-muted ring-1 ring-line lg:inline">
                            +{moreProducts} more
                        </span>
                    )}
                </p>

                <p className="mt-0.5 truncate text-sm text-muted">
                    {order.order_number}
                </p>
            </div>

            <div className="hidden text-sm md:block">
                <p className="font-medium">{formatDate(order.created_at)}</p>
                <p className="mt-0.5 text-muted">
                    {formatTime(order.created_at)}
                </p>
            </div>

            <div className="col-span-3 flex items-center justify-between border-t border-line pt-3 max-md:order-last md:col-span-1 md:border-0 md:pt-0">
                <div className="flex items-center gap-1">
                    <StatusBadge status={order.status} />

                    {order.status === 'pending_payment' && (
                        <button
                            type="button"
                            onClick={checkPayment}
                            disabled={refreshing}
                            aria-label={`Refresh payment for order ${order.order_number}`}
                            className="group/refresh relative z-10 grid size-9 shrink-0 place-items-center rounded-full text-brand transition-colors hover:bg-brand-soft disabled:opacity-60"
                        >
                            <svg
                                aria-hidden="true"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                className={`size-4.5 ${
                                    refreshing ? 'animate-spin' : ''
                                }`}
                            >
                                <path d="M20 11a8 8 0 0 0-14.3-4L3 9.5" />
                                <path d="M3 4v5.5h5.5" />
                                <path d="M4 13a8 8 0 0 0 14.3 4l2.7-2.5" />
                                <path d="M21 20v-5.5h-5.5" />
                            </svg>

                            {/* Above the icon: the panel clips anything below its last row. */}
                            <span
                                aria-hidden="true"
                                className="pointer-events-none absolute bottom-full left-1/2 mb-2 -translate-x-1/2 translate-y-1 rounded-xl bg-ink px-3.5 py-2.5 text-left whitespace-nowrap text-white opacity-0 shadow-lg shadow-brand-dark/25 transition duration-150 group-hover/refresh:translate-y-0 group-hover/refresh:opacity-100 group-focus-visible/refresh:translate-y-0 group-focus-visible/refresh:opacity-100 motion-reduce:transition-none"
                            >
                                <span className="block text-sm font-semibold">
                                    {refreshing
                                        ? 'Checking payment...'
                                        : 'Refresh payment'}
                                </span>

                                <span className="block text-xs text-white/75">
                                    Already paid? Update this order.
                                </span>

                                <span className="absolute top-full left-1/2 -mt-1.5 size-3 -translate-x-1/2 rotate-45 rounded-xs bg-ink" />
                            </span>
                        </button>
                    )}
                </div>

                <span className="text-sm text-muted md:hidden">
                    {formatDate(order.created_at)}
                </span>
            </div>

            <div className="text-right">
                <p className="text-lg font-bold tracking-tight tabular-nums">
                    {formatPrice(order.total_amount, order.currency)}
                </p>

                <p className="text-sm text-muted">
                    {units} {units === 1 ? 'item' : 'items'}
                </p>
            </div>

            <svg
                aria-hidden="true"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
                className="hidden size-5 text-muted transition-transform group-hover:text-brand motion-safe:group-hover:translate-x-1 md:block"
            >
                <path d="m9 6 6 6-6 6" />
            </svg>

            {notice && (
                <Alert
                    tone={notice.tone}
                    className="relative z-10 col-span-full max-md:order-last"
                >
                    {notice.text}
                </Alert>
            )}
        </div>
    );
}
