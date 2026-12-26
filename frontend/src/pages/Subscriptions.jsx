import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Alert from '../components/Alert';
import ListState from '../components/ListState';
import Message from '../components/Message';
import PageBanner from '../components/PageBanner';
import ProductTile from '../components/ProductTile';
import StatusBadge from '../components/StatusBadge';
import { useCart } from '../context/CartContext';
import usePagedList from '../hooks/usePagedList';
import { formatDate, formatInterval, formatPrice } from '../lib/format';

const DAY = 24 * 60 * 60 * 1000;

function getTiming({ status, started_at: start, ends_at: end }) {
    const now = Date.now();
    const from = new Date(start).getTime();
    const to = new Date(end).getTime();
    const days = Math.ceil((to - now) / DAY);

    return {
        percent: Math.min(100, Math.max(0, ((now - from) / (to - from)) * 100)),
        text:
            status === 'expired'
                ? `Ended ${formatDate(end)}`
                : `${days} ${days === 1 ? 'day' : 'days'} left, until ${formatDate(end)}`,
    };
}

function SubscriptionCard({ subscription }) {
    const navigate = useNavigate();
    const { items, addToCart } = useCart();
    const [error, setError] = useState(null);

    const { price, quantity, status } = subscription;
    const { percent, text } = getTiming(subscription);

    const renew = () => {
        const inCart = items.some((item) => item.product_price_id === price.id);

        const problem = inCart
            ? null
            : addToCart(price, { name: subscription.product_name }, quantity);

        if (problem) {
            setError(problem);
        } else {
            navigate('/cart');
        }
    };

    return (
        <article className="panel flex flex-col p-6 shadow-xl shadow-brand-dark/5">
            <div className="flex items-start gap-4">
                <ProductTile
                    name={subscription.product_name}
                    colorKey={subscription.id}
                />

                <div className="min-w-0 flex-1">
                    <h2 className="text-lg font-semibold break-words">
                        {subscription.product_name}
                    </h2>
                    <p className="text-sm text-muted tabular-nums">
                        {quantity > 1 && `${quantity} × `}
                        {formatPrice(price.amount, price.currency)}{' '}
                        {formatInterval(
                            price.billing_interval,
                            price.interval_count
                        )}
                    </p>
                </div>

                <StatusBadge status={status} />
            </div>

            <p className="mt-6 font-semibold">{text}</p>

            <div
                aria-hidden="true"
                className="mt-3 h-2 overflow-hidden rounded-full bg-line"
            >
                <div
                    className={`h-full rounded-full ${
                        status === 'active' ? 'bg-brand' : 'bg-muted/50'
                    }`}
                    style={{ width: `${percent}%` }}
                />
            </div>

            <p className="mt-2 text-sm text-muted">
                Started {formatDate(subscription.started_at)}
            </p>

            {error && <Alert className="mt-4">{error}</Alert>}

            <div className="mt-6 flex flex-wrap items-center gap-3">
                {subscription.can_renew ? (
                    <button
                        type="button"
                        onClick={renew}
                        aria-label={`Renew ${subscription.product_name}`}
                        className="btn btn-primary"
                    >
                        Renew
                    </button>
                ) : (
                    <p className="text-sm text-muted">
                        This plan is no longer sold.{' '}
                        <Link to="/products" className="link">
                            See current plans
                        </Link>
                    </p>
                )}

                <Link
                    to={`/billing/invoices/${subscription.last_order_id}`}
                    className="btn btn-secondary"
                >
                    Latest invoice
                </Link>
            </div>
        </article>
    );
}

export default function Subscriptions() {
    const list = usePagedList(
        '/subscriptions',
        'Unable to load subscriptions.'
    );

    return (
        <main className="page">
            <PageBanner title="Subscriptions">
                Plans don&apos;t renew by themselves, so you&apos;re never
                charged automatically. Renew early and you keep your remaining
                time.
            </PageBanner>

            <ListState
                name="subscriptions"
                list={list}
                empty={
                    <Message
                        title="No subscriptions yet"
                        action={
                            <Link to="/products" className="btn btn-primary">
                                Browse plans
                            </Link>
                        }
                    >
                        Monthly and yearly plans appear here once they are
                        paid.
                    </Message>
                }
            >
                <div className="mt-8 grid gap-6 md:grid-cols-2">
                    {list.items.map((subscription) => (
                        <SubscriptionCard
                            key={subscription.id}
                            subscription={subscription}
                        />
                    ))}
                </div>
            </ListState>
        </main>
    );
}
