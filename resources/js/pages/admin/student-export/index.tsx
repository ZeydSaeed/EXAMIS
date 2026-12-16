import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { Download, Inbox } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DataTableFrame } from '@/components/examis/data-table-frame';
import { EmptyState } from '@/components/examis/empty-state';
import {
    HeaderDateFilter,
    HeaderFilter,
    ListHeader,
} from '@/components/examis/list-header';
import { NumberedPagination } from '@/components/examis/pagination';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { compactQuery, useListQuery } from '@/hooks/use-list-query';
import { useTrans } from '@/hooks/use-trans';
import admin from '@/routes/admin';
import type { Paginated } from '@/types';

type Row = { uuid: string; cells: (string | null)[] };

type Filters = {
    from?: string;
    to?: string;
    status?: string;
    category?: string;
    per_page?: string | number;
};

type Option = { value: string; label: string };

type Props = {
    columns: string[];
    students: Paginated<Row>;
    filters: Filters;
    statuses: Option[];
    specializations: Option[];
    defaultTitle: string;
};

/** Long enough to finish typing a year by hand before the list reloads. */
const DATE_DELAY_MS = 500;

export default function StudentExport({
    columns,
    students,
    filters,
    statuses,
    specializations,
    defaultTitle,
}: Props) {
    const { t } = useTrans();
    const { errors } = usePage().props;
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const [title, setTitle] = useState(defaultTitle);

    const { urlFor, visit, tableArea } = useListQuery({
        url: admin.studentExport.index.url,
        filters,
        paginator: students,
    });

    setLayoutProps({
        breadcrumbs: [
            {
                title: t('nav.student_export'),
                href: admin.studentExport.index(),
            },
        ],
    });

    useEffect(() => {
        if (from === (filters.from ?? '') && to === (filters.to ?? '')) {
            return;
        }

        const timer = window.setTimeout(
            () => visit({ from, to, page: 1 }),
            DATE_DELAY_MS,
        );

        return () => window.clearTimeout(timer);
    }, [from, to, filters.from, filters.to, visit]);

    return (
        <>
            <Head title={t('nav.student_export')} />

            <ListHeader>
                <div className="flex items-center gap-5">
                    <HeaderFilter
                        label={t('student_export.status')}
                        value={filters.status ?? ''}
                        options={statuses}
                        onChange={(status) => visit({ status, page: 1 })}
                        className="max-w-none shrink-0"
                    />
                    <HeaderFilter
                        label={t('fields.category')}
                        value={filters.category ?? ''}
                        options={specializations}
                        onChange={(category) => visit({ category, page: 1 })}
                        className="max-w-64"
                    />
                    <HeaderDateFilter
                        label={t('student_export.from')}
                        value={from}
                        onChange={setFrom}
                    />
                    <HeaderDateFilter
                        label={t('student_export.to')}
                        value={to}
                        onChange={setTo}
                    />
                </div>
            </ListHeader>

            <div className="flex min-h-0 w-full flex-1 flex-col gap-3 p-4 sm:p-6">
                <h1 className="sr-only">{t('nav.student_export')}</h1>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {t('student_export.total', { count: students.total })}
                    </p>
                    <div className="flex min-w-0 flex-1 items-center justify-end gap-2">
                        <Input
                            aria-label={t('student_export.title')}
                            title={t('student_export.title')}
                            value={title}
                            maxLength={200}
                            onChange={(event) => setTitle(event.target.value)}
                            className="h-8 max-w-xl min-w-0 flex-1 text-sm"
                            data-test="export-title"
                        />
                        {/* Exports exactly what the list shows: every filter goes along. */}
                        <Button asChild size="sm" className="shrink-0">
                            <a
                                href={admin.studentExport.download.url({
                                    query: compactQuery({
                                        from: filters.from,
                                        to: filters.to,
                                        status: filters.status,
                                        category: filters.category,
                                        title:
                                            title.trim() === defaultTitle
                                                ? undefined
                                                : title.trim(),
                                    }),
                                })}
                                data-test="export"
                            >
                                <Download aria-hidden />
                                {t('student_export.export')}
                            </a>
                        </Button>
                    </div>
                </div>

                <InputError
                    message={
                        errors.to ??
                        errors.from ??
                        errors.status ??
                        errors.category
                    }
                />

                <div ref={tableArea} className="min-h-0 flex-1">
                    {students.data.length === 0 ? (
                        <EmptyState
                            icon={Inbox}
                            title={t('admin.no_results')}
                        />
                    ) : (
                        <DataTableFrame className="examis-data-table--plain max-h-full">
                            <table className="[&_td]:whitespace-nowrap [&_th]:whitespace-nowrap">
                                <caption className="sr-only">
                                    {t('nav.student_export')}
                                </caption>
                                <thead>
                                    <tr>
                                        <th
                                            scope="col"
                                            className="w-12 text-center!"
                                        >
                                            {t('admin.serial')}
                                        </th>
                                        {columns.map((column) => (
                                            <th scope="col" key={column}>
                                                {column}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.data.map((row, index) => (
                                        <tr key={row.uuid}>
                                            <td className="text-center! text-muted-foreground tabular-nums">
                                                {(students.from ?? 1) + index}
                                            </td>
                                            {row.cells.map((cell, column) => (
                                                <td key={column}>{cell}</td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </DataTableFrame>
                    )}
                </div>

                <NumberedPagination
                    current={students.current_page}
                    last={students.last_page}
                    hrefFor={(page) => urlFor({ page })}
                />
            </div>
        </>
    );
}
