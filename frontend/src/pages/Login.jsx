import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Alert from '../components/Alert';
import AuthLayout from '../components/AuthLayout';
import Field from '../components/Field';
import api from '../services/api';

async function getHomePage() {
    try {
        const response = await api.get('/auth/me');

        return response.data.data.user.is_admin ? '/admin' : '/products';
    } catch {
        return '/products';
    }
}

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

            navigate(await getHomePage());
        } catch (err) {
            setError(
                err.response?.data?.message || 'Unable to log in.'
            );
        } finally {
            setLoading(false);
        }
    };

    const handleChange = (event) => {
        const { name, value } = event.target;

        setForm((current) => ({ ...current, [name]: value }));
    };

    return (
        <AuthLayout title="Sign in" intro="Welcome back to PayFlow.">
            <form onSubmit={handleSubmit} className="mt-8 space-y-5">
                {error && <Alert>{error}</Alert>}

                <Field
                    label="Email"
                    type="email"
                    name="email"
                    autoComplete="email"
                    required
                    value={form.email}
                    onChange={handleChange}
                />

                <Field
                    label="Password"
                    type="password"
                    name="password"
                    autoComplete="current-password"
                    required
                    value={form.password}
                    onChange={handleChange}
                />

                <button
                    type="submit"
                    disabled={loading}
                    className="btn btn-primary w-full"
                >
                    {loading ? 'Signing in...' : 'Sign in'}
                </button>
            </form>

            <p className="mt-8 text-sm text-muted">
                New to PayFlow?{' '}
                <Link to="/register" className="link">
                    Create an account
                </Link>
            </p>
        </AuthLayout>
    );
}
