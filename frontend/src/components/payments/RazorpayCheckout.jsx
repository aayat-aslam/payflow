import { useState } from 'react';
import { Link } from 'react-router-dom';
import Alert from '../Alert';
import ChoiceButton from './ChoiceButton';

const SCRIPT_URL = 'https://checkout.razorpay.com/v1/checkout.js';

const METHODS = [
    ['upi', 'UPI'],
    ['card', 'Card'],
];

function loadRazorpay() {
    return new Promise((resolve, reject) => {
        if (window.Razorpay) {
            resolve();
            return;
        }

        const script = document.createElement('script');

        script.src = SCRIPT_URL;
        script.async = true;
        script.onload = resolve;
        script.onerror = () => {
            script.remove();
            reject(new Error('Razorpay script failed to load'));
        };

        document.body.appendChild(script);
    });
}

export default function RazorpayCheckout({ payment, checkout, onSubmitted }) {
    const [method, setMethod] = useState('upi');
    const [loading, setLoading] = useState(false);
    const [dismissed, setDismissed] = useState(false);
    const [error, setError] = useState('');

    const openCheckout = async () => {
        setLoading(true);
        setDismissed(false);
        setError('');

        try {
            await loadRazorpay();

            const razorpay = new window.Razorpay({
                key: checkout.public_key,
                order_id: checkout.gateway_order_id,
                name: 'PayFlow',
                description: `Payment #${payment.id}`,
                amount: payment.amount,
                currency: payment.currency,
                method: {
                    upi: method === 'upi',
                    card: method === 'card',
                    netbanking: false,
                    wallet: false,
                    emi: false,
                    paylater: false,
                },
                // The server confirms the result from Razorpay's webhook.
                handler: onSubmitted,
                // Declines are shown inside the Razorpay window, where the
                // customer can try again.
                modal: { ondismiss: () => setDismissed(true) },
                theme: { color: '#1f5bff' },
            });

            razorpay.open();
        } catch {
            setError('Unable to open Razorpay. Please try again.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="space-y-5">
            <fieldset>
                <legend className="font-semibold">Payment method</legend>

                <div className="mt-3 grid grid-cols-2 gap-3">
                    {METHODS.map(([value, label]) => (
                        <ChoiceButton
                            key={value}
                            title={label}
                            selected={method === value}
                            onClick={() => setMethod(value)}
                        />
                    ))}
                </div>
            </fieldset>

            {error && <Alert>{error}</Alert>}

            {dismissed && (
                <p role="status" className="text-sm text-muted">
                    Razorpay was closed. If you already paid,{' '}
                    <Link to={`/payments/${payment.id}`} className="link">
                        check the payment status
                    </Link>
                    . Otherwise you can try again.
                </p>
            )}

            <button
                type="button"
                onClick={openCheckout}
                disabled={loading}
                className="btn btn-primary min-h-12 w-full"
            >
                {loading ? 'Opening Razorpay...' : 'Pay with Razorpay'}
            </button>
        </div>
    );
}
