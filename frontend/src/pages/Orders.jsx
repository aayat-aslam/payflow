import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import Message from '../components/Message';
import OrderRow from '../components/OrderRow';
import PageHeader from '../components/PageHeader';
import Pagination from '../components/Pagination';

// Shared by the heading row and each order so the columns line up.
const COLUMNS = 'gap-x-4 md:grid-cols-[2.75rem_1fr_6.5rem_11.25rem_7.5rem_1.25rem]';

export default function Orders() {
    const [orders, setOrders] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(null);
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
                    setTotal(response.data.meta?.total ?? null);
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

    const updateOrder = (updated) => {
        setOrders((current) =>
            current.map((order) =>
                order.id === updated.id
                    ? { ...order, status: updated.status }
                    : order
            )
        );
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
                    <div key={n} className="skeleton h-24" />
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
            <div className="panel mt-8 overflow-hidden shadow-xl shadow-brand-dark/5">
                {/* Column headings; phones show a stacked layout instead. */}
                <div
                    aria-hidden="true"
                    className={`hidden bg-brand px-4 py-3 text-sm font-semibold text-white sm:px-6 md:grid ${COLUMNS}`}
                >
                    <span className="col-span-2">Order</span>
                    <span>Date</span>
                    <span>Status</span>
                    <span className="text-right">Price</span>
                </div>

                <ul className="divide-y divide-line">
                    {orders.map((order) => (
                        <li key={order.id}>
                            <OrderRow
                                order={order}
                                columns={COLUMNS}
                                onUpdate={updateOrder}
                            />
                        </li>
                    ))}
                </ul>
            </div>
        );
    }

    return (
        <main className="page">
            <div className="rings flex flex-wrap items-end justify-between gap-6 rounded-3xl bg-brand px-6 py-8 text-white sm:px-10 sm:py-12">
                <PageHeader title="Orders" inverted>
                    Open an order to see its details.
                </PageHeader>

                {total > 0 && (
                    <p className="rounded-2xl bg-white px-5 py-3 text-sm text-muted">
                        <span className="mr-2 text-2xl font-bold text-ink tabular-nums">
                            {total}
                        </span>
                        {total === 1 ? 'order placed' : 'orders placed'}
                    </p>
                )}
            </div>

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
