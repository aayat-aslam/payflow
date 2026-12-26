import {
    BrowserRouter,
    Navigate,
    Route,
    Routes,
} from 'react-router-dom';

import { CartProvider } from './context/CartContext';

import Navbar from './components/Navbar';
import ProtectedRoute from './components/ProtectedRoute';

import Login from './pages/Login';
import Register from './pages/Register';
import Products from './pages/Products';
import Cart from './pages/Cart';
import Orders from './pages/Orders';
import OrderDetails from './pages/OrderDetails';
import NotFound from './pages/NotFound';
import Subscriptions from './pages/Subscriptions';
import InvoiceDetails from './pages/billing/InvoiceDetails';
import Invoices from './pages/billing/Invoices';
import Payments from './pages/billing/Payments';
import CheckoutPage from './pages/payments/CheckoutPage';
import PaymentResultPage from './pages/payments/PaymentResultPage';

function CustomerLayout() {
    return (
        <>
            <Navbar />

            <Routes>
                <Route path="/products" element={<Products />} />
                <Route path="/cart" element={<Cart />} />
                <Route path="/orders" element={<Orders />} />
                <Route path="/orders/:id" element={<OrderDetails />} />
                <Route path="/subscriptions" element={<Subscriptions />} />
                <Route
                    path="/billing"
                    element={<Navigate to="/billing/invoices" replace />}
                />
                <Route path="/billing/invoices" element={<Invoices />} />
                <Route
                    path="/billing/invoices/:id"
                    element={<InvoiceDetails />}
                />
                <Route path="/billing/payments" element={<Payments />} />
                <Route path="/checkout/:orderId" element={<CheckoutPage />} />
                <Route
                    path="/payments/:paymentId"
                    element={<PaymentResultPage />}
                />
                <Route path="*" element={<NotFound />} />
            </Routes>
        </>
    );
}

export default function App() {
    return (
        <CartProvider>
            <BrowserRouter>
                <Routes>
                    <Route path="/login" element={<Login />} />
                    <Route path="/register" element={<Register />} />

                    <Route element={<ProtectedRoute />}>
                        <Route path="/*" element={<CustomerLayout />} />
                    </Route>

                    <Route
                        path="/"
                        element={<Navigate to="/products" replace />}
                    />
                </Routes>
            </BrowserRouter>
        </CartProvider>
    );
}
