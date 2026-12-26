export default function ChoiceButton({
    title,
    detail,
    selected,
    disabled,
    onClick,
}) {
    return (
        <button
            type="button"
            aria-pressed={selected}
            disabled={disabled}
            onClick={onClick}
            className={`rounded-xl border p-4 text-left transition-colors disabled:opacity-50 ${
                selected
                    ? 'border-brand bg-brand-soft'
                    : 'border-line hover:border-brand'
            }`}
        >
            <span className="block font-semibold">{title}</span>

            {detail && (
                <span className="text-sm text-muted">{detail}</span>
            )}
        </button>
    );
}
