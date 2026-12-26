/** A list of labels and values. Entries without a value are left out. */
export default function Details({ entries }) {
    return (
        <dl className="grid gap-x-6 gap-y-5 sm:grid-cols-2">
            {entries
                .filter(([, value]) => value)
                .map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-sm text-muted">{label}</dt>
                        <dd className="mt-0.5 font-semibold break-words">
                            {value}
                        </dd>
                    </div>
                ))}
        </dl>
    );
}
