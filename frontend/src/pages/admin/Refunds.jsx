import AdminList from '../../components/admin/AdminList';
import TwoLines from '../../components/admin/TwoLines';
import StatusBadge from '../../components/StatusBadge';
import { formatDate, formatPrice } from '../../lib/format';

const FILTERS = [
    {
        key: 'status',
        label: 'Status',
        options: {
            '': 'All statuses',
            pending: 'Pending',
            succeeded: 'Refunded',
            failed: 'Failed',
        },
    },
];

const COLUMNS = [
    {
        title: 'Customer',
        render: (refund) => (
            <TwoLines
                title={refund.payment.customer.name}
                detail={refund.payment.order_number}
            />
        ),
    },
    {
        title: 'Date',
        wide: true,
        render: (refund) => (
            <span className="whitespace-nowrap">
                {formatDate(refund.created_at)}
            </span>
        ),
    },
    {
        title: 'Refunded by',
        wide: true,
        render: (refund) => refund.created_by ?? 'Provider dashboard',
    },
    {
        title: 'Status',
        badge: true,
        render: (refund) => (
            <StatusBadge
                status={refund.status}
                label={refund.status === 'succeeded' ? 'Refunded' : null}
            />
        ),
    },
    {
        title: 'Amount',
        right: true,
        render: (refund) => (
            <strong>{formatPrice(refund.amount, refund.currency)}</strong>
        ),
    },
];

export default function Refunds() {
    return (
        <AdminList
            title="Refunds"
            intro="To refund a customer, open their payment and choose Refund."
            url="/admin/refunds"
            name="refunds"
            searchLabel="Customer, order number or payment ID"
            filters={FILTERS}
            columns={COLUMNS}
            toLink={(refund) => `/admin/payments/${refund.payment.id}`}
        />
    );
}
