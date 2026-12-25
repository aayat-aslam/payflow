import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import api from '../services/api';

export default function Login() {
    const navigate = useNavigate();

    const [form, setForm] = useState({
        email: '',
        password: '',
    });

    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const handleSubmit = async (event) => {
        event.preventDefault();

        setLoading(true);
        setError('');

        try {
            const response = await api.post('/auth/login', form);

            const token = response.data.data.access_token;

            localStorage.setItem('access_token', token);

            navigate('/products');
        } catch (err) {
            setError(
                err.response?.data?.message || 'Unable to log in.'
            );
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="min-h-screen flex items-center justify-center bg-slate-100 px-4">
            <form
                onSubmit={handleSubmit}
                className="w-full max-w-md rounded-2xl bg-white p-8 shadow-lg"
            >
                <h1 className="text-3xl font-bold text-slate-900">
                    PayFlow
                </h1>

                <p className="mt-2 text-slate-500">
                    Sign in to your account.
                </p>

                {error && (
                    <div className="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        {error}
                    </div>
                )}

                <div className="mt-6">
                    <label className="mb-2 block text-sm font-medium">
                        Email
                    </label>

                    <input
                        type="email"
                        required
                        value={form.email}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                email: e.target.value,
                            })
                        }
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="customer@example.com"
                    />
                </div>

                <div className="mt-4">
                    <label className="mb-2 block text-sm font-medium">
                        Password
                    </label>

                    <input
                        type="password"
                        required
                        value={form.password}
                        onChange={(e) =>
                            setForm({
                                ...form,
                                password: e.target.value,
                            })
                        }
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="Your password"
                    />
                </div>

                <button
                    disabled={loading}
                    className="mt-6 w-full rounded-lg bg-blue-600 p-3 font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                >
                    {loading ? 'Signing in...' : 'Sign in'}
                </button>

                <p className="mt-6 text-center text-sm text-slate-600">
                    Don't have an account?{' '}
                    <Link
                        to="/register"
                        className="font-semibold text-blue-600 hover:underline"
                    >
                        Create account
                    </Link>
                </p>
            </form>
        </div>
    );
}
