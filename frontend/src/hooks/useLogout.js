import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useCart } from '../context/CartContext';
import { clearCheckoutKey } from '../lib/checkout';
import api from '../services/api';

export default function useLogout() {
    const navigate = useNavigate();
    const { clearCart } = useCart();
    const [loggingOut, setLoggingOut] = useState(false);

    const logout = async () => {
        setLoggingOut(true);

        try {
            // Revoke the token on the server.
            await api.post('/auth/logout');
        } catch {
            // Log out locally even if the server can't be reached.
        }

        localStorage.removeItem('access_token');
        clearCheckoutKey();
        clearCart();
        navigate('/login');
    };

    return { logout, loggingOut };
}
