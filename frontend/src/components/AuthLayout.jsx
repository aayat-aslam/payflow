import Logo from './Logo';

/** Decorative sample of the order screen. */
function OrderPreview() {
    return (
        <div
            aria-hidden="true"
            className="w-full max-w-sm rounded-3xl bg-white p-6 text-ink shadow-2xl shadow-brand-dark/40"
        >
            <div className="flex items-center justify-between">
                <span className="text-sm text-muted">Order total</span>
                <span className="rounded-full bg-brand-soft px-3 py-1 text-xs font-semibold text-brand-dark">
                    Order placed
                </span>
            </div>

            <p className="mt-2 text-4xl font-bold tracking-tight tabular-nums">
                ₹1,798.00
            </p>

            <div className="mt-6 space-y-3 text-sm">
                {[
                    ['P', 'Pro Plan', '₹1,299.00'],
                    ['S', 'Priority Support', '₹499.00'],
                ].map(([letter, name, price]) => (
                    <div key={name} className="flex items-center gap-3">
                        <span className="grid size-9 place-items-center rounded-xl bg-brand-soft font-bold text-brand">
                            {letter}
                        </span>
                        <span className="font-semibold">{name}</span>
                        <span className="ml-auto text-muted tabular-nums">
                            {price}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function AuthLayout({ title, intro, children }) {
    return (
        <div className="grid min-h-screen bg-white lg:grid-cols-2 lg:p-4">
            <title>{`${title} | PayFlow`}</title>

            <aside className="rings hidden flex-col justify-between gap-12 rounded-3xl bg-brand p-12 text-white lg:flex">
                <p className="max-w-md text-5xl leading-[1.1] font-bold tracking-tight text-balance">
                    Every plan and order in one place.
                </p>

                <OrderPreview />

                <p className="max-w-sm text-lg text-brand-soft">
                    If your connection drops at checkout, trying again
                    won&apos;t order twice.
                </p>
            </aside>

            <main className="flex items-center justify-center px-5 py-10">
                <div className="w-full max-w-sm">
                    <Logo />

                    <h1 className="mt-10 text-3xl font-bold tracking-tight">
                        {title}
                    </h1>

                    <p className="mt-2 text-muted">{intro}</p>

                    {children}
                </div>
            </main>
        </div>
    );
}
