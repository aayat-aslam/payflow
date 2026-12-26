import Message from './Message';

/** Loading, error and empty states of a list; shows children otherwise. */
export default function ListState({ name, list, empty, children }) {
    if (list.loading) {
        return (
            <div
                role="status"
                aria-label={`Loading ${name}`}
                className="mt-8 space-y-3"
            >
                {[1, 2, 3].map((n) => (
                    <div key={n} className="skeleton h-24" />
                ))}
            </div>
        );
    }

    if (list.error) {
        return (
            <Message
                title={`Your ${name} didn't load`}
                action={
                    <button
                        type="button"
                        onClick={list.retry}
                        className="btn btn-primary"
                    >
                        Try again
                    </button>
                }
            >
                {list.error}
            </Message>
        );
    }

    return list.items.length === 0 ? empty : children;
}
