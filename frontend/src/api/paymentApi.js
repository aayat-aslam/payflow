import api from '../services/api';

export async function createPayment(orderId, gateway, idempotencyKey) {
    const response = await api.post(
        `/orders/${orderId}/payments`,
        { gateway },
        {
            headers: { 'Idempotency-Key': idempotencyKey },
            // The server waits up to 15 seconds for the payment provider.
            timeout: 30000,
        }
    );

    return response.data.data;
}

export async function getPayment(paymentId, signal) {
    const response = await api.get(`/payments/${paymentId}`, { signal });

    return response.data.data;
}

/**
 * Return the order's unfinished payment with its checkout details, or null.
 */
export async function getOpenPayment(orderId) {
    const response = await api.get(`/orders/${orderId}/payments`);

    const open = response.data.data.find((payment) =>
        ['initiated', 'pending'].includes(payment.status)
    );

    if (!open) {
        return null;
    }

    const checkout = await api.get(`/payments/${open.id}/checkout`);

    return checkout.data.data;
}
