import { useState } from 'react';
import { useCart } from '../context/CartContext';

function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

export default function ProductCard({ product }) {
    const { addToCart } = useCart();
    const [error, setError] = useState(null);

    return (
        <article className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            {product.image_url ? (
                <img
                    src={product.image_url}
                    alt={product.name}
                    className="h-48 w-full object-cover"
                />
            ) : (
                <div className="flex h-48 items-center justify-center bg-slate-100 text-5xl">
                    📦
                </div>
            )}

            <div className="p-5">
                <h2 className="text-xl font-bold text-slate-900">
                    {product.name}
                </h2>

                <p className="mt-2 min-h-12 text-sm text-slate-500">
                    {product.description}
                </p>

                <div className="mt-4 space-y-3">
                    {product.prices?.map((price) => (
                        <div
                            key={price.id}
                            className="flex items-center justify-between gap-3"
                        >
                            <div>
                                <p className="font-semibold">
                                    {formatPrice(
                                        price.amount,
                                        price.currency
                                    )}
                                </p>

                                <p className="text-xs text-slate-500">
                                    {price.billing_interval}
                                </p>
                            </div>

                            <button
                                onClick={() => setError(addToCart(price, product))}
                                className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                            >
                                Add
                            </button>
                        </div>
                    ))}
                </div>

                {error && (
                    <p role="alert" className="mt-3 text-sm text-red-600">
                        {error}
                    </p>
                )}
            </div>
        </article>
    );
}
