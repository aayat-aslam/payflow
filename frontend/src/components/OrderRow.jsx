import { Link } from 'react-router-dom';
import { formatDate, formatPrice, formatTime } from '../lib/format';
import ProductTile from './ProductTile';
import StatusBadge from './StatusBadge';

export default function OrderRow({ order, columns }) {
    const items = order.items ?? [];
    const firstName = items[0]?.product_name ?? 'Order';
    const moreProducts = items.length - 1;
    const units = items.reduce((sum, item) => sum + item.quantity, 0);

    return (
        <Link
            to={`/orders/${order.id}`}
            className={`group grid grid-cols-[2.75rem_1fr_auto] items-center gap-y-3 px-4 py-4 -outline-offset-4 transition-colors hover:bg-brand-soft/50 sm:px-6 md:py-5 ${columns}`}
        >
            <ProductTile name={firstName} colorKey={order.id} />

            <div className="min-w-0">
                <p className="flex items-center gap-2 font-semibold">
                    <span className="truncate group-hover:text-brand">
                        {firstName}
                    </span>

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
                <StatusBadge status={order.status} />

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
        </Link>
    );
}
