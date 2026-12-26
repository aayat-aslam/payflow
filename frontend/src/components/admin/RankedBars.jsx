import { formatPrice } from '../../lib/format';

/** Names with amounts, compared by bar length. */
export default function RankedBars({ title, items, currency, formatName }) {
    const largest = Math.max(...items.map((item) => item.amount), 1);

    return (
        <section className="panel p-6">
            <h2 className="text-lg font-semibold">{title}</h2>

            {items.length === 0 && (
                <p className="mt-4 text-muted">Nothing sold in this period.</p>
            )}

            <ul className="mt-4 space-y-4">
                {items.map((item) => (
                    <li key={item.name}>
                        <div className="flex justify-between gap-4 text-sm">
                            <span className="min-w-0 truncate">
                                {formatName ? formatName(item.name) : item.name}
                            </span>
                            <span className="font-semibold tabular-nums">
                                {formatPrice(item.amount, currency)}
                            </span>
                        </div>
                        <div
                            aria-hidden="true"
                            className="mt-1.5 h-2 rounded-r bg-brand"
                            style={{
                                width: `${(item.amount / largest) * 100}%`,
                            }}
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}
