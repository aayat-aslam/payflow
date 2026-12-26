import { useState } from 'react';
import { useCart } from '../context/CartContext';
import { formatInterval, formatPrice } from '../lib/format';
import Alert from './Alert';

const TILES = [
    'bg-brand',
    'bg-brand-dark',
    'bg-sky-500',
];

export default function ProductCard({ product }) {
    const { items, addToCart } = useCart();
    const [error, setError] = useState(null);
    const [imageFailed, setImageFailed] = useState(false);

    const quantityInCart = (priceId) =>
        items.find((item) => item.product_price_id === priceId)?.quantity ?? 0;

    return (
        <article className="panel flex flex-col p-2 transition-shadow hover:shadow-xl hover:shadow-brand-dark/10">
            {product.image_url && !imageFailed ? (
                <img
                    src={product.image_url}
                    alt=""
                    loading="lazy"
                    onError={() => setImageFailed(true)}
                    className="h-36 w-full rounded-xl object-cover"
                />
            ) : (
                <div
                    aria-hidden="true"
                    className={`rings flex h-36 items-end rounded-xl p-4 ${
                        TILES[product.id % TILES.length]
                    }`}
                >
                    <span className="grid size-14 place-items-center rounded-2xl bg-white text-2xl font-bold text-brand-dark">
                        {product.name.charAt(0).toUpperCase()}
                    </span>
                </div>
            )}

            <div className="flex flex-1 flex-col p-4">
                <h2 className="text-lg font-semibold break-words">
                    {product.name}
                </h2>

                {product.description && (
                    <p className="mt-1 text-sm text-muted">
                        {product.description}
                    </p>
                )}

                <ul className="mt-auto pt-5">
                    {product.prices?.map((price) => {
                        const inCart = quantityInCart(price.id);

                        return (
                            <li
                                key={price.id}
                                className="flex items-center justify-between gap-3 border-t border-line py-3 last:pb-0"
                            >
                                <div>
                                    <p className="text-xl font-bold tracking-tight tabular-nums">
                                        {formatPrice(
                                            price.amount,
                                            price.currency
                                        )}
                                    </p>

                                    <p className="text-sm text-muted">
                                        {formatInterval(
                                            price.billing_interval,
                                            price.interval_count
                                        )}
                                    </p>
                                </div>

                                <div className="text-right">
                                    <button
                                        type="button"
                                        aria-label={`Add ${product.name}, ${formatInterval(price.billing_interval, price.interval_count)}, to cart`}
                                        onClick={() =>
                                            setError(addToCart(price, product))
                                        }
                                        className="btn btn-primary"
                                    >
                                        Add to cart
                                    </button>

                                    <p
                                        aria-live="polite"
                                        className={
                                            inCart
                                                ? 'mt-1 text-xs font-semibold text-brand'
                                                : 'sr-only'
                                        }
                                    >
                                        {inCart ? `${inCart} in cart` : ''}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ul>

                {error && <Alert className="mt-4">{error}</Alert>}
            </div>
        </article>
    );
}
