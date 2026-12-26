import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';

// Matches the per-item limit enforced by the orders API.
export const MAX_QUANTITY = 100;

const CartContext = createContext(null);

export function CartProvider({ children }) {
    const [items, setItems] = useState(() => {
        try {
            return JSON.parse(localStorage.getItem('payflow_cart') || '[]');
        } catch {
            return [];
        }
    });

    useEffect(() => {
        localStorage.setItem('payflow_cart', JSON.stringify(items));
    }, [items]);

    // Returns an error message, or null when the item was added.
    const addToCart = useCallback((price, product, quantity = 1) => {
        if (items.some((item) => item.currency !== price.currency)) {
            return `Your cart is in ${items[0].currency}. Complete or empty it before adding ${price.currency} items.`;
        }

        const inCart = items.find(
            (item) => item.product_price_id === price.id
        );

        if (inCart && inCart.quantity >= MAX_QUANTITY) {
            return `You can order up to ${MAX_QUANTITY} of each item.`;
        }

        setItems((current) => {
            const existing = current.find(
                (item) => item.product_price_id === price.id
            );

            if (existing) {
                return current.map((item) =>
                    item.product_price_id === price.id
                        ? {
                              ...item,
                              quantity: Math.min(
                                  item.quantity + quantity,
                                  MAX_QUANTITY
                              ),
                          }
                        : item
                );
            }

            return [
                ...current,
                {
                    product_price_id: price.id,
                    product_name: product.name,
                    amount: price.amount,
                    currency: price.currency,
                    billing_interval: price.billing_interval,
                    interval_count: price.interval_count,
                    quantity,
                },
            ];
        });

        return null;
    }, [items]);

    const updateQuantity = useCallback((priceId, quantity) => {
        setItems((current) =>
            current
                .map((item) =>
                    item.product_price_id === priceId
                        ? { ...item, quantity: Math.min(quantity, MAX_QUANTITY) }
                        : item
                )
                .filter((item) => item.quantity > 0)
        );
    }, []);

    const removeFromCart = useCallback((priceId) => {
        setItems((current) =>
            current.filter(
                (item) => item.product_price_id !== priceId
            )
        );
    }, []);

    const clearCart = useCallback(() => {
        setItems([]);
    }, []);

    const cartCount = useMemo(
        () => items.reduce((sum, item) => sum + item.quantity, 0),
        [items]
    );

    const estimatedTotal = useMemo(
        () => items.reduce(
            (sum, item) => sum + item.amount * item.quantity,
            0
        ),
        [items]
    );

    const value = {
        items,
        addToCart,
        updateQuantity,
        removeFromCart,
        clearCart,
        cartCount,
        estimatedTotal,
    };

    return (
        <CartContext.Provider value={value}>
            {children}
        </CartContext.Provider>
    );
}

export function useCart() {
    const context = useContext(CartContext);

    if (!context) {
        throw new Error('useCart must be used inside CartProvider');
    }

    return context;
}
