import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import AdminDetail from '../../components/admin/AdminDetail';
import Details from '../../components/admin/Details';
import RefundDialog from '../../components/admin/RefundDialog';
import Alert from '../../components/Alert';
import PageHeader from '../../components/PageHeader';
import StatusBadge from '../../components/StatusBadge';
import useApi from '../../hooks/useApi';
import {
    formatDateTime,
    formatPaymentMethod,
    formatPrice,
    formatProvider,
} from '../../lib/format';
import api from '../../services/api';
import { getApiError, isPaymentSuccessful } from '../../utils/paymentHelpers';

const RESULTS = {
    succeeded: { tone: 'success', text: 'The refund is complete.' },
    pending: {
        tone: 'info',
        text: 'The refund is pending. Its status updates here once the provider confirms it.',
    },
};

function Refund({ refund }) {
    return (
        <li className="py-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-lg font-bold tabular-nums">
                    {formatPrice(refund.amount, refund.currency)}
                </p>
                <StatusBadge
                    status={refund.status}
                    label={refund.status === 'succeeded' ? 'Refunded' : null}
                />
            </div>
            <p className="mt-1 text-sm text-muted">
                {formatDateTime(refund.created_at)},{' '}
                {refund.created_by
                    ? `by ${refund.created_by}`
                    : 'made in the provider dashboard'}
            </p>
            {refund.reason && (
                <p className="mt-2 break-words">{refund.reason}</p>
            )}
            {refund.failure_message && (
                <p className="mt-2 text-sm break-words text-red-800">
                    {refund.failure_message}
                </p>
            )}
        </li>
    );
}

function Payment({ payment, request }) {
    const [refunding, setRefunding] = useState(false);
    const [checking, setChecking] = useState(false);
    const [notice, setNotice] = useState(null);

    const isOpen = ['initiated', 'pending'].includes(payment.status);
    const canCheck =
        isOpen || payment.refunds.some((item) => item.status === 'pending');

    const check = async () => {
        setChecking(true);
        setNotice(null);

        try {
            const { data } = await api.post(
                `/admin/payments/${payment.id}/sync`,
                null,
                { timeout: 45000 }
            );

            request.setBody(data);
            setNotice({
                tone: 'info',
                text: `Checked with ${formatProvider(payment.gateway)}. The status below is up to date.`,
            });
        } catch (err) {
            setNotice({
                tone: 'error',
                text: getApiError(err, 'Unable to check the payment.'),
            });
        } finally {
            setChecking(false);
        }
    };

    const finishRefund = (refund) => {
        setRefunding(false);
        setNotice(
            RESULTS[refund.status] ?? {
                tone: 'error',
                text: `The refund failed, so no money was sent. ${refund.failure_message}`,
            }
        );
        request.reload();
    };

    return (
        <>
            <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <PageHeader
                        title={formatPrice(payment.amount, payment.currency)}
                    />
                    <div className="mt-3">
                        <StatusBadge status={payment.status} />
                    </div>
                </div>

                <div className="flex flex-wrap gap-3">
                    {canCheck && (
                        <button
                            type="button"
                            disabled={checking}
                            onClick={check}
                            className="btn btn-secondary"
                        >
                            {checking
                                ? 'Checking...'
                                : `Check with ${formatProvider(payment.gateway)}`}
                        </button>
                    )}
                    {payment.refundable_amount > 0 && (
                        <button
                            type="button"
                            onClick={() => setRefunding(true)}
                            className="btn btn-danger"
                        >
                            Refund
                        </button>
                    )}
                </div>
            </div>

            {notice && (
                <Alert tone={notice.tone} className="mt-5">
                    {notice.text}
                </Alert>
            )}

            <section className="panel mt-6 p-6 shadow-xl shadow-brand-dark/5 sm:p-8">
                <h2 className="sr-only">Details</h2>
                <Details
                    entries={[
                        [
                            'Customer',
                            <Link
                                key="customer"
                                to={`/admin/customers/${payment.customer.id}`}
                                className="link"
                            >
                                {payment.customer.name}
                            </Link>,
                        ],
                        [
                            'Order',
                            isPaymentSuccessful(payment) ? (
                                <Link
                                    key="order"
                                    to={`/admin/invoices/${payment.order_id}`}
                                    className="link"
                                >
                                    {payment.order_number}
                                </Link>
                            ) : (
                                payment.order_number
                            ),
                        ],
                        ['Paid with', formatPaymentMethod(payment)],
                        ['Started', formatDateTime(payment.created_at)],
                        [
                            'Paid',
                            payment.paid_at && formatDateTime(payment.paid_at),
                        ],
                        ['Payment reference', payment.payment_reference],
                        [
                            `${formatProvider(payment.gateway)} payment ID`,
                            payment.gateway_payment_id,
                        ],
                        [
                            `${formatProvider(payment.gateway)} order ID`,
                            payment.gateway_order_id !==
                                payment.gateway_payment_id &&
                                payment.gateway_order_id,
                        ],
                        ['Last problem', payment.failure_message],
                    ]}
                />
            </section>

            {isPaymentSuccessful(payment) && (
                <section className="panel mt-6 p-6 sm:p-8">
                    <h2 className="text-lg font-semibold">Refunds</h2>
                    <p className="mt-1 text-muted">
                        {payment.refundable_amount > 0
                            ? `${formatPrice(payment.refundable_amount, payment.currency)} can still be refunded.`
                            : 'Nothing is left to refund.'}
                    </p>

                    {payment.refunds.length > 0 && (
                        <ul className="mt-4 divide-y divide-line border-t border-line">
                            {payment.refunds.map((refund) => (
                                <Refund key={refund.id} refund={refund} />
                            ))}
                        </ul>
                    )}
                </section>
            )}

            {refunding && (
                <RefundDialog
                    payment={payment}
                    // The refund may have started if the dialog is closed
                    // after a connection problem.
                    onClose={() => {
                        setRefunding(false);
                        request.reload();
                    }}
                    onDone={finishRefund}
                />
            )}
        </>
    );
}

export default function PaymentDetails() {
    const { id } = useParams();
    const request = useApi(
        `/admin/payments/${id}`,
        'Unable to load this payment.'
    );

    return (
        <AdminDetail
            name="payment"
            back={{ to: '/admin/payments', label: 'Back to payments' }}
            request={request}
        >
            {(payment) => <Payment payment={payment} request={request} />}
        </AdminDetail>
    );
}
