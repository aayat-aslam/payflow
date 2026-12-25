import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { MAX_QUANTITY, useCart } from '../context/CartContext';
import { clearCheckoutKey, getCheckoutKey } from '../lib/checkout';
import { formatInterval, formatPrice } from '../lib/format';
import api from '../services/api';
import Alert from '../components/Alert';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';

const stepClass =
    'size-11 text-lg font-semibold text-brand hover:bg-brand-soft rounded-xl disabled:opacity-40 disabled:hover:bg-transparent';

export default function Cart() {
    const navigate = useNavigate();

    const {
        items,
        updateQuantity,
        removeFromCart,
        clearCart,
        estimatedTotal,
    } = useCart();

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const checkout = async () => {
        if (items.length === 0 || loading) {
            return;
        }

        setLoading(true);
        setError('');

        const orderItems = items.map((item) => ({
            product_price_id: item.product_price_id,
            quantity: item.quantity,
        }));

        try {
            const response = await api.post(
                '/orders',
                { items: orderItems },
                {
                    headers: {
                        'Idempotency-Key': getCheckoutKey(orderItems),
                    },
                }
            );

            const order = response.data.data;

            clearCart();

            clearCheckoutKey();

            navigate(`/orders/${order.id}`, {
                state: { created: true },
            });
        } catch (err) {
            setError(
                err.response?.data?.message ||
                'Checkout failed. Please retry.'
            );
        } finally {
            setLoading(false);
        }
    };

    if (items.length === 0) {
        return (
            <main className="page">
                <PageHeader title="Cart" />

                <Message
                    title="Your cart is empty"
                    action={
                        <Link to="/products" className="btn btn-primary">
                            Browse products
                        </Link>
                    }
                >
                    Add a plan and it will show up here.
                </Message>
            </main>
        );
    }

    return (
        <main className="page">
            <PageHeader title="Cart">
                Check your items, then place the order.
            </PageHeader>

            <div className="mt-8 grid items-start gap-8 lg:grid-cols-[1fr_22rem]">
                <ul className="panel divide-y divide-line">
                    {items.map((item) => (
                        <li
                            key={item.product_price_id}
                            className="flex flex-wrap items-center justify-between gap-4 p-5"
                        >
                            <div className="min-w-0 flex-1 basis-48">
                                <h2 className="font-semibold break-words">
                                    {item.product_name}
                                </h2>

                                <p className="text-sm text-muted tabular-nums">
                                    {formatPrice(item.amount, item.currency)}{' '}
                                    {formatInterval(
                                        item.billing_interval,
                                        item.interval_count
                                    )}
                                </p>
                            </div>

                            <div className="flex items-center gap-4">
                                <div className="flex items-center rounded-xl border border-slate-400">
                                    <button
                                        type="button"
                                        aria-label={`Decrease quantity of ${item.product_name}`}
                                        disabled={
                                            loading || item.quantity <= 1
                                        }
                                        onClick={() =>
                                            updateQuantity(
                                                item.product_price_id,
                                                item.quantity - 1
                                            )
                                        }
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
                                        disabled={
                                            loading ||
                                            item.quantity >= MAX_QUANTITY
                                        }
                                        onClick={() =>
                                            updateQuantity(
                                                item.product_price_id,
                                                item.quantity + 1
                                            )
                                        }
                                        className={stepClass}
                                    >
                                        +
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    aria-label={`Remove ${item.product_name}`}
                                    disabled={loading}
                                    onClick={() =>
                                        removeFromCart(item.product_price_id)
                                    }
                                    className="min-h-11 text-sm font-semibold text-red-700 underline-offset-4 hover:underline disabled:opacity-50"
                                >
                                    Remove
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>

                <div className="lg:sticky lg:top-24">
                    <section
                        className="panel p-6 shadow-xl shadow-brand-dark/5"
                        aria-labelledby="summary"
                    >
                        <h2 id="summary" className="text-lg font-bold">
                            Order summary
                        </h2>

                        <ul className="mt-4 space-y-2 border-t border-line pt-4 text-sm">
                            {items.map((item) => (
                                <li
                                    key={item.product_price_id}
                                    className="flex justify-between gap-4 text-muted"
                                >
                                    <span className="min-w-0 break-words">
                                        {item.quantity} × {item.product_name}
                                    </span>

                                    <span className="tabular-nums">
                                        {formatPrice(
                                            item.amount * item.quantity,
                                            item.currency
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-4 flex items-baseline justify-between gap-4 border-t border-line pt-4 font-bold">
                            <span>Estimated total</span>
                            <span className="text-3xl tracking-tight tabular-nums">
                                {formatPrice(
                                    estimatedTotal,
                                    items[0].currency
                                )}
                            </span>
                        </div>

                        <p className="mt-1 text-sm text-muted">
                            We confirm the final price when you order.
                        </p>

                        {error && <Alert className="mt-4">{error}</Alert>}

                        <button
                            type="button"
                            disabled={loading}
                            onClick={checkout}
                            className="btn btn-primary mt-5 w-full"
                        >
                            {loading ? 'Placing order...' : 'Place order'}
                        </button>
                    </section>
                </div>
            </div>
        </main>
    );
}
