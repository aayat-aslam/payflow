import { Link } from 'react-router-dom';
import Message from '../components/Message';
import PageHeader from '../components/PageHeader';

export default function NotFound() {
    return (
        <main className="page">
            <PageHeader title="Page not found" />

            <Message
                title="There's nothing at this address"
                action={
                    <Link to="/products" className="btn btn-primary">
                        Browse products
                    </Link>
                }
            >
                The link may be out of date or mistyped.
            </Message>
        </main>
    );
}
