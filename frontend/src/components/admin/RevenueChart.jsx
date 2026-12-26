import { useState } from 'react';
import { formatAxisPrice, formatPrice } from '../../lib/format';

const HEIGHT = 240;
const COLORS = { received: 'bg-brand', refunded: 'bg-[#d9580f]' };

/** A round step that splits the range into about four parts. */
function getTickStep(range) {
    const rough = range / 4;
    const power = 10 ** Math.floor(Math.log10(rough));

    return [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough);
}

function formatStep(date, step, long = false) {
    // The date has no time, so it must not move to another timezone.
    const text = new Date(`${date}T00:00:00Z`).toLocaleDateString('en-IN', {
        timeZone: 'UTC',
        month: 'short',
        ...(step === 'month' ? {} : { day: 'numeric' }),
        ...(long ? { year: 'numeric' } : {}),
    });

    return long && step === 'week' ? `Week of ${text}` : text;
}

function Bar({ kind, amount, scale, className }) {
    return (
        <span
            className={`mx-auto block w-3/5 max-w-6 min-w-1 ${COLORS[kind]} ${className}`}
            style={{ height: amount ? Math.max(2, amount * scale) : 0 }}
        />
    );
}

/** Money received above the line, refunds below it. */
export default function RevenueChart({ series, currency, step }) {
    const [active, setActive] = useState(null);

    const top = Math.max(...series.map((point) => point.received));
    const bottom = Math.max(...series.map((point) => point.refunded));
    const tick = getTickStep(Math.max(top + bottom, 100));
    const above = Math.max(1, Math.ceil(top / tick));
    const below = Math.ceil(bottom / tick);
    const scale = HEIGHT / ((above + below) * tick);
    const zero = above * tick * scale;

    const ticks = Array.from(
        { length: above + below + 1 },
        (_, index) => (above - index) * tick
    );

    const labelEvery = Math.ceil(series.length / 6);
    const point = series[active];
    const position = (active / (series.length - 1)) * 100;

    return (
        <figure>
            <figcaption className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold">Received and refunded</h2>

                <ul className="flex gap-4 text-sm text-muted">
                    <li className="flex items-center gap-2">
                        <span className={`size-3 rounded-sm ${COLORS.received}`} />
                        Received
                    </li>
                    <li className="flex items-center gap-2">
                        <span className={`size-3 rounded-sm ${COLORS.refunded}`} />
                        Refunded
                    </li>
                </ul>
            </figcaption>

            <div className="mt-6 flex gap-3">
                <div
                    aria-hidden="true"
                    className="relative w-14 shrink-0 text-right text-xs text-muted tabular-nums"
                    style={{ height: HEIGHT }}
                >
                    {ticks.map((value) => (
                        <span
                            key={value}
                            className="absolute right-0 -translate-y-1/2"
                            style={{ top: zero - value * scale }}
                        >
                            {formatAxisPrice(value, currency, ticks[0])}
                        </span>
                    ))}
                </div>

                <div className="relative min-w-0 flex-1">
                    <div className="relative" style={{ height: HEIGHT }}>
                        {ticks.map((value) => (
                            <span
                                key={value}
                                className={`absolute inset-x-0 h-px ${
                                    value === 0 ? 'bg-slate-400' : 'bg-line'
                                }`}
                                style={{ top: zero - value * scale }}
                            />
                        ))}

                        <ul
                            className="absolute inset-0 flex"
                            onPointerLeave={() => setActive(null)}
                        >
                            {series.map((item, index) => (
                                <li key={item.date} className="flex-1">
                                    <button
                                        type="button"
                                        aria-label={`${formatStep(item.date, step, true)}: ${formatPrice(item.received, currency)} received, ${formatPrice(item.refunded, currency)} refunded`}
                                        onPointerEnter={() => setActive(index)}
                                        onFocus={() => setActive(index)}
                                        onBlur={() => setActive(null)}
                                        onClick={() => setActive(index)}
                                        className={`relative block h-full w-full rounded-md ${
                                            active === index
                                                ? 'bg-brand-soft/70'
                                                : ''
                                        }`}
                                    >
                                        <span
                                            className="absolute inset-x-0 flex items-end"
                                            style={{ top: 0, height: zero }}
                                        >
                                            <Bar
                                                kind="received"
                                                amount={item.received}
                                                scale={scale}
                                                className="rounded-t"
                                            />
                                        </span>
                                        <span
                                            className="absolute inset-x-0"
                                            style={{ top: zero + 1 }}
                                        >
                                            <Bar
                                                kind="refunded"
                                                amount={item.refunded}
                                                scale={scale}
                                                className="rounded-b"
                                            />
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>

                        {point && (
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute bottom-full z-1 mb-1 rounded-xl bg-ink px-4 py-3 text-sm whitespace-nowrap text-white shadow-xl"
                                // Slides from the left edge to the right edge
                                // of the chart, so it never leaves the screen.
                                style={{
                                    left: `${position}%`,
                                    transform: `translateX(-${position}%)`,
                                }}
                            >
                                <p className="text-white/80">
                                    {formatStep(point.date, step, true)}
                                </p>
                                {['received', 'refunded'].map((kind) => (
                                    <p
                                        key={kind}
                                        className="mt-1 flex items-center gap-2"
                                    >
                                        <span
                                            className={`h-0.5 w-3 ${COLORS[kind]}`}
                                        />
                                        <strong className="tabular-nums">
                                            {formatPrice(point[kind], currency)}
                                        </strong>
                                        <span className="text-white/80">
                                            {kind}
                                        </span>
                                    </p>
                                ))}
                            </div>
                        )}
                    </div>

                    <div
                        aria-hidden="true"
                        className="mt-2 flex h-5 text-xs text-muted"
                    >
                        {series.map((item, index) => (
                            <span
                                key={item.date}
                                className="relative flex-1"
                            >
                                {index % labelEvery === 0 && (
                                    <span className="absolute left-1/2 -translate-x-1/2 whitespace-nowrap">
                                        {formatStep(item.date, step)}
                                    </span>
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            </div>

            <details className="mt-4 text-sm">
                <summary className="link inline-flex min-h-9 cursor-pointer items-center">
                    Show as table
                </summary>

                <div className="mt-2 max-h-80 overflow-y-auto">
                    <table className="w-full text-left tabular-nums">
                        <thead className="sticky top-0 bg-white text-muted">
                            <tr>
                                <th className="py-2 font-medium">Date</th>
                                <th className="py-2 text-right font-medium">
                                    Received
                                </th>
                                <th className="py-2 text-right font-medium">
                                    Refunded
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {series.map((item) => (
                                <tr key={item.date}>
                                    <td className="py-2">
                                        {formatStep(item.date, step, true)}
                                    </td>
                                    <td className="py-2 text-right">
                                        {formatPrice(item.received, currency)}
                                    </td>
                                    <td className="py-2 text-right">
                                        {formatPrice(item.refunded, currency)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}
