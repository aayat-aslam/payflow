const STORAGE_KEY = 'payflow_checkout_key';

/**
 * Return the idempotency key for these items. Retrying the same cart reuses
 * the key; changing the cart creates a new one.
 */
export function getCheckoutKey(items) {
    const signature = JSON.stringify(items);

    let saved = null;

    try {
        saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY));
    } catch {
        // Ignore a value saved in an older format.
    }

    if (!saved?.key || saved.signature !== signature) {
        saved = { key: crypto.randomUUID(), signature };
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(saved));
    }

    return saved.key;
}

export function clearCheckoutKey() {
    sessionStorage.removeItem(STORAGE_KEY);
}
