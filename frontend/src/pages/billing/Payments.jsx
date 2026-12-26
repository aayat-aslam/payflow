import BillingList from '../../components/billing/BillingList';
import usePagedList from '../../hooks/usePagedList';
import { formatPaymentMethod } from '../../lib/format';

const toRow = (payment) => ({
    to: `/payments/${payment.id}`,
    title: `Order ${payment.order_number}`,
    detail: payment.payment_reference,
    date: payment.created_at,
    method: formatPaymentMethod(payment),
    status: payment.status,
    amount: payment.amount,
    currency: payment.currency,
});

export default function Payments() {
    const list = usePagedList('/payments', 'Unable to load payments.');

    return (
        <BillingList
            name="payments"
            firstColumn="Payment"
            list={list}
            toRow={toRow}
            empty="Payments you start will be listed here."
        />
    );
}
