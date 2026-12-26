import { Link } from 'react-router-dom';
import Message from '../Message';

/** Loading and error states of a detail page; shows children otherwise. */
export default function AdminDetail({ name, back, request, children }) {
    return (
        <main>
            <Link to={back.to} className="link text-sm">
                {back.label}
            </Link>

            {request.error && !request.body && (
                <Message
                    title={`This ${name} didn't load`}
                    action={
                        <button
                            type="button"
                            onClick={request.reload}
                            className="btn btn-primary"
                        >
                            Try again
                        </button>
                    }
                >
                    {request.error}
                </Message>
            )}

            {!request.error && !request.body && (
                <div
                    role="status"
                    aria-label={`Loading ${name}`}
                    className="skeleton mt-5 h-96"
                />
            )}

            {request.body && children(request.body.data)}
        </main>
    );
}
