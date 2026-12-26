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
            succeeded: 'Paid',
            partially_refunded: 'Partly refunded',
            refunded: 'Refunded',
        },
    },
];

const COLUMNS = [
    {
        title: 'Invoice',
        render: (invoice) => (
            <TwoLines
                title={invoice.invoice_number}
                detail={invoice.customer.name}
            />
        ),
    },
    {
        title: 'Paid on',
        wide: true,
        render: (invoice) => (
            <span className="whitespace-nowrap">
                {formatDate(invoice.issued_at)}
            </span>
        ),
    },
    {
        title: 'Status',
        badge: true,
        render: (invoice) => <StatusBadge status={invoice.status} />,
    },
    {
        title: 'Total',
        right: true,
        render: (invoice) => (
            <strong>
                {formatPrice(invoice.total_amount, invoice.currency)}
            </strong>
        ),
    },
];

export default function Invoices() {
    return (
        <AdminList
            title="Invoices"
            url="/admin/invoices"
            name="invoices"
            searchLabel="Invoice number or customer"
            filters={FILTERS}
            columns={COLUMNS}
            toLink={(invoice) => `/admin/invoices/${invoice.id}`}
        />
    );
}
