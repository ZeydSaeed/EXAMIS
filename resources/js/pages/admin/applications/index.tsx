import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Eye, Inbox, Pencil, Trash2, X } from 'lucide-react';
import { toast } from 'sonner';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/examis/confirm-dialog';
import { DataTableFrame } from '@/components/examis/data-table-frame';
import { EmptyState } from '@/components/examis/empty-state';
import { Field } from '@/components/examis/field';
import { Highlight } from '@/components/examis/highlight';
import { ListHeader } from '@/components/examis/list-header';
import { NumberedPagination } from '@/components/examis/pagination';
import { StatusBadge, statusSurface } from '@/components/examis/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useListQuery } from '@/hooks/use-list-query';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import admin from '@/routes/admin';
import type { ApplicationStatus, Paginated } from '@/types';

type Row = {
    uuid: string;
    student_number: number | null;
    full_name_ar: string | null;
    status: ApplicationStatus;
    status_label: string;
    phone: string | null;
    /** Administrators and supervisors correct the student's details. */
    can_edit: boolean;
    /** Only for staff who may edit the database. */
    manage: {
        student_key: string;
        confirm: string;
    } | null;
};

type Filters = {
    status?: string;
    period?: string | number;
    assigned?: string;
    q?: string;
    per_page?: string | number;
};

type Props = {
    applications: Paginated<Row>;
    /** The statuses this staff member may set; empty for read-only staff. */
    decisions: StatusDecision[];
    filters: Filters;
    periods: { id: number; name: string }[];
    statuses: { value: ApplicationStatus; label: string }[];
};

type StatusDecision = { value: ApplicationStatus; label: string };

/**
 * One button for each status this staff member may set. A click sets it on
 * every ticked row at once, without a confirmation (the owner's choice).
 */
function StatusToolbar({
    decisions,
    disabled,
    onDecide,
    className,
}: {
    decisions: StatusDecision[];
    disabled: boolean;
    onDecide: (target: ApplicationStatus) => void;
    className?: string;
}) {
    const { t } = useTrans();

    return (
        <div
            role="toolbar"
            aria-label={t('admin.set_status')}
            title={disabled ? t('admin.select_rows_first') : undefined}
            className={cn('items-center gap-1', className)}
        >
            {decisions.map((decision) => (
                <button
                    key={decision.value}
                    type="button"
                    disabled={disabled}
                    onClick={() => onDecide(decision.value)}
                    data-test={`set-status-${decision.value}`}
                    className="inline-flex h-8 shrink-0 cursor-pointer items-center rounded-md border bg-background px-1.5 shadow-sm transition-opacity outline-none hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <StatusBadge
                        status={decision.value}
                        label={decision.label}
                        variant="plain"
                    />
                </button>
            ))}
        </div>
    );
}

/**
 * Deletes the student for good (account, applications, files, history)
 * after their student number is typed, through the database screen.
 */
function DeleteStudentDialog({
    row,
    onClose,
}: {
    row: Row | null;
    onClose: () => void;
}) {
    const { t } = useTrans();
    const [typed, setTyped] = useState('');
    const [error, setError] = useState<string | undefined>();
    const [processing, setProcessing] = useState(false);

    const close = () => {
        setTyped('');
        setError(undefined);
        onClose();
    };

    return (
        <ConfirmDialog
            open={row !== null}
            onOpenChange={(open) => !open && close()}
            title={t('db.delete_student')}
            description={t('db.delete_student_text', {
                number: row?.manage?.confirm ?? '',
            })}
            confirmLabel={t('db.delete_student')}
            cancelLabel={t('db.cancel')}
            destructive
            processing={processing}
            onConfirm={() =>
                router.delete(admin.database.destroy.url('users'), {
                    data: {
                        key: row?.manage?.student_key,
                        confirm: typed,
                        stay: true,
                    },
                    preserveScroll: true,
                    onStart: () => setProcessing(true),
                    onFinish: () => setProcessing(false),
                    onError: (errors) =>
                        setError(errors.confirm ?? errors.database),
                    onSuccess: () => {
                        toast.success(t('admin.student_deleted'));
                        close();
                    },
                })
            }
            body={
                <Field
                    id="confirm-student-delete"
                    label={t('db.confirm_label')}
                    error={error}
                >
                    <Input
                        id="confirm-student-delete"
                        dir="ltr"
                        inputMode="numeric"
                        autoComplete="off"
                        value={typed}
                        onChange={(event) => setTyped(event.target.value)}
                    />
                </Field>
            }
        />
    );
}

export default function AdminApplications({
    applications,
    decisions,
    filters,
    periods,
    statuses,
}: Props) {
    const { t } = useTrans();
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [selection, setSelection] = useState<ReadonlySet<string>>(new Set());
    const [selectionPage, setSelectionPage] = useState(
        applications.current_page,
    );
    const [deciding, setDeciding] = useState(false);
    const canDecide = decisions.length > 0;

    // Nothing stays ticked out of sight: another page starts with no selection,
    // and rows a search took off the list do not count.
    if (selectionPage !== applications.current_page) {
        setSelectionPage(applications.current_page);
        setSelection(new Set());
    }

    const selected = applications.data
        .map((row) => row.uuid)
        .filter((uuid) => selection.has(uuid));
    const allSelected =
        selected.length > 0 && selected.length === applications.data.length;

    const toggle = (uuid: string, checked: boolean) => {
        const next = new Set(selected);

        if (checked) {
            next.add(uuid);
        } else {
            next.delete(uuid);
        }

        setSelection(next);
    };

    const decide = (target: ApplicationStatus) =>
        router.post(
            admin.applications.decisions.url(),
            { target, applications: selected },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setDeciding(true),
                onFinish: () => setDeciding(false),
                onError: (errors) => toast.error(Object.values(errors)[0]),
                onSuccess: ({ flash }) => {
                    const result = flash.decision;

                    // Rows ticked while this was saving stay ticked.
                    setSelection(
                        (current) =>
                            new Set(
                                [...current].filter(
                                    (uuid) => !selected.includes(uuid),
                                ),
                            ),
                    );

                    if (result && result.changed > 0) {
                        toast.success(
                            t('admin.decision_saved', {
                                status: result.status,
                                count: result.changed,
                            }),
                        );
                    }

                    if (result && result.unchanged > 0) {
                        toast.warning(
                            t('admin.decision_unchanged', {
                                status: result.status,
                                count: result.unchanged,
                            }),
                        );
                    }
                },
            },
        );

    const showActions = applications.data.some(
        (row) => row.can_edit || row.manage !== null,
    );
    const { search, setSearch, urlFor, visit, tableArea } = useListQuery({
        url: admin.applications.index.url,
        filters,
        paginator: applications,
    });

    setLayoutProps({
        breadcrumbs: [
            { title: t('nav.applications'), href: admin.applications.index() },
        ],
    });

    // Links from the dashboard and the cycles page open the list filtered.
    const statusLabel = statuses.find(
        (status) => status.value === filters.status,
    )?.label;
    const periodLabel = periods.find(
        (period) => String(period.id) === String(filters.period),
    )?.name;
    const activeFilters = [
        {
            name: 'status',
            label: statusLabel && `${t('applications.status')}: ${statusLabel}`,
        },
        {
            name: 'assigned',
            label:
                filters.assigned === 'me'
                    ? t('admin.assigned_to_me')
                    : filters.assigned === 'unassigned'
                      ? t('admin.unassigned')
                      : undefined,
        },
        { name: 'period', label: periodLabel },
    ].filter((filter) => filter.label);

    return (
        <>
            <Head title={t('nav.applications')} />

            <DeleteStudentDialog
                row={deleting}
                onClose={() => setDeleting(null)}
            />

            <ListHeader
                search={search}
                searchAutoFocus
                compactSearch
                searchSlot="end"
                onSearchChange={setSearch}
                onSearchSubmit={() => visit({ q: search.trim(), page: 1 })}
                placeholder={t('admin.search_placeholder')}
            >
                {canDecide && (
                    <StatusToolbar
                        decisions={decisions}
                        disabled={selected.length === 0 || deciding}
                        onDecide={decide}
                        className="hidden xl:flex"
                    />
                )}
            </ListHeader>

            <div className="mx-auto flex min-h-0 w-full max-w-6xl flex-1 flex-col gap-3 p-4 sm:p-6">
                <h1 className="sr-only">{t('nav.applications')}</h1>

                {canDecide && (
                    <StatusToolbar
                        decisions={decisions}
                        disabled={selected.length === 0 || deciding}
                        onDecide={decide}
                        className="flex flex-wrap xl:hidden"
                    />
                )}

                {activeFilters.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2">
                        {activeFilters.map((filter) => (
                            <Button
                                key={filter.name}
                                type="button"
                                variant="outline"
                                size="sm"
                                className="h-7 rounded-full text-xs"
                                onClick={() =>
                                    visit({ [filter.name]: '', page: 1 })
                                }
                                aria-label={`${t('admin.remove_filter')}: ${filter.label}`}
                            >
                                {filter.label}
                                <X aria-hidden />
                            </Button>
                        ))}
                    </div>
                )}

                <div ref={tableArea} className="min-h-0 flex-1">
                    {applications.data.length === 0 ? (
                        <EmptyState
                            icon={Inbox}
                            title={t('admin.no_results')}
                        />
                    ) : (
                        <DataTableFrame className="examis-data-table--plain max-h-full">
                            <table className="min-w-[44rem] [&_td]:whitespace-nowrap">
                                <caption className="sr-only">
                                    {t('nav.applications')}
                                </caption>
                                <thead>
                                    <tr>
                                        {canDecide && (
                                            <th
                                                scope="col"
                                                className="w-10 text-center!"
                                            >
                                                <Checkbox
                                                    className="size-5 border-white/70 bg-white/10 align-middle"
                                                    checked={
                                                        allSelected
                                                            ? true
                                                            : selected.length >
                                                                0
                                                              ? 'indeterminate'
                                                              : false
                                                    }
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        setSelection(
                                                            new Set(
                                                                checked === true
                                                                    ? applications.data.map(
                                                                          (
                                                                              row,
                                                                          ) =>
                                                                              row.uuid,
                                                                      )
                                                                    : [],
                                                            ),
                                                        )
                                                    }
                                                    aria-label={t(
                                                        'admin.select_all',
                                                    )}
                                                    data-test="select-all"
                                                />
                                            </th>
                                        )}
                                        <th
                                            scope="col"
                                            className="w-12 text-center!"
                                        >
                                            {t('admin.serial')}
                                        </th>
                                        <th scope="col">
                                            {t('student.student_number')}
                                        </th>
                                        <th scope="col">
                                            {t('admin.student_full_name')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="text-center!"
                                        >
                                            {t('applications.status')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="text-center!"
                                        >
                                            {t('auth.mobile')}
                                        </th>
                                        <th
                                            scope="col"
                                            className="text-center!"
                                        >
                                            {t('admin.preview')}
                                        </th>
                                        {showActions && (
                                            <th
                                                scope="col"
                                                className="text-center!"
                                            >
                                                {t('admin.actions')}
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody>
                                    {applications.data.map((row, index) => (
                                        <tr
                                            key={row.uuid}
                                            aria-selected={
                                                canDecide
                                                    ? selection.has(row.uuid)
                                                    : undefined
                                            }
                                            className="aria-selected:bg-primary/10!"
                                        >
                                            {canDecide && (
                                                <td className="text-center!">
                                                    <Checkbox
                                                        className="size-5 align-middle"
                                                        checked={selection.has(
                                                            row.uuid,
                                                        )}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            toggle(
                                                                row.uuid,
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                        aria-label={t(
                                                            'admin.select_row',
                                                            {
                                                                name:
                                                                    row.full_name_ar ??
                                                                    '',
                                                            },
                                                        )}
                                                        data-test={`select-${row.student_number}`}
                                                    />
                                                </td>
                                            )}
                                            <td className="text-center! text-muted-foreground tabular-nums">
                                                {(applications.from ?? 1) +
                                                    index}
                                            </td>
                                            <td>
                                                <Link
                                                    href={admin.applications.show(
                                                        row.uuid,
                                                    )}
                                                    className="tabular-nums hover:underline"
                                                    dir="ltr"
                                                >
                                                    <Highlight
                                                        text={
                                                            row.student_number ===
                                                            null
                                                                ? '—'
                                                                : String(
                                                                      row.student_number,
                                                                  )
                                                        }
                                                        query={filters.q}
                                                    />
                                                </Link>
                                            </td>
                                            <td>
                                                <Highlight
                                                    text={row.full_name_ar}
                                                    query={filters.q}
                                                />
                                            </td>
                                            <td
                                                className={cn(
                                                    'text-center!',
                                                    statusSurface(row.status),
                                                )}
                                            >
                                                <span
                                                    data-test={`status-${row.student_number}`}
                                                >
                                                    <StatusBadge
                                                        status={row.status}
                                                        label={row.status_label}
                                                        variant="plain"
                                                        className="text-sm"
                                                    />
                                                </span>
                                            </td>
                                            <td
                                                className="text-center! tabular-nums"
                                                dir="ltr"
                                            >
                                                {row.phone ?? '—'}
                                            </td>
                                            <td className="text-center!">
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <a
                                                        href={admin.applications.receipt.url(
                                                            row.uuid,
                                                        )}
                                                        target="_blank"
                                                        rel="noopener"
                                                        data-test={`preview-${row.student_number}`}
                                                    >
                                                        <Eye aria-hidden />
                                                        {t('admin.preview')}
                                                    </a>
                                                </Button>
                                            </td>
                                            {showActions && (
                                                <td className="text-center!">
                                                    <div className="flex items-center justify-center gap-1">
                                                        {row.can_edit && (
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={admin.applications.edit(
                                                                        row.uuid,
                                                                    )}
                                                                    data-test="edit-application"
                                                                >
                                                                    <Pencil
                                                                        aria-hidden
                                                                    />
                                                                    {t(
                                                                        'admin.edit',
                                                                    )}
                                                                </Link>
                                                            </Button>
                                                        )}
                                                        {row.manage && (
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="text-destructive hover:text-destructive"
                                                                onClick={() =>
                                                                    setDeleting(
                                                                        row,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2
                                                                    aria-hidden
                                                                />
                                                                {t(
                                                                    'admin.delete_student',
                                                                )}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </DataTableFrame>
                    )}
                </div>

                <NumberedPagination
                    current={applications.current_page}
                    last={applications.last_page}
                    hrefFor={(page) => urlFor({ page })}
                />
            </div>
        </>
    );
}
