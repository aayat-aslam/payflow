const STATUSES = {
    pending_payment: ['Awaiting payment', 'bg-amber-100 text-amber-900'],
    processing: ['Processing', 'bg-brand-soft text-brand-dark'],
    completed: ['Completed', 'bg-emerald-100 text-emerald-900'],
    cancelled: ['Cancelled', 'bg-slate-200 text-slate-700'],
    active: ['Active', 'bg-emerald-100 text-emerald-900'],
    expired: ['Expired', 'bg-slate-200 text-slate-700'],
    initiated: ['Pending', 'bg-amber-100 text-amber-900'],
    pending: ['Pending', 'bg-amber-100 text-amber-900'],
    succeeded: ['Paid', 'bg-emerald-100 text-emerald-900'],
    partially_refunded: ['Partly refunded', 'bg-brand-soft text-brand-dark'],
    refunded: ['Refunded', 'bg-slate-200 text-slate-700'],
    blocked: ['Blocked', 'bg-red-100 text-red-800'],
    failed: ['Failed', 'bg-red-100 text-red-800'],
};

export default function StatusBadge({ status, label: customLabel }) {
    const [label, tone] = STATUSES[status] ?? [
        status,
        'bg-slate-200 text-slate-700',
    ];

    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold whitespace-nowrap ${tone}`}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {customLabel ?? label}
        </span>
    );
}
