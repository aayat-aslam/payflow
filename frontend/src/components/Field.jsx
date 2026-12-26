import { useId } from 'react';

export default function Field({ label, error, hint, ...inputProps }) {
    const id = useId();
    const note = error || hint;

    return (
        <div>
            <label htmlFor={id} className="mb-1.5 block text-sm font-semibold">
                {label}
            </label>

            <input
                id={id}
                aria-invalid={error ? true : undefined}
                aria-describedby={note ? `${id}-note` : undefined}
                className={`min-h-11 w-full rounded-xl border bg-white px-3.5 text-base ${
                    error ? 'border-red-500' : 'border-slate-400'
                }`}
                {...inputProps}
            />

            {note && (
                <p
                    id={`${id}-note`}
                    className={`mt-1.5 text-sm ${
                        error ? 'text-red-700' : 'text-muted'
                    }`}
                >
                    {note}
                </p>
            )}
        </div>
    );
}
