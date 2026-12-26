/**
 * A main text with a detail below it. Long details wrap on phones, so order
 * numbers stay readable, and are cut off on larger screens.
 */
export default function TwoLines({ title, detail }) {
    return (
        <>
            <span className="block truncate font-semibold">{title}</span>
            <span className="block wrap-anywhere text-muted sm:truncate">{detail}</span>
        </>
    );
}
