import { syncOrderPayment } from '../api/paymentApi';
import api from '../services/api';
import { getApiError } from '../utils/paymentHelpers';

/**
 * Check an order's payment with the provider. Returns the message to show and
 * the updated order, or a null order if the check failed.
 */
export async function refreshPayment(orderId) {
    try {
        const payment = await syncOrderPayment(orderId);

        // The order may also have been paid through a webhook.
        const response = await api.get(`/orders/${orderId}`);
        const order = response.data.data;

        if (order.status !== 'pending_payment') {
            return { order, tone: 'success', text: 'Payment received.' };
        }

        return {
            order,
            tone: 'info',
            text: payment
                ? 'No completed payment found yet. If you just paid, try again in a moment.'
                : 'There is no payment in progress for this order.',
        };
    } catch (err) {
        return {
            order: null,
            tone: 'error',
            text: getApiError(err, 'Unable to check the payment.'),
        };
    }
}
