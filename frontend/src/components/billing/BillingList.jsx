import { Link, NavLink } from 'react-router-dom';
import { formatDate, formatPrice } from '../../lib/format';
import ListState from '../ListState';
import Message from '../Message';
import PageBanner from '../PageBanner';
import Pagination from '../Pagination';
import StatusBadge from '../StatusBadge';

const COLUMNS = 'gap-x-4 md:grid-cols-[1fr_7rem_9.5rem_9rem_7.5rem]';

const tabClass = ({ isActive }) =>
    `inline-flex min-h-11 items-center border-b-2 px-1 font-semibold transition-colors ${
        isActive
            ? 'border-brand text-brand'
            : 'border-transparent text-muted hover:text-ink'
    }`;

function Row({ row }) {
    return (
        <Link
            to={row.to}
            className={`group grid grid-cols-[1fr_auto] items-center gap-y-2 px-4 py-4 -outline-offset-4 transition-colors hover:bg-brand-soft/50 sm:px-6 md:py-5 ${COLUMNS}`}
        >
            <div className="min-w-0">
                <p className="truncate font-semibold group-hover:text-brand">
                    {row.title}
                </p>
                <p className="truncate text-sm text-muted">{row.detail}</p>
            </div>

            <p className="text-right text-lg font-bold tracking-tight tabular-nums md:order-last">
                {formatPrice(row.amount, row.currency)}
            </p>

            <p className="text-sm text-muted md:text-ink">
                {formatDate(row.date)}
                <span className="md:hidden">, {row.method}</span>
            </p>

            <p className="hidden text-sm md:block">{row.method}</p>

            <div className="text-right md:text-left">
                <StatusBadge status={row.status} />
            </div>
        </Link>
    );
}

/** Shared page for invoice and payment history. */
export default function BillingList({ name, firstColumn, list, toRow, empty }) {
    return (
        <main className="page">
            <PageBanner title="Billing">
                Your invoices and every payment you made.
            </PageBanner>

            <nav
                aria-label="Billing"
                className="mt-6 flex gap-6 border-b border-line"
            >
                <NavLink to="/billing/invoices" className={tabClass}>
                    Invoices
                </NavLink>
                <NavLink to="/billing/payments" className={tabClass}>
                    Payments
                </NavLink>
            </nav>

            <ListState
                name={name}
                list={list}
                empty={
                    <Message title={`No ${name} yet`}>{empty}</Message>
                }
            >
                <div className="panel mt-8 overflow-hidden shadow-xl shadow-brand-dark/5">
                    <div
                        aria-hidden="true"
                        className={`hidden bg-brand px-6 py-3 text-sm font-semibold text-white md:grid ${COLUMNS}`}
                    >
                        <span>{firstColumn}</span>
                        <span>Date</span>
                        <span>Paid with</span>
                        <span>Status</span>
                        <span className="text-right">Amount</span>
                    </div>

                    <ul className="divide-y divide-line">
                        {list.items.map((item) => (
                            <li key={item.id}>
                                <Row row={toRow(item)} />
                            </li>
                        ))}
                    </ul>
                </div>

                <Pagination
                    page={list.page}
                    lastPage={list.lastPage}
                    onChange={list.changePage}
                />
            </ListState>
        </main>
    );
}
