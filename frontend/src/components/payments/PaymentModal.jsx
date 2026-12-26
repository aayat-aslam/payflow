import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { formatPrice } from '../../lib/format';
import CheckoutPanel from './CheckoutPanel';

/**
 * Not a native <dialog>: Razorpay and Stripe open their own windows on the
 * page, and a native modal would cover them and block clicks.
 */
export default function PaymentModal({ order, onClose }) {
    const panel = useRef(null);
    const close = useRef(onClose);

    useEffect(() => {
        close.current = onClose;
    }, [onClose]);

    useEffect(() => {
        const app = document.getElementById('root');
        const opener = document.activeElement;

        const handleKey = (event) => {
            if (event.key === 'Escape') {
                close.current();
            }
        };

        // Keep the keyboard and screen readers inside the modal.
        app.inert = true;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', handleKey);
        panel.current.focus();

        return () => {
            app.inert = false;
            document.body.style.overflow = '';
            document.removeEventListener('keydown', handleKey);
            opener?.focus();
        };
    }, []);

    return createPortal(
        <div className="fixed inset-0 z-50 overflow-y-auto bg-ink/60 backdrop-blur-sm">
            <div className="flex min-h-full items-end justify-center sm:items-center sm:p-6">
                <div
                    ref={panel}
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="payment-title"
                    tabIndex={-1}
                    className="w-full max-w-lg overflow-hidden rounded-t-3xl bg-white shadow-2xl outline-none sm:rounded-3xl"
                >
                    <header className="rings flex items-start justify-between gap-4 bg-brand p-6 text-white">
                        <div>
                            <h2
                                id="payment-title"
                                className="text-sm font-semibold"
                            >
                                Pay for order {order.order_number}
                            </h2>

                            <p className="mt-2 text-4xl font-bold tracking-tight tabular-nums">
                                {formatPrice(
                                    order.total_amount,
                                    order.currency
                                )}
                            </p>
                        </div>

                        <button
                            type="button"
                            onClick={onClose}
                            aria-label="Close payment"
                            className="grid size-11 shrink-0 place-items-center rounded-full bg-brand-dark/40 transition-colors hover:bg-brand-dark"
                        >
                            <svg
                                aria-hidden="true"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="2"
                                strokeLinecap="round"
                                className="size-5"
                            >
                                <path d="m6 6 12 12M18 6 6 18" />
                            </svg>
                        </button>
                    </header>

                    <div className="p-6">
                        <CheckoutPanel order={order} />
                    </div>
                </div>
            </div>
        </div>,
        document.body
    );
}
