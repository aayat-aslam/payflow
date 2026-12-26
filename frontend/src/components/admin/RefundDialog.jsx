import { useEffect, useId, useRef, useState } from 'react';
import { formatPrice, formatProvider } from '../../lib/format';
import api from '../../services/api';
import { getApiError } from '../../utils/paymentHelpers';
import Alert from '../Alert';
import Field from '../Field';

/** Returns minor units, or null if the text is not a valid amount. */
function parseAmount(text) {
    return /^\d+(\.\d{1,2})?$/.test(text.trim())
        ? Math.round(Number(text) * 100)
        : null;
}

export default function RefundDialog({ payment, onClose, onDone }) {
    const dialog = useRef(null);
    const reasonId = useId();

    // The same key is sent again after a connection problem, so the customer
    // is never refunded twice. Changing the form makes it a new refund.
    const [key, setKey] = useState(() => crypto.randomUUID());
    const [amount, setAmount] = useState(
        (payment.refundable_amount / 100).toFixed(2)
    );
    const [reason, setReason] = useState('');
    const [saving, setSaving] = useState(false);
    const [unsure, setUnsure] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        dialog.current.showModal();
    }, []);

    const value = parseAmount(amount);
    const isValid =
        value !== null && value > 0 && value <= payment.refundable_amount;
    const price = (minor) => formatPrice(minor, payment.currency);

    const submit = async (event) => {
        event.preventDefault();

        if (!isValid) {
            return;
        }

        setSaving(true);
        setError('');

        try {
            const response = await api.post(
                `/admin/payments/${payment.id}/refunds`,
                { amount: value, reason: reason.trim() },
                // The server itself waits up to 20 seconds for the provider.
                { headers: { 'Idempotency-Key': key }, timeout: 45000 }
            );

            onDone(response.data.data);
        } catch (err) {
            const answered = err.response && err.response.status < 500;

            // Without a clear answer the refund may exist, so only the exact
            // same request may be sent again.
            setUnsure(!answered);
            setError(
                answered
                    ? getApiError(err, 'The refund could not be started.')
                    : 'No answer from the server, so the refund may have started. Send it again to find out. The customer won\'t be refunded twice.'
            );

            if (answered) {
                setKey(crypto.randomUUID());
            }
        } finally {
            setSaving(false);
        }
    };

    return (
        <dialog
            ref={dialog}
            aria-labelledby="refund-title"
            onCancel={(event) => {
                if (saving) {
                    event.preventDefault();
                }
            }}
            onClose={onClose}
            className="m-auto w-[calc(100%-2rem)] max-w-lg rounded-3xl p-0 text-ink shadow-2xl backdrop:bg-ink/60"
        >
            <form onSubmit={submit} className="space-y-5 p-6 sm:p-8">
                <div>
                    <h2
                        id="refund-title"
                        className="text-2xl font-bold tracking-tight"
                    >
                        Refund payment
                    </h2>
                    <p className="mt-2 text-muted">
                        {formatProvider(payment.gateway)} sends the money back
                        to {payment.customer.name}. This can&apos;t be undone.
                    </p>
                </div>

                <Field
                    label={`Amount (${payment.currency})`}
                    inputMode="decimal"
                    autoComplete="off"
                    required
                    disabled={saving || unsure}
                    value={amount}
                    onChange={(event) => setAmount(event.target.value)}
                    hint={`Up to ${price(payment.refundable_amount)}. A full refund also ends subscriptions bought with this payment.`}
                    error={
                        isValid
                            ? ''
                            : `Enter an amount up to ${price(payment.refundable_amount)}.`
                    }
                />

                <div>
                    <label
                        htmlFor={reasonId}
                        className="mb-1.5 block text-sm font-semibold"
                    >
                        Reason
                    </label>
                    <textarea
                        id={reasonId}
                        required
                        rows={3}
                        maxLength={500}
                        disabled={saving || unsure}
                        value={reason}
                        onChange={(event) => setReason(event.target.value)}
                        aria-describedby={`${reasonId}-note`}
                        className="control py-2.5"
                    />
                    <p
                        id={`${reasonId}-note`}
                        className="mt-1.5 text-sm text-muted"
                    >
                        Only administrators see this.
                    </p>
                </div>

                {error && <Alert>{error}</Alert>}

                <div className="flex flex-wrap-reverse justify-end gap-3">
                    <button
                        type="button"
                        disabled={saving}
                        onClick={() => dialog.current.close()}
                        className="btn btn-secondary"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={saving || !isValid || !reason.trim()}
                        className="btn btn-danger"
                    >
                        {saving
                            ? 'Refunding...'
                            : unsure
                              ? 'Send again'
                              : `Refund ${isValid ? price(value) : ''}`}
                    </button>
                </div>
            </form>
        </dialog>
    );
}
