export default function Pagination({ page, lastPage, onChange }) {
    if (lastPage <= 1) {
        return null;
    }

    const buttonClass =
        'rounded-lg border bg-white px-4 py-2 text-sm disabled:opacity-50';

    return (
        <nav
            aria-label="Pagination"
            className="mt-8 flex items-center justify-center gap-4"
        >
            <button
                type="button"
                disabled={page <= 1}
                onClick={() => onChange(page - 1)}
                className={buttonClass}
            >
                Previous
            </button>

            <span className="text-sm text-slate-600">
                Page {page} of {lastPage}
            </span>

            <button
                type="button"
                disabled={page >= lastPage}
                onClick={() => onChange(page + 1)}
                className={buttonClass}
            >
                Next
            </button>
        </nav>
    );
}
