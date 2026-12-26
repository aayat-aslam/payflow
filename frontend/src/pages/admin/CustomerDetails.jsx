import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import AdminDetail from '../../components/admin/AdminDetail';
import Details from '../../components/admin/Details';
import TwoLines from '../../components/admin/TwoLines';
import Alert from '../../components/Alert';
import PageHeader from '../../components/PageHeader';
import StatusBadge from '../../components/StatusBadge';
import useApi from '../../hooks/useApi';
import {
    formatDate,
    formatPaymentMethod,
    formatPrice,
} from '../../lib/format';
import api from '../../services/api';
import { getApiError } from '../../utils/paymentHelpers';

function BlockButton({ customer, onChange }) {
    const [confirming, setConfirming] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const save = async () => {
        setSaving(true);
        setError('');

        try {
            const url = `/admin/customers/${customer.id}/block`;

            await (customer.blocked_at ? api.delete(url) : api.post(url));
            setConfirming(false);
            onChange();
        } catch (err) {
            setError(getApiError(err, 'Unable to change this customer.'));
        } finally {
            setSaving(false);
        }
    };

    if (customer.is_admin) {
        return null;
    }

    return (
        <section className="panel mt-6 p-6 sm:p-8">
            <h2 className="text-lg font-semibold">Account access</h2>
            <p className="mt-1 text-muted">
                {customer.blocked_at
                    ? `Blocked since ${formatDate(customer.blocked_at)}. This customer can't sign in.`
                    : 'Blocking signs the customer out and stops them from signing in. Their orders and payments are kept, and nothing is refunded.'}
            </p>

            {error && <Alert className="mt-4">{error}</Alert>}

            <div className="mt-5 flex flex-wrap gap-3">
                {customer.blocked_at && (
                    <button
                        type="button"
                        disabled={saving}
                        onClick={save}
                        className="btn btn-primary"
                    >
                        {saving ? 'Unblocking...' : 'Unblock customer'}
                    </button>
                )}

                {!customer.blocked_at && !confirming && (
                    <button
                        type="button"
                        onClick={() => setConfirming(true)}
                        className="btn btn-secondary"
                    >
                        Block customer
                    </button>
                )}

                {!customer.blocked_at && confirming && (
                    <>
                        <button
                            type="button"
                            autoFocus
                            disabled={saving}
                            onClick={save}
                            className="btn btn-danger"
                        >
                            {saving ? 'Blocking...' : `Block ${customer.name}`}
                        </button>
                        <button
                            type="button"
                            disabled={saving}
                            onClick={() => setConfirming(false)}
                            className="btn btn-secondary"
                        >
                            Cancel
                        </button>
                    </>
                )}
            </div>
        </section>
    );
}

function Rows({ title, empty, action, items, toLink, render }) {
    return (
        <section className="panel mt-6 overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 p-6 sm:px-8">
                <h2 className="text-lg font-semibold">{title}</h2>
                {items.length > 0 && action}
            </div>

            {items.length === 0 ? (
                <p className="px-6 pb-6 text-muted sm:px-8">{empty}</p>
            ) : (
                <ul className="divide-y divide-line border-t border-line">
                    {items.map((item) => (
                        <li key={item.id}>
                            <Link
                                to={toLink(item)}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 px-6 py-4 text-sm -outline-offset-4 transition-colors hover:bg-brand-soft/50 sm:px-8"
                            >
                                {render(item)}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export default function CustomerDetails() {
    const { id } = useParams();
    const request = useApi(
        `/admin/customers/${id}`,
        'Unable to load this customer.'
    );

    return (
        <AdminDetail
            name="customer"
            back={{ to: '/admin/customers', label: 'Back to customers' }}
            request={request}
        >
            {({ customer, subscriptions, payments }) => (
                <>
                    <div className="mt-4 flex flex-wrap items-center gap-4 break-words">
                        <PageHeader title={customer.name} />
                        <StatusBadge
                            status={customer.blocked_at ? 'blocked' : 'active'}
                        />
                    </div>

                    <section className="panel mt-6 p-6 shadow-xl shadow-brand-dark/5 sm:p-8">
                        <h2 className="sr-only">Details</h2>
                        <Details
                            entries={[
                                ['Email', customer.email],
                                ['Joined', formatDate(customer.created_at)],
                                ['Orders', String(customer.orders_count)],
                                [
                                    'Spent, after refunds',
                                    customer.spent
                                        .map(({ amount, currency }) =>
                                            formatPrice(amount, currency)
                                        )
                                        .join(' and ') || 'Nothing yet',
                                ],
                            ]}
                        />
                    </section>

                    <Rows
                        title="Subscriptions"
                        empty="No monthly or yearly plans."
                        items={subscriptions}
                        toLink={(item) =>
                            `/admin/payments/${item.last_payment_id}`
                        }
                        render={(item) => (
                            <>
                                <span className="min-w-0 flex-1">
                                    <TwoLines
                                        title={item.product_name}
                                        detail={`${item.status === 'active' ? 'Ends' : 'Ended'} ${formatDate(item.ends_at)}`}
                                    />
                                </span>
                                <StatusBadge status={item.status} />
                            </>
                        )}
                    />

                    <Rows
                        title="Latest payments"
                        empty="No payments."
                        action={
                            <Link
                                to={`/admin/payments?search=${encodeURIComponent(customer.email)}`}
                                className="link text-sm"
                            >
                                See all payments
                            </Link>
                        }
                        items={payments}
                        toLink={(payment) => `/admin/payments/${payment.id}`}
                        render={(payment) => (
                            <>
                                <span className="min-w-0 flex-1 basis-40">
                                    <TwoLines
                                        title={payment.order_number}
                                        detail={`${formatDate(payment.created_at)}, ${formatPaymentMethod(payment)}`}
                                    />
                                </span>
                                <StatusBadge status={payment.status} />
                                <strong className="tabular-nums">
                                    {formatPrice(
                                        payment.amount,
                                        payment.currency
                                    )}
                                </strong>
                            </>
                        )}
                    />

                    <BlockButton
                        customer={customer}
                        onChange={request.reload}
                    />
                </>
            )}
        </AdminDetail>
    );
}
