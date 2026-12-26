import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import useApi from '../../hooks/useApi';
import Message from '../Message';
import PageHeader from '../PageHeader';
import Pagination from '../Pagination';

/**
 * A searchable list. The search, filters and page are kept in the URL, so
 * going back from a detail page returns to the same results.
 *
 * columns: [{ title, render, right, wide, badge }]. The first column links to
 * the item. "wide" columns are hidden on small screens, and "badge" columns
 * move below the first one.
 */
export default function AdminList({
    title,
    intro,
    url,
    name,
    searchLabel,
    filters = [],
    columns,
    toLink,
}) {
    const [params, setParams] = useSearchParams();
    const query = params.toString();
    const { body, loading, error, reload } = useApi(
        query ? `${url}?${query}` : url,
        `Unable to load ${name}.`
    );

    const search = params.get('search') ?? '';
    const [draft, setDraft] = useState({ search, text: search });

    // Follow the URL when it changes some other way, such as "Clear".
    const text = draft.search === search ? draft.text : search;

    const update = (key, value) => {
        const next = new URLSearchParams(params);

        if (value) {
            next.set(key, value);
        } else {
            next.delete(key);
        }

        if (key !== 'page') {
            next.delete('page');
        }

        setParams(next);
    };

    const isFiltered = [...params.keys()].some((key) => key !== 'page');
    const items = body?.data ?? [];

    return (
        <main>
            <PageHeader title={title}>{intro}</PageHeader>

            <form
                role="search"
                onSubmit={(event) => {
                    event.preventDefault();
                    update('search', text.trim());
                }}
                className="mt-6 flex flex-wrap gap-3"
            >
                <input
                    type="search"
                    aria-label={searchLabel}
                    placeholder={searchLabel}
                    maxLength={100}
                    value={text}
                    onChange={(event) =>
                        setDraft({ search, text: event.target.value })
                    }
                    className="control min-w-0 flex-1 basis-60"
                />

                {filters.map((filter) => (
                    <select
                        key={filter.key}
                        aria-label={filter.label}
                        value={params.get(filter.key) ?? ''}
                        onChange={(event) =>
                            update(filter.key, event.target.value)
                        }
                        className="control w-auto flex-1 sm:flex-none"
                    >
                        {Object.entries(filter.options).map(
                            ([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            )
                        )}
                    </select>
                ))}

                <button
                    type="submit"
                    className="btn btn-primary flex-1 sm:flex-none"
                >
                    Search
                </button>
            </form>

            {error && (
                <Message
                    title={`The ${name} didn't load`}
                    action={
                        <button
                            type="button"
                            onClick={reload}
                            className="btn btn-primary"
                        >
                            Try again
                        </button>
                    }
                >
                    {error}
                </Message>
            )}

            {!error && !body && (
                <div
                    role="status"
                    aria-label={`Loading ${name}`}
                    className="skeleton mt-6 h-96"
                />
            )}

            {body && items.length === 0 && (
                <Message
                    title={isFiltered ? `No matching ${name}` : `No ${name} yet`}
                    action={
                        isFiltered && (
                            <button
                                type="button"
                                onClick={() => setParams({})}
                                className="btn btn-secondary"
                            >
                                Clear search and filters
                            </button>
                        )
                    }
                />
            )}

            {items.length > 0 && (
                <div
                    aria-busy={loading}
                    className={`transition-opacity ${loading ? 'opacity-50' : ''}`}
                >
                    <p className="mt-6 text-sm text-muted tabular-nums">
                        {body.meta.total}{' '}
                        {body.meta.total === 1 ? name.slice(0, -1) : name}
                    </p>

                    <div className="panel mt-2 overflow-hidden shadow-xl shadow-brand-dark/5">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-brand text-white">
                                <tr>
                                    {columns.map((column) => (
                                        <th
                                            key={column.title}
                                            className={`px-3 py-3 font-semibold shadow-[1px_0_var(--color-brand)] first:pl-4 last:pr-4 sm:first:pl-6 sm:last:pr-6 ${
                                                column.right ? 'text-right' : ''
                                            } ${column.wide || column.badge ? 'hidden md:table-cell' : ''}`}
                                        >
                                            {column.title}
                                        </th>
                                    ))}
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-line">
                                {items.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="relative transition-colors hover:bg-brand-soft/50"
                                    >
                                        {columns.map((column, index) => (
                                            <td
                                                key={column.title}
                                                className={`px-3 py-4 first:pl-4 last:pr-4 sm:first:pl-6 sm:last:pr-6 ${
                                                    column.right
                                                        ? 'text-right tabular-nums'
                                                        : ''
                                                } ${column.wide || column.badge ? 'hidden md:table-cell' : ''} ${
                                                    index === 0
                                                        ? 'w-full max-w-0'
                                                        : ''
                                                }`}
                                            >
                                                {index === 0 ? (
                                                    // Covers the whole row.
                                                    <Link
                                                        to={toLink(item)}
                                                        className="block after:absolute after:inset-0"
                                                    >
                                                        {column.render(item)}
                                                        {columns
                                                            .filter(
                                                                ({ badge }) =>
                                                                    badge
                                                            )
                                                            .map((other) => (
                                                                <span
                                                                    key={
                                                                        other.title
                                                                    }
                                                                    className="mt-2 block md:hidden"
                                                                >
                                                                    {other.render(
                                                                        item
                                                                    )}
                                                                </span>
                                                            ))}
                                                    </Link>
                                                ) : (
                                                    column.render(item)
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <Pagination
                        page={body.meta.current_page}
                        lastPage={body.meta.last_page}
                        onChange={(page) => {
                            update('page', String(page));
                            window.scrollTo({ top: 0 });
                        }}
                    />
                </div>
            )}
        </main>
    );
}
