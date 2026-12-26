import AdminList from '../../components/admin/AdminList';
import TwoLines from '../../components/admin/TwoLines';
import StatusBadge from '../../components/StatusBadge';
import { formatDate, formatPrice } from '../../lib/format';

const FILTERS = [
    {
        key: 'status',
        label: 'Status',
        options: { '': 'All customers', active: 'Active', blocked: 'Blocked' },
    },
];

const COLUMNS = [
    {
        title: 'Customer',
        render: (customer) => (
            <TwoLines title={customer.name} detail={customer.email} />
        ),
    },
    {
        title: 'Joined',
        wide: true,
        render: (customer) => (
            <span className="whitespace-nowrap">
                {formatDate(customer.created_at)}
            </span>
        ),
    },
    {
        title: 'Orders',
        wide: true,
        right: true,
        render: (customer) => customer.orders_count,
    },
    {
        title: 'Status',
        badge: true,
        render: (customer) => (
            <StatusBadge status={customer.blocked_at ? 'blocked' : 'active'} />
        ),
    },
    {
        title: 'Spent',
        right: true,
        render: (customer) =>
            customer.spent.length === 0 ? (
                <span className="text-muted">Nothing yet</span>
            ) : (
                customer.spent.map(({ amount, currency }) => (
                    <strong key={currency} className="block">
                        {formatPrice(amount, currency)}
                    </strong>
                ))
            ),
    },
];

export default function Customers() {
    return (
        <AdminList
            title="Customers"
            url="/admin/customers"
            name="customers"
            searchLabel="Name or email"
            filters={FILTERS}
            columns={COLUMNS}
            toLink={(customer) => `/admin/customers/${customer.id}`}
        />
    );
}
