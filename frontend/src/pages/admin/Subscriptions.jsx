import AdminList from '../../components/admin/AdminList';
import TwoLines from '../../components/admin/TwoLines';
import StatusBadge from '../../components/StatusBadge';
import { formatDate, formatInterval, formatPrice } from '../../lib/format';

const FILTERS = [
    {
        key: 'status',
        label: 'Status',
        options: { '': 'All statuses', active: 'Active', expired: 'Expired' },
    },
];

const COLUMNS = [
    {
        title: 'Customer',
        render: (item) => (
            <TwoLines
                title={item.customer.name}
                detail={
                    item.quantity > 1
                        ? `${item.quantity} × ${item.product_name}`
                        : item.product_name
                }
            />
        ),
    },
    {
        title: 'Price',
        wide: true,
        render: ({ price }) => (
            <span className="whitespace-nowrap">
                {formatPrice(price.amount, price.currency)}{' '}
                {formatInterval(price.billing_interval, price.interval_count)}
            </span>
        ),
    },
    {
        title: 'Started',
        wide: true,
        render: (item) => (
            <span className="whitespace-nowrap">
                {formatDate(item.started_at)}
            </span>
        ),
    },
    {
        title: 'Status',
        badge: true,
        render: (item) => <StatusBadge status={item.status} />,
    },
    {
        title: 'Ends',
        right: true,
        render: (item) => (
            <span className="whitespace-nowrap">
                {formatDate(item.ends_at)}
            </span>
        ),
    },
];

export default function Subscriptions() {
    return (
        <AdminList
            title="Subscriptions"
            intro="Customers renew plans themselves. To end a plan early, open it and refund the payment in full."
            url="/admin/subscriptions"
            name="subscriptions"
            searchLabel="Customer name or email"
            filters={FILTERS}
            columns={COLUMNS}
            toLink={(item) => `/admin/payments/${item.last_payment_id}`}
        />
    );
}
