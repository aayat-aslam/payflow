const TONES = {
    error: 'border-red-200 bg-red-50 text-red-800',
    info: 'border-line bg-brand-soft text-brand-dark',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
};

export default function Alert({ tone = 'error', className = '', children }) {
    return (
        <div
            role={tone === 'error' ? 'alert' : 'status'}
            className={`rounded-xl border px-4 py-3 text-sm ${TONES[tone]} ${className}`}
        >
            {children}
        </div>
    );
}
