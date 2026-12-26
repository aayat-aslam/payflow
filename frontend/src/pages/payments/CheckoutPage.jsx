import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import CheckoutPanel from '../../components/payments/CheckoutPanel';
import { formatPrice } from '../../lib/format';
import api from '../../services/api';
import { getApiError } from '../../utils/paymentHelpers';

export default function CheckoutPage() {
    const { orderId } = useParams();

    const [order, setOrder] = useState(null);
    const [loading, setLoading] = useState(true);
    const [loadError, setLoadError] = useState('');

    useEffect(() => {
        let active = true;

        async function load() {
            try {
                const response = await api.get(`/orders/${orderId}`);

                if (active) {
                    setOrder(response.data.data);
                }
            } catch (err) {
                if (active) {
                    setLoadError(
                        getApiError(err, 'Unable to load the checkout.')
                    );
                }
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        }

        load();

        return () => {
            active = false;
        };
    }, [orderId]);

    if (loading) {
        return (
            <main className="page">
                <div
                    role="status"
                    aria-label="Loading checkout"
                    className="skeleton mx-auto h-112 max-w-xl"
                />
            </main>
        );
    }

    if (loadError || order.status !== 'pending_payment') {
        return (
            <main className="page">
                <PageHeader title="Checkout" />

                <Message
                    title={
                        loadError
                            ? "The checkout didn't load"
                            : 'Nothing to pay'
                    }
                    action={
                        <Link to="/orders" className="btn btn-primary">
                            Back to orders
                        </Link>
                    }
                >
                    {loadError || 'This order is not awaiting payment.'}
                </Message>
            </main>
        );
    }

    return (
        <main className="page">
            <title>Checkout | PayFlow</title>

            <div className="mx-auto max-w-xl">
                <Link to={`/orders/${order.id}`} className="link text-sm">
                    Back to order
                </Link>

                <div className="panel mt-5 overflow-hidden shadow-xl shadow-brand-dark/5">
                    <header className="rings bg-brand p-6 text-white sm:p-8">
                        <h1 className="text-lg font-semibold">Checkout</h1>

                        <p className="mt-6 text-4xl font-bold tracking-tight tabular-nums sm:text-5xl">
                            {formatPrice(order.total_amount, order.currency)}
                        </p>

                        <p className="mt-3 text-sm">{order.order_number}</p>
                    </header>

                    <div className="p-6 sm:p-8">
                        <CheckoutPanel order={order} />
                    </div>
                </div>
            </div>
        </main>
    );
}
