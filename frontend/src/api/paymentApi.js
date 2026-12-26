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

/**
 * Return the payment after the server has checked it with the provider.
 */
export async function syncPayment(paymentId, signal) {
    const response = await api.post(`/payments/${paymentId}/sync`, null, {
        signal,
        // The server waits up to 15 seconds for the payment provider.
        timeout: 30000,
    });

    return response.data.data;
}

async function findOpenPayment(orderId) {
    const response = await api.get(`/orders/${orderId}/payments`);

    return response.data.data.find((payment) =>
        ['initiated', 'pending'].includes(payment.status)
    );
}

/**
 * Check the order's unfinished payment with the provider. Returns null when
 * there is no unfinished payment.
 */
export async function syncOrderPayment(orderId) {
    const open = await findOpenPayment(orderId);

    return open ? syncPayment(open.id) : null;
}

/**
 * Return the order's unfinished payment with its checkout details, or null.
 */
export async function getOpenPayment(orderId) {
    const open = await findOpenPayment(orderId);

    if (!open) {
        return null;
    }

    const checkout = await api.get(`/payments/${open.id}/checkout`);

    return checkout.data.data;
}

/**
 * Start a new payment after an earlier one failed or was cancelled.
 */
export async function retryPayment(orderId, gateway, idempotencyKey) {
    const response = await api.post(
        `/orders/${orderId}/payments/retry`,
        { gateway },
        {
            headers: { 'Idempotency-Key': idempotencyKey },
            // The server waits up to 15 seconds for the payment provider.
            timeout: 30000,
        }
    );

    return response.data.data;
}
