import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { MAX_QUANTITY, useCart } from '../context/CartContext';
import { clearCheckoutKey, getCheckoutKey } from '../lib/checkout';
import api from '../services/api';

function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

export default function Cart() {
    const navigate = useNavigate();

    const {
        items,
        updateQuantity,
        removeFromCart,
        clearCart,
    } = useCart();

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');

    const total = items.reduce(
        (sum, item) => sum + item.amount * item.quantity,
        0
    );

    const checkout = async () => {
        if (items.length === 0 || loading) {
            return;
        }

        setLoading(true);
        setError('');
        setSuccess('');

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

            setSuccess(
                `Order ${order.order_number} created successfully.`
            );

            navigate(`/orders/${order.id}`, {
                state: { order },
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

    return (
        <main className="mx-auto max-w-5xl px-6 py-10">
            <h1 className="text-3xl font-bold">Shopping Cart</h1>

            {error && (
                <p className="mt-5 rounded-lg bg-red-50 p-4 text-red-700">
                    {error}
                </p>
            )}

            {success && (
                <p className="mt-5 text-green-700">{success}</p>
            )}

            {items.length === 0 ? (
                <div className="mt-10 rounded-xl bg-white p-8 text-center shadow-sm">
                    <p>Your cart is empty.</p>
                    <button
                        onClick={() => navigate('/products')}
                        className="mt-4 rounded-lg bg-blue-600 px-5 py-2 text-white"
                    >
                        Browse products
                    </button>
                </div>
            ) : (
                <>
                    <div className="mt-8 space-y-4">
                        {items.map((item) => (
                            <div
                                key={item.product_price_id}
                                className="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-white p-5"
                            >
                                <div>
                                    <h2 className="font-semibold">
                                        {item.product_name}
                                    </h2>

                                    <p className="text-sm text-slate-500">
                                        {formatPrice(
                                            item.amount,
                                            item.currency
                                        )}
                                    </p>
                                </div>

                                <div className="flex items-center gap-3">
                                    <button
                                        onClick={() =>
                                            updateQuantity(
                                                item.product_price_id,
                                                item.quantity - 1
                                            )
                                        }
                                        className="rounded border px-3 py-1"
                                    >
                                        -
                                    </button>

                                    <span>{item.quantity}</span>

                                    <button
                                        disabled={item.quantity >= MAX_QUANTITY}
                                        onClick={() =>
                                            updateQuantity(
                                                item.product_price_id,
                                                item.quantity + 1
                                            )
                                        }
                                        className="rounded border px-3 py-1 disabled:opacity-50"
                                    >
                                        +
                                    </button>

                                    <button
                                        onClick={() =>
                                            removeFromCart(
                                                item.product_price_id
                                            )
                                        }
                                        className="text-red-600"
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="mt-8 rounded-xl bg-white p-6 shadow-sm">
                        <div className="flex justify-between text-lg font-bold">
                            <span>Estimated total</span>
                            <span>
                                {formatPrice(total, items[0].currency)}
                            </span>
                        </div>

                        <p className="mt-2 text-xs text-slate-500">
                            Final price is verified by the server during checkout.
                        </p>

                        <button
                            disabled={loading}
                            onClick={checkout}
                            className="mt-6 w-full rounded-lg bg-blue-600 p-3 font-semibold text-white disabled:opacity-50"
                        >
                            {loading ? 'Creating order...' : 'Create order'}
                        </button>
                    </div>
                </>
            )}
        </main>
    );
}
