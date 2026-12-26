import { Link, useSearchParams } from 'react-router-dom';
import RankedBars from '../../components/admin/RankedBars';
import RevenueChart from '../../components/admin/RevenueChart';
import Message from '../../components/Message';
import PageHeader from '../../components/PageHeader';
import useApi from '../../hooks/useApi';
import { formatPrice, formatProvider } from '../../lib/format';

const RANGES = {
    '7d': '7 days',
    '30d': '30 days',
    '13w': '13 weeks',
    '12m': '12 months',
};

const TIMEZONE = Intl.DateTimeFormat().resolvedOptions().timeZone;

function getChange({ net, previous_net: previous }, range) {
    if (previous <= 0) {
        return `No revenue in the ${range} before to compare with`;
    }

    const percent = Math.round(((net - previous) / previous) * 100);

    if (percent === 0) {
        return `About the same as the ${range} before`;
    }

    return `${percent > 0 ? 'Up' : 'Down'} ${Math.abs(percent)}% on the ${range} before`;
}

function Figure({ label, value, note }) {
    return (
        <div className="min-w-0">
            <dt className="text-sm text-muted">{label}</dt>
            <dd className="mt-1 text-2xl font-bold tracking-tight">{value}</dd>
            {note && <dd className="mt-0.5 text-sm text-muted">{note}</dd>}
        </div>
    );
}

export default function Revenue() {
    const [params, setParams] = useSearchParams();
    const range = RANGES[params.get('range')] ? params.get('range') : '30d';

    const { body, loading, error, reload } = useApi(
        `/admin/analytics?range=${range}&timezone=${encodeURIComponent(TIMEZONE)}`,
        'Unable to load revenue.'
    );

    const update = (key, value) => {
        const next = new URLSearchParams(params);
        next.set(key, value);
        setParams(next, { replace: true });
    };

    const data = body?.data;
    const current =
        data?.currencies.find(
            (item) => item.currency === params.get('currency')
        ) ?? data?.currencies[0];

    return (
        <main>
            <PageHeader title="Revenue" />

            <div className="mt-6 flex flex-wrap gap-3">
                <div
                    role="group"
                    aria-label="Period"
                    className="flex gap-1 rounded-xl bg-white p-1 ring-1 ring-line"
                >
                    {Object.entries(RANGES).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={range === value}
                            onClick={() => update('range', value)}
                            className={`min-h-9 rounded-lg px-1 text-[13px] font-semibold whitespace-nowrap transition-colors min-[360px]:px-2 sm:px-3 sm:text-sm ${
                                range === value
                                    ? 'bg-brand text-white'
                                    : 'text-muted hover:text-ink'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {data?.currencies.length > 1 && (
                    <select
                        aria-label="Currency"
                        value={current.currency}
                        onChange={(event) =>
                            update('currency', event.target.value)
                        }
                        className="control w-auto"
                    >
                        {data.currencies.map(({ currency }) => (
                            <option key={currency}>{currency}</option>
                        ))}
                    </select>
                )}
            </div>

            {error && (
                <Message
                    title="Revenue didn't load"
                    action={
                        <button
                            type="button"
                            onClick={reload}
                            className="btn btn-primary"
                        >
                            Try again
                        </button>
                    }
                >
                    {error}
                </Message>
            )}

            {!error && !data && (
                <div
                    role="status"
                    aria-label="Loading revenue"
                    className="skeleton mt-6 h-112"
                />
            )}

            {data && (
                <div
                    aria-busy={loading}
                    className={`mt-6 space-y-6 transition-opacity ${loading ? 'opacity-50' : ''}`}
                >
                    {data.pending_refunds_count > 0 && (
                        <p className="rounded-xl bg-amber-100 px-4 py-3 text-sm text-amber-900">
                            {data.pending_refunds_count === 1
                                ? '1 refund is still pending.'
                                : `${data.pending_refunds_count} refunds are still pending.`}{' '}
                            <Link
                                to="/admin/refunds?status=pending"
                                className="font-semibold underline underline-offset-4"
                            >
                                View pending refunds
                            </Link>
                        </p>
                    )}

                    {current ? (
                        <>
                            <section className="panel p-6 shadow-xl shadow-brand-dark/5 sm:p-8">
                                <h2 className="text-sm text-muted">
                                    Net revenue in {current.currency}, last{' '}
                                    {RANGES[data.range]}
                                </h2>
                                <p className="mt-1 text-4xl font-bold tracking-tight sm:text-5xl">
                                    {formatPrice(
                                        current.net,
                                        current.currency
                                    )}
                                </p>
                                <p className="mt-2 text-muted">
                                    {getChange(current, RANGES[data.range])}
                                </p>

                                <dl className="mt-6 grid gap-6 border-t border-line pt-6 sm:grid-cols-3">
                                    <Figure
                                        label="Received"
                                        value={formatPrice(
                                            current.received,
                                            current.currency
                                        )}
                                    />
                                    <Figure
                                        label="Refunded"
                                        value={formatPrice(
                                            current.refunded,
                                            current.currency
                                        )}
                                    />
                                    <Figure
                                        label="Payments"
                                        value={current.payments_count}
                                    />
                                </dl>
                            </section>

                            <section className="panel p-6 sm:p-8">
                                <RevenueChart
                                    series={current.series}
                                    currency={current.currency}
                                    step={data.step}
                                />
                            </section>

                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <RankedBars
                                    title="Best-selling products"
                                    items={current.products}
                                    currency={current.currency}
                                />
                                <RankedBars
                                    title="Received by provider"
                                    items={current.gateways}
                                    currency={current.currency}
                                    formatName={formatProvider}
                                />
                            </div>
                        </>
                    ) : (
                        <Message title="No payments in this period">
                            Revenue appears here as soon as a customer pays.
                        </Message>
                    )}

                    <section className="panel p-6 sm:p-8">
                        <h2 className="sr-only">Customers</h2>
                        <dl className="grid gap-6 sm:grid-cols-3">
                            <Figure
                                label="Customers"
                                value={data.customers_count}
                            />
                            <Figure
                                label="New customers"
                                value={data.new_customers_count}
                                note={`Last ${RANGES[data.range]}`}
                            />
                            <Figure
                                label="Active subscriptions"
                                value={data.active_subscriptions_count}
                            />
                        </dl>
                    </section>
                </div>
            )}
        </main>
    );
}
