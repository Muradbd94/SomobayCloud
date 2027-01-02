import { Form, Link, usePage } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import EmptyState from '@/components/empty-state';
import SelectField from '@/components/select-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type DataPage<Row> = {
    data: Row[];
    from?: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export function DataTable<Row>({
    label,
    page,
    columns,
    rowKey,
    empty,
}: {
    label: string;
    page: DataPage<Row>;
    columns: { title: string; cell: (row: Row) => ReactNode }[];
    rowKey: (row: Row) => number | string;
    empty: string;
}) {
    const { ui } = usePage().props;

    return (
        <div className="min-w-0 rounded-2xl border bg-card shadow-xs">
            <div
                className="overflow-x-auto rounded-t-2xl focus-visible:ring-2 focus-visible:ring-ring"
                role="region"
                aria-label={label}
                tabIndex={0}
            >
                <table
                    role="table"
                    className="w-full text-start text-sm max-sm:block"
                >
                    <caption className="sr-only">{label}</caption>
                    <thead
                        role="rowgroup"
                        className="bg-muted/60 text-muted-foreground max-sm:sr-only"
                    >
                        <tr role="row">
                            <th
                                role="columnheader"
                                scope="col"
                                className="w-14 px-4 py-3 text-start"
                            >
                                {ui.table_serial}
                            </th>
                            {columns.map(({ title }) => (
                                <th
                                    key={title}
                                    role="columnheader"
                                    scope="col"
                                    className="px-4 py-3 text-start font-semibold"
                                >
                                    {title}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody role="rowgroup" className="divide-y max-sm:block">
                        {page.data.map((row, index) => (
                            <tr
                                key={rowKey(row)}
                                role="row"
                                className="hover:bg-muted/35 max-sm:grid max-sm:grid-cols-2 max-sm:gap-3 max-sm:p-4"
                            >
                                <td
                                    role="cell"
                                    className="text-muted-foreground tabular-nums sm:px-4 sm:py-3 sm:align-middle"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="me-1 sm:hidden"
                                    >
                                        {ui.table_serial}
                                    </span>
                                    {(page.from ?? 1) + index}
                                </td>
                                {columns.map(({ title, cell }) => (
                                    <td
                                        key={title}
                                        role="cell"
                                        className="min-w-0 wrap-anywhere sm:px-4 sm:py-3 sm:align-middle"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="block text-xs font-medium text-muted-foreground sm:hidden"
                                        >
                                            {title}
                                        </span>
                                        {cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                        {page.data.length === 0 && (
                            <tr role="row" className="max-sm:block">
                                <td
                                    role="cell"
                                    colSpan={columns.length + 1}
                                    className="max-sm:block"
                                >
                                    <EmptyState message={empty} />
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            {(page.prev_page_url || page.next_page_url) && (
                <nav
                    className="flex flex-wrap justify-end gap-2 border-t p-3"
                    aria-label={ui.table_pagination}
                >
                    {page.prev_page_url && (
                        <Button asChild variant="outline" className="min-h-12">
                            <Link href={page.prev_page_url}>
                                {ui.table_previous}
                            </Link>
                        </Button>
                    )}
                    {page.next_page_url && (
                        <Button asChild variant="outline" className="min-h-12">
                            <Link href={page.next_page_url}>
                                {ui.table_next}
                            </Link>
                        </Button>
                    )}
                </nav>
            )}
        </div>
    );
}

export function DataTableFilters({
    action,
    placeholder,
    search,
    status,
    sort,
    statuses,
}: {
    action: ComponentProps<typeof Form>['action'];
    placeholder: string;
    search: string;
    status: string;
    sort: string;
    statuses: { value: string; label: string }[];
}) {
    const { ui } = usePage().props;

    return (
        <Form
            action={action}
            method="get"
            className="grid items-end gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(9rem,12rem)_minmax(9rem,11rem)_auto]"
        >
            {({ processing }) => (
                <>
                    <label className="grid min-w-0 gap-1 text-sm sm:col-span-2 xl:col-span-1">
                        {ui.table_search}
                        <Input
                            name="q"
                            defaultValue={search}
                            placeholder={placeholder}
                            maxLength={255}
                            className="min-h-12"
                        />
                    </label>
                    {statuses.length > 0 && (
                        <SelectField
                            label={ui.table_status}
                            name="status"
                            defaultValue={status}
                        >
                            <option value="">{ui.table_all_statuses}</option>
                            {statuses.map(({ value, label }) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </SelectField>
                    )}
                    <SelectField
                        label={ui.table_sort}
                        name="sort"
                        defaultValue={sort}
                    >
                        <option value="newest">{ui.table_newest}</option>
                        <option value="oldest">{ui.table_oldest}</option>
                    </SelectField>
                    <Button
                        className="min-h-12 sm:col-span-2 xl:col-span-1"
                        disabled={processing}
                    >
                        {ui.table_apply}
                    </Button>
                </>
            )}
        </Form>
    );
}
