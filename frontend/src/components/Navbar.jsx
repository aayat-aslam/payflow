import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useCart } from '../context/CartContext';
import { clearCheckoutKey } from '../lib/checkout';
import api from '../services/api';

export default function Navbar() {
    const navigate = useNavigate();
    const { cartCount, clearCart } = useCart();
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

    return (
        <nav className="bg-white border-b border-slate-200">
            <div className="mx-auto max-w-7xl px-6 py-4 flex items-center justify-between">
                <Link
                    to="/products"
                    className="text-2xl font-bold text-blue-600"
                >
                    PayFlow
                </Link>

                <div className="flex items-center gap-6">
                    <Link to="/products" className="text-slate-700">
                        Products
                    </Link>

                    <Link to="/orders" className="text-slate-700">
                        Orders
                    </Link>

                    <Link to="/cart" className="font-semibold text-blue-600">
                        Cart ({cartCount})
                    </Link>

                    <button
                        disabled={loggingOut}
                        onClick={logout}
                        className="rounded-lg bg-slate-900 px-4 py-2 text-white disabled:opacity-50"
                    >
                        Logout
                    </button>
                </div>
            </div>
        </nav>
    );
}
