import { useEffect, useState } from 'react';
import api from '../services/api';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';
import Pagination from '../components/Pagination';
import ProductCard from '../components/ProductCard';

export default function Products() {
    const [products, setProducts] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [attempt, setAttempt] = useState(0);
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
    }, [page, attempt]);

    const changePage = (nextPage) => {
        setLoading(true);
        setError('');
        setPage(nextPage);
        window.scrollTo({ top: 0 });
    };

    const retry = () => {
        setLoading(true);
        setError('');
        setAttempt((current) => current + 1);
    };

    let content;

    if (loading) {
        content = (
            <div
                role="status"
                aria-label="Loading products"
                className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3"
            >
                {[1, 2, 3, 4, 5, 6].map((n) => (
                    <div key={n} className="skeleton h-80" />
                ))}
            </div>
        );
    } else if (error) {
        content = (
            <Message
                title="Products didn't load"
                action={
                    <button
                        type="button"
                        onClick={retry}
                        className="btn btn-primary"
                    >
                        Try again
                    </button>
                }
            >
                {error}
            </Message>
        );
    } else if (products.length === 0) {
        content = (
            <Message title="No products yet">
                New products will appear here as soon as they&apos;re added.
            </Message>
        );
    } else {
        content = (
            <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                {products.map((product) => (
                    <ProductCard key={product.id} product={product} />
                ))}
            </div>
        );
    }

    return (
        <main className="page">
            <div className="rings rounded-3xl bg-brand px-6 py-10 text-white sm:px-10 sm:py-14">
                <PageHeader title="Products" inverted>
                    Choose a plan and add it to your cart.
                </PageHeader>
            </div>

            {content}

            {!loading && !error && (
                <Pagination
                    page={page}
                    lastPage={lastPage}
                    onChange={changePage}
                />
            )}
        </main>
    );
}
