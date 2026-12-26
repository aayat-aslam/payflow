import { useEffect, useState } from 'react';
import api from '../services/api';
import { getApiError } from '../utils/paymentHelpers';

/** Load one page of a list from the API. */
export default function usePagedList(url, errorText) {
    const [items, setItems] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [attempt, setAttempt] = useState(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let active = true;

        api.get(url, { params: { page } })
            .then((response) => {
                if (active) {
                    setItems(response.data.data);
                    setLastPage(response.data.meta?.last_page ?? 1);
                }
            })
            .catch((err) => {
                if (active) {
                    setError(getApiError(err, errorText));
                }
            })
            .finally(() => {
                if (active) {
                    setLoading(false);
                }
            });

        return () => {
            active = false;
        };
    }, [url, page, attempt, errorText]);

    const reload = () => {
        setLoading(true);
        setError('');
    };

    return {
        items,
        page,
        lastPage,
        loading,
        error,
        changePage: (next) => {
            reload();
            setPage(next);
            window.scrollTo({ top: 0 });
        },
        retry: () => {
            reload();
            setAttempt((current) => current + 1);
        },
    };
}
