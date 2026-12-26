import { useEffect, useState } from 'react';
import api from '../services/api';
import { getApiError } from '../utils/paymentHelpers';

/**
 * Load data from the API again whenever the URL changes. The previous data
 * stays available while new data loads.
 */
export default function useApi(url, errorText) {
    const [result, setResult] = useState({ key: null, body: null, error: '' });
    const [attempt, setAttempt] = useState(0);
    const key = `${attempt} ${url}`;

    useEffect(() => {
        let active = true;

        api.get(url)
            .then((response) => {
                if (active) {
                    setResult({ key, body: response.data, error: '' });
                }
            })
            .catch((err) => {
                if (active) {
                    setResult({
                        key,
                        body: null,
                        error:
                            err.response?.status === 404
                                ? 'It doesn\'t exist or was removed.'
                                : getApiError(err, errorText),
                    });
                }
            });

        return () => {
            active = false;
        };
    }, [url, key, errorText]);

    return {
        body: result.body,
        loading: result.key !== key,
        error: result.key === key ? result.error : '',
        reload: () => setAttempt((current) => current + 1),
        setBody: (body) => setResult((current) => ({ ...current, body })),
    };
}
