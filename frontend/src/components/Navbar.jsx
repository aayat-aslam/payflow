import { Link, NavLink } from 'react-router-dom';
import { useCart } from '../context/CartContext';
import useCurrentUser from '../hooks/useCurrentUser';
import useLogout from '../hooks/useLogout';
import Logo from './Logo';

export default function Navbar() {
    const { cartCount } = useCart();
    const { logout, loggingOut } = useLogout();
    const { user } = useCurrentUser();

    const tabClass = ({ isActive }) =>
        `flex min-h-10 flex-auto items-center justify-center rounded-lg px-1 text-[13px] font-semibold min-[360px]:px-2 sm:text-sm md:px-3 lg:px-4 transition-colors ${
            isActive
                ? 'bg-white text-brand shadow-sm'
                : 'text-muted hover:text-ink'
        }`;

    return (
        <header className="sticky top-0 z-10 border-b border-line bg-white/90 backdrop-blur print:hidden">
            {user?.is_admin && (
                <div className="bg-brand-dark px-4 text-center text-sm text-white">
                    You&apos;re viewing the store.{' '}
                    <Link
                        to="/admin"
                        className="inline-flex min-h-9 items-center font-semibold underline underline-offset-4"
                    >
                        Open admin dashboard
                    </Link>
                </div>
            )}

            <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 px-4 lg:gap-x-8 sm:px-6">
                <Link to="/products" className="py-3">
                    <Logo />
                </Link>

                <nav
                    aria-label="Main"
                    className="order-last mb-3 flex w-full gap-1 rounded-xl bg-canvas p-1 ring-1 ring-line md:order-none md:my-3 md:w-auto"
                >
                    <NavLink to="/products" className={tabClass}>
                        Products
                    </NavLink>

                    <NavLink to="/orders" className={tabClass}>
                        Orders
                    </NavLink>

                    <NavLink to="/subscriptions" className={tabClass}>
                        Subscriptions
                    </NavLink>

                    <NavLink to="/billing" className={tabClass}>
                        Billing
                    </NavLink>
                </nav>

                <div className="ml-auto flex items-center gap-1 sm:gap-3">
                    <Link
                        to="/cart"
                        className="inline-flex min-h-11 items-center gap-2 rounded-lg px-3 text-sm font-semibold hover:bg-canvas"
                    >
                        <svg
                            aria-hidden="true"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="2"
                            strokeLinecap="round"
                            strokeLinejoin="round"
                            className="size-5"
                        >
                            <path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6" />
                            <circle cx="9.5" cy="20" r="1" />
                            <circle cx="16.5" cy="20" r="1" />
                        </svg>
                        <span className="max-[359px]:sr-only">Cart</span>
                        <span
                            className={`min-w-6 rounded-full px-1.5 py-0.5 text-center text-xs font-bold tabular-nums ${
                                cartCount > 0
                                    ? 'bg-brand text-white'
                                    : 'bg-line text-muted'
                            }`}
                        >
                            {cartCount}
                        </span>
                    </Link>

                    <button
                        type="button"
                        disabled={loggingOut}
                        onClick={logout}
                        className="min-h-11 rounded-lg px-3 text-sm font-semibold text-muted hover:bg-canvas hover:text-ink disabled:opacity-50"
                    >
                        {loggingOut ? 'Logging out...' : 'Log out'}
                    </button>
                </div>
            </div>
        </header>
    );
}
