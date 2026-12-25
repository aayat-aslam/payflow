import { useEffect, useState } from 'react';
import api from '../services/api';
import Pagination from '../components/Pagination';
import ProductCard from '../components/ProductCard';

export default function Products() {
    const [products, setProducts] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        async function fetchProducts() {
            try {
                const response = await api.get('/products', {
                    params: { page },
                });

                if (active) {
                    setProducts(response.data.data || []);
                    setLastPage(response.data.meta?.last_page ?? 1);
                }
            } catch (err) {
                if (active) {
                    setError(
                        err.response?.data?.message ||
                        'Unable to load products.'
                    );
                }
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        }

        fetchProducts();

        return () => {
            active = false;
        };
    }, [page]);

    const changePage = (nextPage) => {
        setLoading(true);
        setError('');
        setPage(nextPage);
    };

    if (loading) {
        return <p className="p-10 text-center">Loading products...</p>;
    }

    if (error) {
        return (
            <p className="p-10 text-center text-red-600">
                {error}
            </p>
        );
    }

    return (
        <main className="mx-auto max-w-7xl px-6 py-10">
            <h1 className="text-3xl font-bold text-slate-900">
                Our Products
            </h1>

            <p className="mt-2 text-slate-500">
                Select a product and choose a subscription plan.
            </p>

            {products.length === 0 ? (
                <p className="mt-10 text-slate-500">
                    No products available.
                </p>
            ) : (
                <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {products.map((product) => (
                        <ProductCard
                            key={product.id}
                            product={product}
                        />
                    ))}
                </div>
            )}

            <Pagination
                page={page}
                lastPage={lastPage}
                onChange={changePage}
            />
        </main>
    );
}
