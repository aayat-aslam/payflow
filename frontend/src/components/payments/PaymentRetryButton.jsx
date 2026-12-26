import { useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { retryPayment } from '../../api/paymentApi';
import { getApiError } from '../../utils/paymentHelpers';
import Alert from '../Alert';

export default function PaymentRetryButton({ orderId, gateway }) {
    const navigate = useNavigate();

    // Kept if the reply is lost, so clicking again can't start a second payment.
    const key = useRef(null);

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const handleRetry = async () => {
        setLoading(true);
        setError('');

        key.current ??= crypto.randomUUID();

        try {
            await retryPayment(orderId, gateway, key.current);

            // Checkout continues the payment that was just started.
            navigate(`/checkout/${orderId}`);
        } catch (err) {
            // No payment was made, so the next try needs a new key.
            if (err.response?.data?.code === 'PAYMENT_NOT_CREATED') {
                key.current = null;
            }

            setError(getApiError(err, 'Unable to retry the payment.'));
            setLoading(false);
        }
    };

    return (
        <div className="space-y-4">
            {error && <Alert>{error}</Alert>}

            <button
                type="button"
                onClick={handleRetry}
                disabled={loading}
                className="btn btn-primary min-h-12 w-full"
            >
                {loading ? 'Starting payment...' : 'Retry payment'}
            </button>
        </div>
    );
}
