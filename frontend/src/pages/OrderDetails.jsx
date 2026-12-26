import { useEffect, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import Alert from '../components/Alert';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';
import StatusBadge from '../components/StatusBadge';
import PaymentModal from '../components/payments/PaymentModal';
import { formatDateTime, formatPrice } from '../lib/format';
import { refreshPayment } from '../lib/refreshPayment';
import api from '../services/api';

export default function OrderDetails() {
    const { id } = useParams();
    const location = useLocation();

    const [order, setOrder] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [refreshing, setRefreshing] = useState(false);
    const [notice, setNotice] = useState(null);
    const [paying, setPaying] = useState(false);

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

    const checkPayment = async () => {
        setRefreshing(true);
        setNotice(null);

        const result = await refreshPayment(id);

        if (result.order) {
            setOrder(result.order);
        }

        setNotice(result);
        setRefreshing(false);
    };

    if (loading) {
        return (
            <main className="page">
                <div
                    role="status"
                    aria-label="Loading order"
                    className="skeleton mx-auto h-112 max-w-xl"
                />
            </main>
        );
    }

    if (error || !order) {
        return (
            <main className="page">
                <PageHeader title="Order" />

                <Message
                    title="This order didn't load"
                    action={
                        <Link to="/orders" className="btn btn-primary">
                            Back to orders
                        </Link>
                    }
                >
                    {error || 'Order not found.'}
                </Message>
            </main>
        );
    }

    return (
        <main className="page">
            <title>{`Order ${order.order_number} | PayFlow`}</title>

            <div className="mx-auto max-w-xl">
                <Link to="/orders" className="link text-sm">
                    Back to orders
                </Link>

                {location.state?.created && (
                    <Alert tone="success" className="mt-5">
                        Your order has been placed.
                    </Alert>
                )}

                <article className="panel mt-5 overflow-hidden shadow-xl shadow-brand-dark/5">
                    <header className="rings bg-brand p-6 text-white sm:p-8">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h1 className="text-lg font-semibold">
                                Order details
                            </h1>

                            <StatusBadge status={order.status} />
                        </div>

                        <p className="mt-6 text-4xl font-bold tracking-tight tabular-nums sm:text-5xl">
                            {formatPrice(
                                order.total_amount,
                                order.currency
                            )}
                        </p>

                        <p className="mt-3 flex flex-wrap gap-x-4 text-sm">
                            <span>{order.order_number}</span>
                            <span>{formatDateTime(order.created_at)}</span>
                        </p>
                    </header>

                    <div className="px-6 pb-6 sm:px-8 sm:pb-8">
                        <ul className="pt-2">
                            {order.items?.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex justify-between gap-4 border-b border-line py-4 last:border-0"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words">
                                            {item.product_name}
                                        </p>

                                        <p className="text-sm text-muted tabular-nums">
                                            {item.quantity} ×{' '}
                                            {formatPrice(
                                                item.unit_amount,
                                                item.currency
                                            )}
                                        </p>
                                    </div>

                                    <p className="font-semibold tabular-nums">
                                        {formatPrice(
                                            item.total_amount,
                                            item.currency
                                        )}
                                    </p>
                                </li>
                            ))}
                        </ul>

                        <dl className="space-y-2 border-t border-line pt-5 tabular-nums">
                            <div className="flex justify-between text-muted">
                                <dt>Subtotal</dt>
                                <dd>
                                    {formatPrice(
                                        order.subtotal_amount,
                                        order.currency
                                    )}
                                </dd>
                            </div>

                            <div className="flex justify-between text-muted">
                                <dt>Tax</dt>
                                <dd>
                                    {formatPrice(
                                        order.tax_amount,
                                        order.currency
                                    )}
                                </dd>
                            </div>

                            <div className="flex items-baseline justify-between pt-2 text-xl font-bold">
                                <dt>Total</dt>
                                <dd>
                                    {formatPrice(
                                        order.total_amount,
                                        order.currency
                                    )}
                                </dd>
                            </div>
                        </dl>

                        {notice && (
                            <Alert tone={notice.tone} className="mt-6">
                                {notice.text}
                            </Alert>
                        )}

                        {order.status === 'pending_payment' && (
                            <div className="mt-6 grid gap-3 sm:grid-cols-2">
                                <button
                                    type="button"
                                    onClick={() => setPaying(true)}
                                    className="btn btn-primary min-h-12"
                                >
                                    Pay now
                                </button>

                                <button
                                    type="button"
                                    onClick={checkPayment}
                                    disabled={refreshing}
                                    className="btn btn-secondary min-h-12"
                                >
                                    {refreshing
                                        ? 'Checking payment...'
                                        : 'Refresh payment'}
                                </button>
                            </div>
                        )}
                    </div>
                </article>
            </div>

            {paying && order.status === 'pending_payment' && (
                <PaymentModal
                    order={order}
                    onClose={() => setPaying(false)}
                />
            )}
        </main>
    );
}
