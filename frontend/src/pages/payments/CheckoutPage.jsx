import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Elements } from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';
import { createPayment, getOpenPayment } from '../../api/paymentApi';
import Alert from '../../components/Alert';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import ChoiceButton from '../../components/payments/ChoiceButton';
import RazorpayCheckout from '../../components/payments/RazorpayCheckout';
import StripeCheckoutForm from '../../components/payments/StripeCheckoutForm';
import { formatPrice } from '../../lib/format';
import api from '../../services/api';
import { getApiError, isPaymentClosed } from '../../utils/paymentHelpers';

const GATEWAYS = [
    ['stripe', 'Stripe', 'Card'],
    ['razorpay', 'Razorpay', 'UPI or card'],
];

const STRIPE_APPEARANCE = { variables: { colorPrimary: '#1f5bff' } };

// Stripe must be loaded once per key, not on every render.
const stripeByKey = new Map();

function getStripe(publicKey) {
    if (!stripeByKey.has(publicKey)) {
        stripeByKey.set(publicKey, loadStripe(publicKey));
    }

    return stripeByKey.get(publicKey);
}

function PaymentForm({ payment, checkout, onSubmitted }) {
    const ready =
        checkout.public_key &&
        (checkout.gateway === 'stripe'
            ? checkout.client_secret
            : checkout.gateway_order_id);

    // The provider's reply was lost, so the payment may or may not exist.
    if (!ready) {
        return (
            <div className="space-y-4">
                <Alert>
                    We couldn&apos;t confirm this payment with the provider.
                    To avoid charging you twice, a new payment can&apos;t be
                    started yet.
                </Alert>

                <Link
                    to={`/payments/${payment.id}`}
                    className="btn btn-secondary w-full"
                >
                    Check payment status
                </Link>
            </div>
        );
    }

    if (checkout.gateway === 'razorpay') {
        return (
            <RazorpayCheckout
                payment={payment}
                checkout={checkout}
                onSubmitted={onSubmitted}
            />
        );
    }

    return (
        <Elements
            stripe={getStripe(checkout.public_key)}
            options={{
                clientSecret: checkout.client_secret,
                appearance: STRIPE_APPEARANCE,
            }}
        >
            <StripeCheckoutForm payment={payment} onSubmitted={onSubmitted} />
        </Elements>
    );
}

export default function CheckoutPage() {
    const { orderId } = useParams();
    const navigate = useNavigate();

    // Reused when the same request is retried, so it can't be charged twice.
    const attempt = useRef(null);

    const [order, setOrder] = useState(null);
    const [current, setCurrent] = useState(null);
    const [gateway, setGateway] = useState('stripe');
    const [loading, setLoading] = useState(true);
    const [starting, setStarting] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        async function load() {
            try {
                const [orderResponse, openPayment] = await Promise.all([
                    api.get(`/orders/${orderId}`),
                    getOpenPayment(orderId),
                ]);

                if (active) {
                    setOrder(orderResponse.data.data);
                    setCurrent(openPayment);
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

    const startPayment = async () => {
        setStarting(true);
        setError('');

        if (attempt.current?.gateway !== gateway) {
            attempt.current = { gateway, key: crypto.randomUUID() };
        }

        try {
            const result = await createPayment(
                orderId,
                gateway,
                attempt.current.key
            );

            if (isPaymentClosed(result.payment)) {
                attempt.current = null;
                setError('That payment has ended. Please try again.');
            } else {
                setCurrent(result);
            }
        } catch (err) {
            // No payment was made, so the next try needs a new key.
            if (err.response?.data?.code === 'PAYMENT_NOT_CREATED') {
                attempt.current = null;
            }

            setError(
                getApiError(err, 'Unable to start the payment. Please retry.')
            );

            // Show a payment that is already open, for example in another tab.
            if (err.response) {
                setCurrent(await getOpenPayment(orderId).catch(() => null));
            }
        } finally {
            setStarting(false);
        }
    };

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

                    <div className="space-y-6 p-6 sm:p-8">
                        {current ? (
                            <PaymentForm
                                payment={current.payment}
                                checkout={current.checkout}
                                onSubmitted={() =>
                                    navigate(`/payments/${current.payment.id}`)
                                }
                            />
                        ) : (
                            <>
                                <fieldset>
                                    <legend className="font-semibold">
                                        Pay with
                                    </legend>

                                    <div className="mt-3 grid grid-cols-2 gap-3">
                                        {GATEWAYS.map(
                                            ([value, title, detail]) => (
                                                <ChoiceButton
                                                    key={value}
                                                    title={title}
                                                    detail={detail}
                                                    selected={gateway === value}
                                                    disabled={starting}
                                                    onClick={() =>
                                                        setGateway(value)
                                                    }
                                                />
                                            )
                                        )}
                                    </div>

                                    <p className="mt-3 text-sm text-muted">
                                        You can&apos;t switch provider after
                                        you continue.
                                    </p>
                                </fieldset>

                                {error && <Alert>{error}</Alert>}

                                <button
                                    type="button"
                                    onClick={startPayment}
                                    disabled={starting}
                                    className="btn btn-primary min-h-12 w-full"
                                >
                                    {starting
                                        ? 'Starting payment...'
                                        : 'Continue to payment'}
                                </button>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </main>
    );
}
