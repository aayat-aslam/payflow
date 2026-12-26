import BillingList from '../../components/billing/BillingList';
import usePagedList from '../../hooks/usePagedList';
import { formatPaymentMethod } from '../../lib/format';

const toRow = (invoice) => ({
    to: `/billing/invoices/${invoice.id}`,
    title: invoice.invoice_number,
    detail: `Order ${invoice.order_number}`,
    date: invoice.issued_at,
    method: formatPaymentMethod(invoice.payment),
    status: invoice.status,
    amount: invoice.total_amount,
    currency: invoice.currency,
});

export default function Invoices() {
    const list = usePagedList('/invoices', 'Unable to load invoices.');

    return (
        <BillingList
            name="invoices"
            firstColumn="Invoice"
            list={list}
            toRow={toRow}
            empty="You get an invoice for every order you pay for."
        />
    );
}
