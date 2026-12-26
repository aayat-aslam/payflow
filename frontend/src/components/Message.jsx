/** Centered panel for empty, error and not-found states. */
export default function Message({ title, children, action }) {
    return (
        <div className="panel mt-8 px-6 py-14 text-center">
            <h2 className="text-lg font-semibold">{title}</h2>

            {children && (
                <p className="mx-auto mt-2 max-w-md text-muted">{children}</p>
            )}

            {action && <div className="mt-6">{action}</div>}
        </div>
    );
}
