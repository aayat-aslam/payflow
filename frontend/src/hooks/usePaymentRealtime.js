import { useEffect, useRef } from 'react';
import echo from '../lib/echo';

/**
 * Call onUpdate when the server announces a new status for this payment, and
 * after a lost connection returns, because an update may have been missed.
 *
 * Returns a ref that is true while live updates are being received. Pass a
 * null paymentId to stop listening.
 */
export default function usePaymentRealtime(paymentId, onUpdate) {
    const connected = useRef(false);

    useEffect(() => {
        if (!echo || !paymentId) {
            return;
        }

        const name = `payments.${paymentId}`;
        const { connection } = echo.connector.pusher;
        let subscribedBefore = false;

        const handleState = ({ current }) => {
            if (current !== 'connected') {
                connected.current = false;
            }
        };

        connection.bind('state_change', handleState);

        echo.private(name)
            .listen('.payment.status.updated', onUpdate)
            .subscribed(() => {
                connected.current = true;

                if (subscribedBefore) {
                    onUpdate();
                }

                subscribedBefore = true;
            });

        return () => {
            connected.current = false;
            connection.unbind('state_change', handleState);
            echo.leave(name);
        };
    }, [paymentId, onUpdate]);

    return connected;
}
