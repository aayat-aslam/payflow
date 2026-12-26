import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import Alert from '../components/Alert';
import AuthLayout from '../components/AuthLayout';
import Field from '../components/Field';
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
        <AuthLayout
            title="Create your account"
            intro="You can start ordering straight away."
        >
            <form onSubmit={handleSubmit} className="mt-8 space-y-5">
                {error && <Alert>{error}</Alert>}

                <Field
                    label="Full name"
                    type="text"
                    name="name"
                    autoComplete="name"
                    required
                    maxLength={255}
                    value={form.name}
                    onChange={handleChange}
                    error={errors.name?.[0]}
                />

                <Field
                    label="Email"
                    type="email"
                    name="email"
                    autoComplete="email"
                    required
                    value={form.email}
                    onChange={handleChange}
                    error={errors.email?.[0]}
                />

                <Field
                    label="Password"
                    type="password"
                    name="password"
                    autoComplete="new-password"
                    required
                    minLength={8}
                    value={form.password}
                    onChange={handleChange}
                    error={errors.password?.[0]}
                    hint="At least 8 characters."
                />

                <Field
                    label="Confirm password"
                    type="password"
                    name="password_confirmation"
                    autoComplete="new-password"
                    required
                    value={form.password_confirmation}
                    onChange={handleChange}
                />

                <button
                    type="submit"
                    disabled={loading}
                    className="btn btn-primary w-full"
                >
                    {loading ? 'Creating account...' : 'Create account'}
                </button>
            </form>

            <p className="mt-8 text-sm text-muted">
                Already have an account?{' '}
                <Link to="/login" className="link">
                    Sign in
                </Link>
            </p>
        </AuthLayout>
    );
}
