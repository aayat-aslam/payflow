import PageHeader from './PageHeader';

export default function PageBanner({ title, children }) {
    return (
        <div className="rings rounded-3xl bg-brand px-6 py-8 text-white sm:px-10 sm:py-12">
            <PageHeader title={title} inverted>
                {children}
            </PageHeader>
        </div>
    );
}
