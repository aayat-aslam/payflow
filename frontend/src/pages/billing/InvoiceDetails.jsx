import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import Logo from '../../components/Logo';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import StatusBadge from '../../components/StatusBadge';
import {
    formatDate,
    formatPaymentMethod,
    formatPrice,
} from '../../lib/format';
import api from '../../services/api';

/** Used by customers and, with other URLs, by administrators. */
export default function InvoiceDetails({
    apiPath = '/invoices',
    listPath = '/billing/invoices',
    className = 'page',
}) {
    const { id } = useParams();

    const [invoice, setInvoice] = useState(null);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        api.get(`${apiPath}/${id}`)
            .then((response) => {
                if (active) {
                    setInvoice(response.data.data);
                }
            })
            .catch((err) => {
                if (active) {
                    setError(
                        err.response?.status === 404
                            ? 'There is no invoice for this order. Invoices are created once an order is paid.'
                            : 'Unable to load this invoice.'
                    );
                }
            });

        return () => {
            active = false;
        };
    }, [apiPath, id]);

    if (error) {
        return (
            <main className={className}>
                <PageHeader title="Invoice" />

                <Message
                    title="Invoice not available"
                    action={
                        <Link to={listPath} className="btn btn-primary">
                            Back to invoices
                        </Link>
                    }
                >
                    {error}
                </Message>
            </main>
        );
    }

    if (!invoice) {
        return (
            <main className={className}>
                <div
                    role="status"
                    aria-label="Loading invoice"
                    className="skeleton mx-auto h-112 max-w-3xl"
                />
            </main>
        );
    }

    const price = (amount) => formatPrice(amount, invoice.currency);

    return (
        <main className={`${className} print:p-0`}>
            {/* Browsers use the title as the PDF file name. */}
            <title>{`${invoice.invoice_number} | PayFlow`}</title>

            <div className="mx-auto max-w-3xl">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link to={listPath} className="link text-sm">
                        Back to invoices
                    </Link>

                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="btn btn-primary"
                    >
                        Print or save as PDF
                    </button>
                </div>

                <article className="panel mt-5 p-6 shadow-xl shadow-brand-dark/5 sm:p-10 print:mt-0 print:border-0 print:p-0 print:shadow-none">
                    <header className="flex flex-wrap items-start justify-between gap-6 border-b border-line pb-6">
                        <Logo />

                        <div className="sm:text-right">
                            <h1 className="text-2xl font-bold tracking-tight">
                                Invoice
                            </h1>
                            <p className="mt-1 text-muted">
                                {invoice.invoice_number}
                            </p>
                        </div>
                    </header>

                    <dl className="grid gap-6 py-6 sm:grid-cols-3">
                        <div className="min-w-0">
                            <dt className="text-sm text-muted">Billed to</dt>
                            <dd className="mt-1 font-semibold break-words">
                                {invoice.customer.name}
                            </dd>
                            <dd className="text-sm break-words">
                                {invoice.customer.email}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-sm text-muted">Paid on</dt>
                            <dd className="mt-1 font-semibold">
                                {formatDate(invoice.issued_at)}
                            </dd>
                            <dd className="text-sm">
                                {formatPaymentMethod(invoice.payment)}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-sm text-muted">Order</dt>
                            <dd className="mt-1 mb-1 font-semibold">
                                {invoice.order_number}
                            </dd>
                            <dd>
                                <StatusBadge status={invoice.status} />
                            </dd>
                        </div>
                    </dl>

                    <table className="w-full text-left tabular-nums">
                        <thead className="border-y border-line text-sm text-muted">
                            <tr>
                                <th className="py-3 font-medium">Item</th>
                                <th className="px-3 py-3 text-right font-medium">
                                    Qty
                                </th>
                                <th className="hidden px-3 py-3 text-right font-medium sm:table-cell print:table-cell">
                                    Price
                                </th>
                                <th className="py-3 text-right font-medium">
                                    Amount
                                </th>
                            </tr>
                        </thead>

                        <tbody>
                            {invoice.items.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-b border-line"
                                >
                                    <td className="py-4 font-semibold break-words">
                                        {item.product_name}
                                    </td>
                                    <td className="px-3 py-4 text-right">
                                        {item.quantity}
                                    </td>
                                    <td className="hidden px-3 py-4 text-right sm:table-cell print:table-cell">
                                        {price(item.unit_amount)}
                                    </td>
                                    <td className="py-4 text-right font-semibold">
                                        {price(item.total_amount)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <dl className="mt-6 ml-auto max-w-xs space-y-2 tabular-nums">
                        <div className="flex justify-between text-muted">
                            <dt>Subtotal</dt>
                            <dd>{price(invoice.subtotal_amount)}</dd>
                        </div>
                        <div className="flex justify-between text-muted">
                            <dt>Tax</dt>
                            <dd>{price(invoice.tax_amount)}</dd>
                        </div>
                        <div className="flex items-baseline justify-between border-t border-line pt-3 text-xl font-bold">
                            <dt>Total</dt>
                            <dd>{price(invoice.total_amount)}</dd>
                        </div>
                        {invoice.refunded_amount > 0 && (
                            <div className="flex justify-between text-muted">
                                <dt>Refunded</dt>
                                <dd>-{price(invoice.refunded_amount)}</dd>
                            </div>
                        )}
                    </dl>

                    <p className="mt-8 text-sm break-all text-muted">
                        Payment reference: {invoice.payment.payment_reference}
                    </p>
                </article>
            </div>
        </main>
    );
}
