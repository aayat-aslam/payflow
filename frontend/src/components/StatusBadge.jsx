const STATUSES = {
    pending_payment: ['Awaiting payment', 'bg-amber-100 text-amber-900'],
    processing: ['Processing', 'bg-brand-soft text-brand-dark'],
    completed: ['Completed', 'bg-emerald-100 text-emerald-900'],
    cancelled: ['Cancelled', 'bg-slate-200 text-slate-700'],
    failed: ['Failed', 'bg-red-100 text-red-800'],
};

export default function StatusBadge({ status }) {
    const [label, tone] = STATUSES[status] ?? [
        status,
        'bg-slate-200 text-slate-700',
    ];

    return (
        <span
            className={`inline-block rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap ${tone}`}
        >
            {label}
        </span>
    );
}
