import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';
import Pagination from '../components/Pagination';
import StatusBadge from '../components/StatusBadge';
import { formatDate, formatPrice } from '../lib/format';

export default function Orders() {
    const [orders, setOrders] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [attempt, setAttempt] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        async function fetchOrders() {
            try {
                const response = await api.get('/orders', {
                    params: { page },
                });

                if (active) {
                    setOrders(response.data.data || []);
                    setLastPage(response.data.meta?.last_page ?? 1);
                }
            } catch (err) {
                if (active) {
                    setError(
                        err.response?.data?.message ||
                        'Unable to load orders.'
                    );
                }
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        }

        fetchOrders();

        return () => {
            active = false;
        };
    }, [page, attempt]);

    const changePage = (nextPage) => {
        setLoading(true);
        setError('');
        setPage(nextPage);
        window.scrollTo({ top: 0 });
    };

    const retry = () => {
        setLoading(true);
        setError('');
        setAttempt((current) => current + 1);
    };

    let content;

    if (loading) {
        content = (
            <div
                role="status"
                aria-label="Loading orders"
                className="mt-8 space-y-3"
            >
                {[1, 2, 3, 4].map((n) => (
                    <div key={n} className="skeleton h-20" />
                ))}
            </div>
        );
    } else if (error) {
        content = (
            <Message
                title="Your orders didn't load"
                action={
                    <button
                        type="button"
                        onClick={retry}
                        className="btn btn-primary"
                    >
                        Try again
                    </button>
                }
            >
                {error}
            </Message>
        );
    } else if (orders.length === 0) {
        content = (
            <Message
                title="No orders yet"
                action={
                    <Link to="/products" className="btn btn-primary">
                        Browse products
                    </Link>
                }
            >
                Orders you place will be listed here.
            </Message>
        );
    } else {
        content = (
            <ul className="panel mt-8 divide-y divide-line overflow-hidden">
                {orders.map((order) => (
                    <li key={order.id}>
                        <Link
                            to={`/orders/${order.id}`}
                            className="grid grid-cols-[1fr_auto] items-center gap-x-5 gap-y-2 px-5 py-4 -outline-offset-4 transition-colors hover:bg-brand-soft/50 sm:grid-cols-[auto_1fr_9rem_8rem]"
                        >
                            <span
                                aria-hidden="true"
                                className="hidden size-11 place-items-center rounded-xl bg-brand-soft font-bold text-brand sm:grid"
                            >
                                {order.items?.[0]?.product_name
                                    .charAt(0)
                                    .toUpperCase()}
                            </span>

                            <div className="min-w-0">
                                <p className="truncate font-semibold">
                                    {order.items
                                        ?.map((item) => item.product_name)
                                        .join(', ')}
                                </p>

                                <p className="mt-0.5 flex flex-wrap gap-x-4 text-sm text-muted">
                                    <span>{order.order_number}</span>
                                    <span className="whitespace-nowrap">
                                        {formatDate(order.created_at)}
                                    </span>
                                </p>
                            </div>

                            <p className="text-right font-bold tabular-nums sm:order-last">
                                {formatPrice(
                                    order.total_amount,
                                    order.currency
                                )}
                            </p>

                            <div>
                                <StatusBadge status={order.status} />
                            </div>
                        </Link>
                    </li>
                ))}
            </ul>
        );
    }

    return (
        <main className="page">
            <PageHeader title="Orders">
                Open an order to see its details.
            </PageHeader>

            {content}

            {!loading && !error && (
                <Pagination
                    page={page}
                    lastPage={lastPage}
                    onChange={changePage}
                />
            )}
        </main>
    );
}
