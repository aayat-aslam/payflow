export default function Pagination({ page, lastPage, onChange }) {
    if (lastPage <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Pagination"
            className="mt-10 flex items-center justify-between gap-4 sm:justify-center"
        >
            <button
                type="button"
                disabled={page <= 1}
                onClick={() => onChange(page - 1)}
                className="btn btn-secondary"
            >
                Previous
            </button>

            <span className="text-sm text-muted tabular-nums">
                Page {page} of {lastPage}
            </span>

            <button
                type="button"
                disabled={page >= lastPage}
                onClick={() => onChange(page + 1)}
                className="btn btn-secondary"
            >
                Next
            </button>
        </nav>
    );
}
