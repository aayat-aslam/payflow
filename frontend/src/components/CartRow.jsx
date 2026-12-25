import { MAX_QUANTITY, useCart } from '../context/CartContext';
import { formatInterval, formatPrice } from '../lib/format';
import ProductTile from './ProductTile';

const stepClass =
    'size-10 rounded-lg text-lg font-semibold text-brand hover:bg-white hover:shadow-sm disabled:opacity-40 disabled:hover:bg-transparent disabled:hover:shadow-none';

export default function CartRow({ item, disabled, columns }) {
    const { updateQuantity, removeFromCart } = useCart();

    const changeQuantity = (quantity) =>
        updateQuantity(item.product_price_id, quantity);

    return (
        <li
            className={`grid grid-cols-[1fr_auto] items-center gap-y-4 px-4 py-5 sm:px-6 ${columns}`}
        >
            <div className="col-span-2 flex min-w-0 items-center gap-4 md:col-span-1">
                <ProductTile
                    name={item.product_name}
                    colorKey={item.product_price_id}
                />

                <div className="min-w-0">
                    <h2 className="font-semibold break-words">
                        {item.product_name}
                    </h2>

                    <p className="mt-0.5 text-sm text-muted tabular-nums">
                        {formatPrice(item.amount, item.currency)}{' '}
                        {formatInterval(
                            item.billing_interval,
                            item.interval_count
                        )}
                    </p>
                </div>
            </div>

            <div className="flex items-center gap-2">
                <div className="flex items-center rounded-xl bg-canvas p-1 ring-1 ring-line">
                    <button
                        type="button"
                        aria-label={`Decrease quantity of ${item.product_name}`}
                        disabled={disabled || item.quantity <= 1}
                        onClick={() => changeQuantity(item.quantity - 1)}
                        className={stepClass}
                    >
                        −
                    </button>

                    <span
                        aria-live="polite"
                        className="min-w-8 text-center font-semibold tabular-nums"
                    >
                        {item.quantity}
                    </span>

                    <button
                        type="button"
                        aria-label={`Increase quantity of ${item.product_name}`}
                        disabled={disabled || item.quantity >= MAX_QUANTITY}
                        onClick={() => changeQuantity(item.quantity + 1)}
                        className={stepClass}
                    >
                        +
                    </button>
                </div>

                <button
                    type="button"
                    aria-label={`Remove ${item.product_name}`}
                    title="Remove"
                    disabled={disabled}
                    onClick={() => removeFromCart(item.product_price_id)}
                    className="grid size-11 place-items-center rounded-xl text-muted transition-colors hover:bg-red-50 hover:text-red-700 disabled:opacity-50"
                >
                    <svg
                        aria-hidden="true"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        className="size-5"
                    >
                        <path d="M4 7h16M9 7V4h6v3M6.5 7l1 13h9l1-13M10 11v5M14 11v5" />
                    </svg>
                </button>
            </div>

            <p className="text-right text-lg font-bold tracking-tight tabular-nums">
                {formatPrice(item.amount * item.quantity, item.currency)}
            </p>
        </li>
    );
}
