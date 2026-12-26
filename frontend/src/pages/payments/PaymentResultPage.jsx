import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { syncPayment } from '../../api/paymentApi';
import Alert from '../../components/Alert';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import PaymentRetryButton from '../../components/payments/PaymentRetryButton';
import usePaymentRealtime from '../../hooks/usePaymentRealtime';
import { formatPrice } from '../../lib/format';
import {
    getApiError,
    isPaymentClosed,
    isPaymentSuccessful,
} from '../../utils/paymentHelpers';

const MAX_POLL_TIME = 180000;

function getDelay(elapsed, live) {
    // Without a webhook there is no live update, so the first checks stay
    // frequent even when connected.
    if (live && elapsed > 15000) {
        return 15000;
    }

    // Check less often the longer it takes.
    return Math.min(10000, 2500 + elapsed / 20);
}

function getContent(payment) {
    if (isPaymentSuccessful(payment)) {
        return ['Payment successful', 'Thank you. Your order is complete.'];
    }

    const expired = payment?.checkout_status === 'expired';

    if (isPaymentClosed(payment) && expired) {
        return [
            'Checkout expired',
            'You were not charged. You can start a new payment.',
        ];
    }

    if (isPaymentClosed(payment)) {
        return [
            'Payment not completed',
            'This payment has ended. You can start a new one.',
        ];
    }

    // The provider can't cancel this payment, so it can still be completed.
    if (expired) {
        return [
            'Checkout expired',
            "We haven't received a payment yet. If you already paid, this page will update.",
        ];
    }

    return [
        'Confirming your payment',
        'This usually takes a few seconds. You can leave this page safely.',
    ];
}

export default function PaymentResultPage() {
    const { paymentId } = useParams();

    const [payment, setPayment] = useState(null);
    const [error, setError] = useState('');
    const [polling, setPolling] = useState(true);
    const [attempt, setAttempt] = useState(0);
    const [notFound, setNotFound] = useState(false);

    const checkAgain = useCallback(() => {
        setError('');
        setPolling(true);
        setAttempt((current) => current + 1);
    }, []);

    const successful = isPaymentSuccessful(payment);
    const closed = isPaymentClosed(payment);
    const finished = successful || closed || notFound;

    // Check at once instead of waiting for the next scheduled check.
    const live = usePaymentRealtime(finished ? null : paymentId, checkAgain);

    // Browsers slow down timers in hidden tabs, so check when it is shown.
    useEffect(() => {
        if (finished) {
            return;
        }

        const handleVisibility = () => {
            if (document.visibilityState === 'visible') {
                checkAgain();
            }
        };

        document.addEventListener('visibilitychange', handleVisibility);

        return () =>
            document.removeEventListener('visibilitychange', handleVisibility);
    }, [finished, checkAgain]);

    useEffect(() => {
        const controller = new AbortController();
        const startedAt = Date.now();
        let timer = null;

        async function poll() {
            let done = false;

            try {
                const result = await syncPayment(paymentId, controller.signal);

                setPayment(result);
                setError('');

                done =
                    isPaymentSuccessful(result) || isPaymentClosed(result);
            } catch (err) {
                if (controller.signal.aborted) {
                    return;
                }

                if (err.response?.status === 404) {
                    setNotFound(true);
                    return;
                }

                setError(getApiError(err, 'Unable to check the payment.'));
            }

            const elapsed = Date.now() - startedAt;

            if (done || elapsed >= MAX_POLL_TIME) {
                setPolling(false);
                return;
            }

            timer = setTimeout(poll, getDelay(elapsed, live.current));
        }

        poll();

        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [paymentId, attempt, live]);

    if (notFound) {
        return (
            <main className="page">
                <PageHeader title="Payment" />

                <Message
                    title="Payment not found"
                    action={
                        <Link to="/orders" className="btn btn-primary">
                            Back to orders
                        </Link>
                    }
                >
                    Open the order to see whether it has been paid.
                </Message>
            </main>
        );
    }

    const [title, text] = getContent(payment);

    return (
        <main className="page">
            <title>{`${title} | PayFlow`}</title>

            <div className="panel mx-auto max-w-xl overflow-hidden shadow-xl shadow-brand-dark/5">
                <header
                    role="status"
                    className="rings bg-brand p-6 text-white sm:p-8"
                >
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {title}
                    </h1>

                    <p className="mt-2">{text}</p>
                </header>

                <div className="space-y-5 p-6 sm:p-8">
                    {payment && (
                        <dl className="space-y-3">
                            <div className="flex justify-between gap-4">
                                <dt className="text-muted">Amount</dt>
                                <dd className="font-semibold tabular-nums">
                                    {formatPrice(
                                        payment.amount,
                                        payment.currency
                                    )}
                                </dd>
                            </div>

                            <div className="flex justify-between gap-4">
                                <dt className="text-muted">Reference</dt>
                                <dd className="min-w-0 text-right text-sm font-semibold break-all">
                                    {payment.payment_reference}
                                </dd>
                            </div>
                        </dl>
                    )}

                    {error && <Alert>{error}</Alert>}

                    {payment && !successful && !closed && (
                        <p className="text-sm text-muted">
                            {payment.failure_message &&
                                `An earlier attempt was declined: ${payment.failure_message} `}
                            Haven&apos;t paid yet?{' '}
                            <Link
                                to={`/checkout/${payment.order_id}`}
                                className="link"
                            >
                                Return to checkout
                            </Link>
                        </p>
                    )}

                    {!polling && !successful && !closed && (
                        <button
                            type="button"
                            onClick={checkAgain}
                            className="btn btn-primary min-h-12 w-full"
                        >
                            Check again
                        </button>
                    )}

                    {closed && (
                        <PaymentRetryButton
                            orderId={payment.order_id}
                            gateway={payment.gateway}
                        />
                    )}

                    <Link
                        to={payment ? `/orders/${payment.order_id}` : '/orders'}
                        className={`btn min-h-12 w-full ${
                            successful ? 'btn-primary' : 'btn-secondary'
                        }`}
                    >
                        {payment ? 'View order' : 'Back to orders'}
                    </Link>
                </div>
            </div>
        </main>
    );
}
