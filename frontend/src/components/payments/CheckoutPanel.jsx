import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Elements } from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';
import { createPayment, getOpenPayment } from '../../api/paymentApi';
import { getApiError, isPaymentClosed } from '../../utils/paymentHelpers';
import Alert from '../Alert';
import ChoiceButton from './ChoiceButton';
import RazorpayCheckout from './RazorpayCheckout';
import StripeCheckoutForm from './StripeCheckoutForm';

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

/** Starts or continues the payment for an order. */
export default function CheckoutPanel({ order }) {
    const navigate = useNavigate();

    // Reused when the same request is retried, so it can't be charged twice.
    const attempt = useRef(null);

    const [current, setCurrent] = useState(null);
    const [gateway, setGateway] = useState('stripe');
    const [loading, setLoading] = useState(true);
    const [starting, setStarting] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        getOpenPayment(order.id)
            .then((openPayment) => {
                if (active) {
                    setCurrent(openPayment);
                }
            })
            .catch((err) => {
                if (active) {
                    setError(getApiError(err, 'Unable to load the checkout.'));
                }
            })
            .finally(() => {
                if (active) {
                    setLoading(false);
                }
            });

        return () => {
            active = false;
        };
    }, [order.id]);

    const startPayment = async () => {
        setStarting(true);
        setError('');

        if (attempt.current?.gateway !== gateway) {
            attempt.current = { gateway, key: crypto.randomUUID() };
        }

        try {
            const result = await createPayment(
                order.id,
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
                setCurrent(await getOpenPayment(order.id).catch(() => null));
            }
        } finally {
            setStarting(false);
        }
    };

    if (loading) {
        return (
            <div
                role="status"
                aria-label="Loading payment options"
                className="skeleton h-56"
            />
        );
    }

    return (
        <div className="space-y-6">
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
    );
}
