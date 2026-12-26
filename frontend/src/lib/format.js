export function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

const AXIS_UNITS = [
    [10_000_000, 'Cr'],
    [100_000, 'L'],
];

/**
 * Price without decimals for a chart axis that ends at `max`. Large axes use
 * lakh and crore. The built-in short form isn't used because in Indian English
 * it writes thousands as "T", which reads as trillions.
 */
export function formatAxisPrice(amount, currency, max) {
    const [size, unit] = AXIS_UNITS.find(([n]) => max / 100 >= n) ?? [1, ''];

    return (
        new Intl.NumberFormat('en-IN', {
            style: 'currency',
            currency,
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        }).format(amount / 100 / size) + unit
    );
}

const INTERVAL_UNITS = { monthly: 'month', yearly: 'year' };

export function formatInterval(interval, count = 1) {
    const unit = INTERVAL_UNITS[interval];

    if (!unit) {
        return 'one-time payment';
    }

    return count > 1 ? `every ${count} ${unit}s` : `per ${unit}`;
}

const PROVIDERS = { stripe: 'Stripe', razorpay: 'Razorpay' };
const METHODS = { card: 'Card', upi: 'UPI' };

export function formatProvider(gateway) {
    return PROVIDERS[gateway] ?? gateway;
}

export function formatPaymentMethod({ gateway, payment_method: method }) {
    const provider = formatProvider(gateway);

    return method ? `${provider}, ${METHODS[method] ?? method}` : provider;
}

export function formatDate(value) {
    return new Date(value).toLocaleDateString('en-IN', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export function formatDateTime(value) {
    return new Date(value).toLocaleString('en-IN', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function formatTime(value) {
    return new Date(value).toLocaleTimeString('en-IN', {
        hour: 'numeric',
        minute: '2-digit',
    });
}
