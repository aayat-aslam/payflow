const PAID = ['succeeded', 'partially_refunded', 'refunded'];
const CLOSED = ['failed', 'cancelled'];

export function isPaymentSuccessful(payment) {
    return PAID.includes(payment?.status);
}

export function isPaymentClosed(payment) {
    return CLOSED.includes(payment?.status);
}

export function getApiError(error, fallback) {
    return error.response?.data?.message || fallback;
}
