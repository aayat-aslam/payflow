import AdminList from '../../components/admin/AdminList';
import TwoLines from '../../components/admin/TwoLines';
import StatusBadge from '../../components/StatusBadge';
import {
    formatDate,
    formatPaymentMethod,
    formatPrice,
} from '../../lib/format';

const FILTERS = [
    {
        key: 'status',
        label: 'Status',
        options: {
            '': 'All statuses',
            open: 'Pending',
            succeeded: 'Paid',
            partially_refunded: 'Partly refunded',
            refunded: 'Refunded',
            failed: 'Failed',
            cancelled: 'Cancelled',
        },
    },
    {
        key: 'gateway',
        label: 'Provider',
        options: {
            '': 'All providers',
            stripe: 'Stripe',
            razorpay: 'Razorpay',
        },
    },
];

const COLUMNS = [
    {
        title: 'Customer',
        render: (payment) => (
            <TwoLines
                title={payment.customer.name}
                detail={payment.order_number}
            />
        ),
    },
    {
        title: 'Date',
        wide: true,
        render: (payment) => (
            <span className="whitespace-nowrap">
                {formatDate(payment.created_at)}
            </span>
        ),
    },
    {
        title: 'Paid with',
        wide: true,
        render: (payment) => (
            <span className="whitespace-nowrap">
                {formatPaymentMethod(payment)}
            </span>
        ),
    },
    {
        title: 'Status',
        badge: true,
        render: (payment) => <StatusBadge status={payment.status} />,
    },
    {
        title: 'Amount',
        right: true,
        render: (payment) => (
            <strong>{formatPrice(payment.amount, payment.currency)}</strong>
        ),
    },
];

export default function Payments() {
    return (
        <AdminList
            title="Payments"
            url="/admin/payments"
            name="payments"
            searchLabel="Customer, order number or payment ID"
            filters={FILTERS}
            columns={COLUMNS}
            toLink={(payment) => `/admin/payments/${payment.id}`}
        />
    );
}
