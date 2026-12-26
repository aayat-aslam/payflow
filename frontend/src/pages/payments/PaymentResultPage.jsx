import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { syncPayment } from '../../api/paymentApi';
import Alert from '../../components/Alert';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import usePaymentRealtime from '../../hooks/usePaymentRealtime';
import { formatPrice } from '../../lib/format';
import {
    getApiError,
    isPaymentClosed,
    isPaymentSuccessful,
} from '../../utils/paymentHelpers';

const MAX_POLL_TIME = 180000;

function getContent(payment) {
    if (isPaymentSuccessful(payment)) {
        return ['Payment successful', 'Thank you. Your order is complete.'];
    }

    if (isPaymentClosed(payment)) {
        return [
            'Payment not completed',
            'This payment has ended. You can start a new one.',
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

    // Check at once instead of waiting for the next scheduled check.
    usePaymentRealtime(paymentId, checkAgain);

    useEffect(() => {
        const controller = new AbortController();
        const startedAt = Date.now();
        let timer = null;

        async function poll() {
            let finished = false;

            try {
                const result = await syncPayment(paymentId, controller.signal);

                setPayment(result);
                setError('');

                finished =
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

            if (finished || elapsed >= MAX_POLL_TIME) {
                setPolling(false);
                return;
            }

            // Check less often the longer it takes.
            timer = setTimeout(poll, Math.min(10000, 2500 + elapsed / 20));
        }

        poll();

        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [paymentId, attempt]);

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

    const successful = isPaymentSuccessful(payment);
    const closed = isPaymentClosed(payment);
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
                        <Link
                            to={`/checkout/${payment.order_id}`}
                            className="btn btn-primary min-h-12 w-full"
                        >
                            Try again
                        </Link>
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
