import { useEffect } from 'react';
import echo from '../lib/echo';

/**
 * Call onUpdate when the server announces a new status for this payment.
 * Does nothing when real-time updates are not configured.
 */
export default function usePaymentRealtime(paymentId, onUpdate) {
    useEffect(() => {
        if (!echo) {
            return;
        }

        const channel = `payments.${paymentId}`;

        echo.private(channel).listen('.payment.status.updated', onUpdate);

        return () => echo.leave(channel);
    }, [paymentId, onUpdate]);
}
