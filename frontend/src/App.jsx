import {
    BrowserRouter,
    Navigate,
    Route,
    Routes,
} from 'react-router-dom';

import { CartProvider } from './context/CartContext';

import AdminLayout from './components/admin/AdminLayout';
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
import AdminCustomerDetails from './pages/admin/CustomerDetails';
import AdminCustomers from './pages/admin/Customers';
import AdminInvoices from './pages/admin/Invoices';
import AdminPaymentDetails from './pages/admin/PaymentDetails';
import AdminPayments from './pages/admin/Payments';
import AdminRefunds from './pages/admin/Refunds';
import AdminRevenue from './pages/admin/Revenue';
import AdminSubscriptions from './pages/admin/Subscriptions';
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
                        <Route path="/admin" element={<AdminLayout />}>
                            <Route index element={<AdminRevenue />} />
                            <Route
                                path="payments"
                                element={<AdminPayments />}
                            />
                            <Route
                                path="payments/:id"
                                element={<AdminPaymentDetails />}
                            />
                            <Route path="refunds" element={<AdminRefunds />} />
                            <Route
                                path="invoices"
                                element={<AdminInvoices />}
                            />
                            <Route
                                path="invoices/:id"
                                element={
                                    <InvoiceDetails
                                        apiPath="/admin/invoices"
                                        listPath="/admin/invoices"
                                        className=""
                                    />
                                }
                            />
                            <Route
                                path="subscriptions"
                                element={<AdminSubscriptions />}
                            />
                            <Route
                                path="customers"
                                element={<AdminCustomers />}
                            />
                            <Route
                                path="customers/:id"
                                element={<AdminCustomerDetails />}
                            />
                            <Route path="*" element={<NotFound />} />
                        </Route>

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
