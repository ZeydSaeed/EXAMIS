import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { ApplyHeader } from '@/components/examis/apply-header';
import { BrandBackdrop } from '@/components/examis/brand-backdrop';
import {
    EMPTY_STUDENT,
    StudentEntryFields,
} from '@/components/examis/student-entry-fields';
import type { EntryBranch } from '@/components/examis/student-entry-fields';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import apply from '@/routes/apply';
import type { ReferenceOption } from '@/types';

type Props = {
    period: { name: string; academic_year: string } | null;
    branches: EntryBranch[];
    selected: { branch_code: string | null; category_code: string | null };
    options: { governorates: ReferenceOption[] };
    saved: {
        reference: string;
        student_number: number | null;
        name: string | null;
    } | null;
};

/**
 * Student data entry, open to anyone and on one page: the branch and
 * specialization, the personal details, the last school and the phone number, then Save,
 * which submits the application. The branch and specialization stay chosen
 * for the next student; everything else is emptied.
 */
export default function StudentEntry({
    period,
    branches,
    selected,
    options,
    saved,
}: Props) {
    const { t } = useTrans();
    const form = useForm({
        branch_code: selected.branch_code ?? '',
        category_code: selected.category_code ?? '',
        ...EMPTY_STUDENT,
    });

    const canEnter = period !== null && branches.length > 0;

    const save = (event: FormEvent) => {
        event.preventDefault();

        form.post(apply.specialization.store.url(), {
            preserveScroll: 'errors',
            onSuccess: () => {
                form.setData((data) => ({
                    ...EMPTY_STUDENT,
                    branch_code: data.branch_code,
                    category_code: data.category_code,
                }));
                form.clearErrors();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            },
        });
    };

    return (
        <>
            <Head title={t('apply.entry_title')} />

            <div className="relative isolate flex min-h-svh flex-col overflow-hidden bg-[var(--examis-pearl)] text-[var(--examis-navy)] dark:bg-[#0a1230] dark:text-white">
                <BrandBackdrop />

                <ApplyHeader />

                <main className="mx-auto w-full max-w-3xl flex-1 px-4 pt-8 pb-32 sm:px-6 sm:pt-12">
                    <div className="mb-6 space-y-1 motion-safe:animate-[start-rise_0.6s_ease-out_both]">
                        <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                            {t('apply.entry_title')}
                        </h1>
                        <p className="text-sm text-[var(--examis-navy)]/70 dark:text-white/65">
                            {period
                                ? `${period.name} (${period.academic_year})`
                                : t('apply.no_open_period')}
                        </p>
                    </div>

                    {saved && (
                        <div
                            role="status"
                            className="mb-6 flex items-start gap-3 rounded-2xl border border-[var(--examis-green)]/40 bg-[var(--examis-green)]/10 p-4 text-sm dark:border-emerald-300/30 dark:bg-emerald-400/10"
                            data-test="entry-saved"
                        >
                            <CheckCircle2
                                className="mt-0.5 size-5 shrink-0 text-[var(--examis-green)] dark:text-emerald-300"
                                aria-hidden
                            />
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    {t('apply.entry_saved', {
                                        name: saved.name ?? '',
                                    })}
                                </p>
                                {saved.student_number !== null && (
                                    <p>
                                        {t('apply.student_number')}:{' '}
                                        <bdi
                                            className="font-semibold"
                                            data-test="saved-student-number"
                                        >
                                            {saved.student_number}
                                        </bdi>
                                    </p>
                                )}
                                <p>
                                    {t('apply.reference_number')}:{' '}
                                    <bdi
                                        className="font-semibold"
                                        data-test="saved-reference"
                                    >
                                        {saved.reference}
                                    </bdi>
                                </p>
                            </div>
                        </div>
                    )}

                    {canEnter && (
                        <form
                            id="student-entry"
                            onSubmit={save}
                            noValidate
                            className="space-y-6"
                        >
                            <StudentEntryFields
                                form={form}
                                branches={branches}
                                governorates={options.governorates}
                                sectionClassName="grid gap-5 rounded-3xl border border-white/60 bg-white/75 p-5 shadow-[var(--examis-navy)]/5 shadow-xl backdrop-blur-md sm:grid-cols-2 sm:p-6 dark:border-white/10 dark:bg-white/5"
                            />
                        </form>
                    )}
                </main>

                {/* Save, always in reach at the bottom. */}
                {canEnter && (
                    <div className="fixed inset-x-0 bottom-0 z-10 border-t border-[var(--examis-navy)]/10 bg-white/85 backdrop-blur-lg dark:border-white/10 dark:bg-[#0a1230]/85">
                        <div className="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-4 sm:px-6">
                            <p
                                className="text-sm text-destructive"
                                aria-live="polite"
                            >
                                {form.hasErrors && t('apply.entry_errors')}
                            </p>
                            <Button
                                type="submit"
                                form="student-entry"
                                size="lg"
                                disabled={form.processing}
                                className="px-10 shadow-lg"
                                data-test="entry-save"
                            >
                                {form.processing ? (
                                    <Spinner />
                                ) : (
                                    <Save className="size-4" aria-hidden />
                                )}
                                {t('apply.save')}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
