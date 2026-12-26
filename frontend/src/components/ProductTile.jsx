const COLORS = ['bg-brand', 'bg-brand-dark', 'bg-sky-600'];

/** Small colored square with the product's first letter. */
export default function ProductTile({ name, colorKey }) {
    return (
        <span
            aria-hidden="true"
            className={`grid size-11 shrink-0 place-items-center rounded-xl text-lg font-bold text-white ${
                COLORS[colorKey % COLORS.length]
            }`}
        >
            {name.charAt(0).toUpperCase()}
        </span>
    );
}
