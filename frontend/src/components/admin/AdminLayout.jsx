import { Link, NavLink, Outlet } from 'react-router-dom';
import useCurrentUser from '../../hooks/useCurrentUser';
import useLogout from '../../hooks/useLogout';
import Logo from '../Logo';
import Message from '../Message';

const PAGES = [
    ['/admin', 'Revenue'],
    ['/admin/payments', 'Payments'],
    ['/admin/refunds', 'Refunds'],
    ['/admin/invoices', 'Invoices'],
    ['/admin/subscriptions', 'Subscriptions'],
    ['/admin/customers', 'Customers'],
];

const linkClass = ({ isActive }) =>
    `flex min-h-11 items-center justify-center rounded-xl px-1 text-sm sm:px-4 lg:justify-start font-semibold whitespace-nowrap transition-colors ${
        isActive
            ? 'bg-brand text-white'
            : 'text-muted hover:bg-brand-soft hover:text-ink'
    }`;

/** Header and menu of the admin pages. The API checks access as well. */
export default function AdminLayout() {
    const { user, failed, retry } = useCurrentUser();
    const { logout, loggingOut } = useLogout();

    if (failed) {
        return (
            <main className="page">
                <Message
                    title="The admin dashboard didn't load"
                    action={
                        <button
                            type="button"
                            onClick={retry}
                            className="btn btn-primary"
                        >
                            Try again
                        </button>
                    }
                />
            </main>
        );
    }

    if (!user) {
        return (
            <main className="page">
                <div
                    role="status"
                    aria-label="Loading admin dashboard"
                    className="skeleton h-96"
                />
            </main>
        );
    }

    if (!user.is_admin) {
        return (
            <main className="page">
                <Message
                    title="This page is for administrators"
                    action={
                        <Link to="/products" className="btn btn-primary">
                            Go to the store
                        </Link>
                    }
                >
                    You&apos;re signed in as {user.email}, which isn&apos;t an
                    administrator account.
                </Message>
            </main>
        );
    }

    return (
        <>
            <header className="sticky top-0 z-10 border-b border-line bg-white/90 backdrop-blur print:hidden">
                <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:px-6">
                    <Link to="/admin" className="flex items-center gap-3">
                        <Logo />
                        <span className="hidden rounded-full bg-brand-soft px-2.5 py-1 text-xs font-bold text-brand-dark sm:inline">
                            Admin
                        </span>
                    </Link>

                    <div className="ml-auto flex items-center gap-1 text-sm font-semibold text-muted">
                        <Link
                            to="/products"
                            className="flex min-h-11 items-center rounded-lg px-3 hover:bg-canvas hover:text-ink"
                        >
                            Store
                        </Link>
                        <button
                            type="button"
                            disabled={loggingOut}
                            onClick={logout}
                            className="min-h-11 rounded-lg px-3 font-semibold hover:bg-canvas hover:text-ink disabled:opacity-50"
                        >
                            {loggingOut ? 'Logging out...' : 'Log out'}
                        </button>
                    </div>
                </div>
            </header>

            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:grid lg:grid-cols-[12rem_1fr] lg:gap-8 print:block print:max-w-none print:p-0">
                <nav
                    aria-label="Admin"
                    className="grid grid-cols-3 gap-1 pt-4 sm:flex lg:sticky lg:top-17 lg:flex-col lg:self-start lg:pt-10 print:hidden"
                >
                    {PAGES.map(([to, label]) => (
                        <NavLink
                            key={to}
                            to={to}
                            end={to === '/admin'}
                            className={linkClass}
                        >
                            {label}
                        </NavLink>
                    ))}
                </nav>

                <div className="min-w-0 py-6 lg:py-10 print:p-0">
                    <Outlet />
                </div>
            </div>
        </>
    );
}
