import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import Pagination from '../components/Pagination';

function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

export default function Orders() {
    const [orders, setOrders] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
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
    }, [page]);

    const changePage = (nextPage) => {
        setLoading(true);
        setError('');
        setPage(nextPage);
    };

    if (loading) {
        return <p className="p-10 text-center">Loading orders...</p>;
    }

    return (
        <main className="mx-auto max-w-6xl px-6 py-10">
            <h1 className="text-3xl font-bold">My Orders</h1>

            {error && (
                <p className="mt-5 text-red-600">{error}</p>
            )}

            {orders.length === 0 && !error ? (
                <p className="mt-8 text-slate-500">
                    You have not placed any orders yet.
                </p>
            ) : (
                <div className="mt-8 overflow-x-auto rounded-xl border bg-white">
                    <table className="w-full text-left">
                        <thead className="bg-slate-50">
                        <tr>
                            <th className="p-4">Order</th>
                            <th className="p-4">Amount</th>
                            <th className="p-4">Status</th>
                            <th className="p-4">Date</th>
                            <th className="p-4">Action</th>
                        </tr>
                        </thead>

                        <tbody>
                        {orders.map((order) => (
                            <tr
                                key={order.id}
                                className="border-t"
                            >
                                <td className="p-4 font-medium">
                                    {order.order_number}
                                </td>

                                <td className="p-4">
                                    {formatPrice(
                                        order.total_amount,
                                        order.currency
                                    )}
                                </td>

                                <td className="p-4">
                                        <span className="rounded-full bg-yellow-100 px-3 py-1 text-xs text-yellow-800">
                                            {order.status}
                                        </span>
                                </td>

                                <td className="p-4 text-sm text-slate-500">
                                    {new Date(
                                        order.created_at
                                    ).toLocaleDateString()}
                                </td>

                                <td className="p-4">
                                    <Link
                                        to={`/orders/${order.id}`}
                                        className="text-blue-600"
                                    >
                                        View
                                    </Link>
                                </td>
                            </tr>
                        ))}
                        </tbody>
                    </table>
                </div>
            )}

            <Pagination
                page={page}
                lastPage={lastPage}
                onChange={changePage}
            />
        </main>
    );
}
