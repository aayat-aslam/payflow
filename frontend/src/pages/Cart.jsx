import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useCart } from '../context/CartContext';
import { clearCheckoutKey, getCheckoutKey } from '../lib/checkout';
import { formatPrice } from '../lib/format';
import api from '../services/api';
import Alert from '../components/Alert';
import CartRow from '../components/CartRow';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';

// Shared by the heading row and each item so the columns line up.
const COLUMNS = 'gap-x-4 md:grid-cols-[1fr_10.5rem_7.5rem]';

function CartBanner({ children }) {
    return (
        <div className="rings rounded-3xl bg-brand px-6 py-8 text-white sm:px-10 sm:py-12">
            <PageHeader title="Cart" inverted>
                {children}
            </PageHeader>
        </div>
    );
}

export default function Cart() {
    const navigate = useNavigate();

    const {
        items,
        cartCount,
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
                <CartBanner>Your selected plans appear here.</CartBanner>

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
            <CartBanner>Check your items, then place the order.</CartBanner>

            <div className="mt-8 grid items-start gap-6 lg:grid-cols-[1fr_21rem]">
                <div>
                    <div className="panel overflow-hidden shadow-xl shadow-brand-dark/5">
                        {/* Column headings; phones show a stacked layout. */}
                        <div
                            aria-hidden="true"
                            className={`hidden bg-brand px-4 py-3 text-sm font-semibold text-white sm:px-6 md:grid ${COLUMNS}`}
                        >
                            <span>Product</span>
                            <span>Quantity</span>
                            <span className="text-right">Total</span>
                        </div>

                        <ul className="divide-y divide-line">
                            {items.map((item) => (
                                <CartRow
                                    key={item.product_price_id}
                                    item={item}
                                    disabled={loading}
                                    columns={COLUMNS}
                                />
                            ))}
                        </ul>
                    </div>

                    <Link
                        to="/products"
                        className="link mt-5 inline-block text-sm"
                    >
                        Continue shopping
                    </Link>
                </div>

                <section
                    aria-labelledby="summary"
                    className="panel overflow-hidden shadow-xl shadow-brand-dark/5 lg:sticky lg:top-24"
                >
                    <h2
                        id="summary"
                        className="bg-brand px-6 py-3 text-sm font-semibold text-white"
                    >
                        Order summary
                    </h2>

                    <div className="p-6">
                        <dl className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <dt className="text-muted">Items</dt>
                                <dd className="font-semibold tabular-nums">
                                    {cartCount}
                                </dd>
                            </div>

                            <div className="flex justify-between">
                                <dt className="text-muted">Currency</dt>
                                <dd className="font-semibold">
                                    {items[0].currency}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div className="border-t border-line bg-brand-soft/60 p-6">
                        <p className="text-sm font-semibold">Estimated total</p>

                        <p className="mt-1 text-4xl font-bold tracking-tight break-words tabular-nums">
                            {formatPrice(estimatedTotal, items[0].currency)}
                        </p>

                        {error && <Alert className="mt-4">{error}</Alert>}

                        <button
                            type="button"
                            disabled={loading}
                            onClick={checkout}
                            className="btn btn-primary mt-5 min-h-12 w-full"
                        >
                            {loading ? 'Placing order...' : 'Place order'}
                        </button>

                        <p className="mt-3 text-center text-sm text-muted">
                            We confirm the final price when you order.
                        </p>
                    </div>
                </section>
            </div>
        </main>
    );
}
