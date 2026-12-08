import { Head, Link, setLayoutProps, useForm } from '@inertiajs/react';
import { ArrowRight, Lock, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { PageContainer, PageHeader } from '@/components/examis/page-header';
import { StudentEntryFields } from '@/components/examis/student-entry-fields';
import type {
    EntryBranch,
    StudentEntryData,
} from '@/components/examis/student-entry-fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import admin from '@/routes/admin';
import type { ReferenceOption } from '@/types';

type Props = {
    application: {
        uuid: string;
        student_number: number | null;
        reference_number: string | null;
        lock_version: number;
        form: StudentEntryData;
    };
    branches: EntryBranch[];
    governorates: ReferenceOption[];
};

/**
 * Staff correct a student's details on the same fields as the data entry
 * page. The student number is shown and stays as it is.
 */
export default function EditApplication({
    application,
    branches,
    governorates,
}: Props) {
    const { t } = useTrans();
    const form = useForm({
        ...application.form,
        lock_version: application.lock_version,
    });

    setLayoutProps({
        breadcrumbs: [
            { title: t('nav.applications'), href: admin.applications.index() },
            {
                title: t('admin.edit_details'),
                href: admin.applications.edit(application.uuid),
            },
        ],
    });

    const save = (event: FormEvent) => {
        event.preventDefault();

        form.put(admin.applications.update.url(application.uuid), {
            preserveScroll: true,
            onSuccess: (page) => {
                const saved = (page.props as unknown as Props).application;
                form.setData('lock_version', saved.lock_version);
                toast.success(t('admin.details_saved'));
            },
        });
    };

    return (
        <>
            <Head title={t('admin.edit_details')} />

            <PageContainer className="max-w-4xl">
                <PageHeader
                    title={t('admin.edit_details')}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={admin.applications.index()}>
                                <ArrowRight
                                    className="ltr:rotate-180"
                                    aria-hidden
                                />
                                {t('admin.back_to_applications')}
                            </Link>
                        </Button>
                    }
                />

                <div className="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border bg-muted/40 p-4 text-sm">
                    <p className="flex items-center gap-2">
                        <Lock
                            className="size-4 text-muted-foreground"
                            aria-hidden
                        />
                        {t('apply.student_number')}:{' '}
                        <bdi
                            className="font-semibold"
                            data-test="edit-student-number"
                        >
                            {application.student_number ?? '-'}
                        </bdi>
                    </p>
                    {application.reference_number && (
                        <p>
                            {t('apply.reference_number')}:{' '}
                            <bdi className="font-semibold">
                                {application.reference_number}
                            </bdi>
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        {t('admin.student_number_fixed')}
                    </p>
                </div>

                <form onSubmit={save} noValidate className="space-y-6">
                    <StudentEntryFields
                        form={form}
                        branches={branches}
                        governorates={governorates}
                        sectionClassName="grid gap-5 rounded-xl border bg-card p-5 sm:grid-cols-2 sm:p-6"
                    />

                    <InputError message={form.errors.lock_version} />

                    <div className="flex items-center justify-end gap-3">
                        <p
                            className="text-sm text-destructive"
                            aria-live="polite"
                        >
                            {form.hasErrors &&
                                !form.errors.lock_version &&
                                t('apply.entry_errors')}
                        </p>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-test="edit-save"
                        >
                            {form.processing ? (
                                <Spinner />
                            ) : (
                                <Save className="size-4" aria-hidden />
                            )}
                            {t('admin.save_details')}
                        </Button>
                    </div>
                </form>
            </PageContainer>
        </>
    );
}
