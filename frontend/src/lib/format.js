export function formatPrice(amount, currency) {
    return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency,
    }).format(amount / 100);
}

const INTERVAL_UNITS = { monthly: 'month', yearly: 'year' };

export function formatInterval(interval, count = 1) {
    const unit = INTERVAL_UNITS[interval];

    if (!unit) {
        return 'one-time payment';
    }

    return count > 1 ? `every ${count} ${unit}s` : `per ${unit}`;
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
