import { useState } from 'react';
import {
    PaymentElement,
    useElements,
    useStripe,
} from '@stripe/react-stripe-js';
import Alert from '../Alert';

export default function StripeCheckoutForm({ payment, onSubmitted }) {
    const stripe = useStripe();
    const elements = useElements();

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const handleSubmit = async (event) => {
        event.preventDefault();

        if (!stripe || !elements || loading) {
            return;
        }

        setLoading(true);
        setError('');

        try {
            const result = await stripe.confirmPayment({
                elements,
                confirmParams: {
                    return_url: `${window.location.origin}/payments/${payment.id}`,
                },
                redirect: 'if_required',
            });

            // After a decline the customer can try again with the same form.
            if (result.error) {
                setError(
                    result.error.message || 'The payment was not completed.'
                );
                setLoading(false);
                return;
            }

            // The server confirms the result from Stripe's webhook.
            onSubmitted();
        } catch {
            setError('Unable to reach Stripe. Please try again.');
            setLoading(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-5">
            <PaymentElement />

            {error && <Alert>{error}</Alert>}

            <button
                type="submit"
                disabled={!stripe || !elements || loading}
                className="btn btn-primary min-h-12 w-full"
            >
                {loading ? 'Processing...' : 'Pay securely'}
            </button>
        </form>
    );
}
