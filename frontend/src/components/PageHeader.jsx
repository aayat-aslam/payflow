export default function PageHeader({ title, inverted = false, children }) {
    return (
        <header>
            <title>{`${title} | PayFlow`}</title>

            <h1 className="text-3xl font-bold tracking-tight sm:text-5xl">
                {title}
            </h1>

            {children && (
                <p
                    className={`mt-2 ${
                        inverted ? 'text-lg text-white' : 'text-muted'
                    }`}
                >
                    {children}
                </p>
            )}
        </header>
    );
}
