import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import api from '../services/api';

export default function Register() {
    const navigate = useNavigate();

    const [form, setForm] = useState({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const handleChange = (event) => {
        const { name, value } = event.target;

        setForm((current) => ({
            ...current,
            [name]: value,
        }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        setLoading(true);
        setErrors({});
        setError('');

        try {
            const response = await api.post('/auth/register', form);

            const token = response.data.data.access_token;

            localStorage.setItem('access_token', token);

            navigate('/products', { replace: true });
        } catch (err) {
            const response = err.response?.data;

            if (response?.errors) {
                setErrors(response.errors);
            } else {
                setError(
                    response?.message || 'Registration failed. Please try again.'
                );
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="min-h-screen flex items-center justify-center bg-slate-100 px-4 py-10">
            <form
                onSubmit={handleSubmit}
                className="w-full max-w-md rounded-2xl bg-white p-8 shadow-lg"
            >
                <h1 className="text-3xl font-bold text-slate-900">
                    Create your account
                </h1>

                <p className="mt-2 text-slate-500">
                    Join PayFlow and get started.
                </p>

                {error && (
                    <div className="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        {error}
                    </div>
                )}

                <div className="mt-6">
                    <label className="mb-2 block text-sm font-medium">
                        Full name
                    </label>

                    <input
                        type="text"
                        name="name"
                        value={form.name}
                        onChange={handleChange}
                        required
                        maxLength={255}
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="Your full name"
                    />

                    {errors.name && (
                        <p className="mt-1 text-sm text-red-600">
                            {errors.name[0]}
                        </p>
                    )}
                </div>

                <div className="mt-4">
                    <label className="mb-2 block text-sm font-medium">
                        Email address
                    </label>

                    <input
                        type="email"
                        name="email"
                        value={form.email}
                        onChange={handleChange}
                        required
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="you@example.com"
                    />

                    {errors.email && (
                        <p className="mt-1 text-sm text-red-600">
                            {errors.email[0]}
                        </p>
                    )}
                </div>

                <div className="mt-4">
                    <label className="mb-2 block text-sm font-medium">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        value={form.password}
                        onChange={handleChange}
                        required
                        minLength={8}
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="Minimum 8 characters"
                    />

                    {errors.password && (
                        <p className="mt-1 text-sm text-red-600">
                            {errors.password[0]}
                        </p>
                    )}
                </div>

                <div className="mt-4">
                    <label className="mb-2 block text-sm font-medium">
                        Confirm password
                    </label>

                    <input
                        type="password"
                        name="password_confirmation"
                        value={form.password_confirmation}
                        onChange={handleChange}
                        required
                        className="w-full rounded-lg border border-slate-300 p-3 outline-none focus:border-blue-500"
                        placeholder="Re-enter your password"
                    />
                </div>

                <button
                    type="submit"
                    disabled={loading}
                    className="mt-6 w-full rounded-lg bg-blue-600 p-3 font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {loading ? 'Creating account...' : 'Create account'}
                </button>

                <p className="mt-6 text-center text-sm text-slate-600">
                    Already have an account?{' '}
                    <Link
                        to="/login"
                        className="font-semibold text-blue-600 hover:underline"
                    >
                        Sign in
                    </Link>
                </p>
            </form>
        </div>
    );
}
