import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import api from '../services/api';

function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

export default function OrderDetails() {
    const { id } = useParams();

    const [order, setOrder] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        async function fetchOrder() {
            try {
                const response = await api.get(`/orders/${id}`);

                if (active) {
                    setOrder(response.data.data);
                }
            } catch (err) {
                if (active) {
                    setError(
                        err.response?.data?.message ||
                        'Unable to load this order.'
                    );
                }
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        }

        fetchOrder();

        return () => {
            active = false;
        };
    }, [id]);

    if (loading) {
        return <p className="p-10 text-center">Loading order...</p>;
    }

    if (error || !order) {
        return (
            <p className="p-10 text-center text-red-600">
                {error || 'Order not found.'}
            </p>
        );
    }

    return (
        <main className="mx-auto max-w-4xl px-6 py-10">
            <Link to="/orders" className="text-blue-600">
                ← Back to orders
            </Link>

            <div className="mt-6 rounded-2xl border bg-white p-8">
                <h1 className="text-3xl font-bold">
                    Order details
                </h1>

                <p className="mt-3 text-slate-500">
                    {order.order_number}
                </p>

                <div className="mt-6 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p className="text-sm text-slate-500">
                            Status
                        </p>
                        <p className="font-semibold">
                            {order.status}
                        </p>
                    </div>

                    <div>
                        <p className="text-sm text-slate-500">
                            Created
                        </p>
                        <p className="font-semibold">
                            {new Date(
                                order.created_at
                            ).toLocaleString()}
                        </p>
                    </div>
                </div>

                <h2 className="mt-8 text-xl font-bold">
                    Items
                </h2>

                <div className="mt-4 space-y-4">
                    {order.items?.map((item) => (
                        <div
                            key={item.id}
                            className="flex justify-between gap-4 border-b pb-4"
                        >
                            <div>
                                <p className="font-semibold">
                                    {item.product_name}
                                </p>

                                <p className="text-sm text-slate-500">
                                    Quantity: {item.quantity}
                                </p>
                            </div>

                            <p className="font-semibold">
                                {formatPrice(
                                    item.total_amount,
                                    item.currency
                                )}
                            </p>
                        </div>
                    ))}
                </div>

                <div className="mt-6 space-y-2 border-t pt-5">
                    <div className="flex justify-between">
                        <span>Subtotal</span>
                        <span>
                            {formatPrice(
                                order.subtotal_amount,
                                order.currency
                            )}
                        </span>
                    </div>

                    <div className="flex justify-between">
                        <span>Tax</span>
                        <span>
                            {formatPrice(
                                order.tax_amount,
                                order.currency
                            )}
                        </span>
                    </div>

                    <div className="flex justify-between text-xl font-bold">
                        <span>Total</span>
                        <span>
                            {formatPrice(
                                order.total_amount,
                                order.currency
                            )}
                        </span>
                    </div>
                </div>
            </div>
        </main>
    );
}
