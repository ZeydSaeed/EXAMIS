import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { ApplyHeader } from '@/components/examis/apply-header';
import { BrandBackdrop } from '@/components/examis/brand-backdrop';
import { DatePartsInput } from '@/components/examis/date-parts-input';
import { describedBy, Field, selectClassName } from '@/components/examis/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import apply from '@/routes/apply';
import type { ReferenceOption } from '@/types';

type Branch = {
    code: string;
    name: string;
    specializations: { code: string; name: string }[];
};

type Props = {
    period: { name: string; academic_year: string } | null;
    branches: Branch[];
    selected: { branch_code: string | null; category_code: string | null };
    options: { governorates: ReferenceOption[] };
    saved: {
        reference: string;
        student_number: number | null;
        name: string | null;
    } | null;
};

/** A place of birth outside the governorate list. */
const OTHER_CODE = 'OTHER';

/** One student's details; emptied after each save. */
const EMPTY_STUDENT = {
    student_name: '',
    father_name: '',
    grandfather_name: '',
    great_grandfather_name: '',
    mother_first_name: '',
    mother_father_name: '',
    mother_grandfather_name: '',
    birth_date: null as string | null,
    birth_place_code: '',
    birth_place_other: '',
    gender: '',
    district: '',
    mahalla: '',
    alley: '',
    house_number: '',
    phone: '',
};

type StudentField = Exclude<keyof typeof EMPTY_STUDENT, 'birth_date'>;

const NAME_FIELDS: StudentField[] = [
    'student_name',
    'father_name',
    'grandfather_name',
    'great_grandfather_name',
    'mother_first_name',
    'mother_father_name',
    'mother_grandfather_name',
];

const ADDRESS_NUMBERS: StudentField[] = ['mahalla', 'alley', 'house_number'];

/**
 * Student data entry, open to anyone and on one page: the branch and
 * specialization, the personal details and the contact details, then Save,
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
    const { t, locale } = useTrans();
    const form = useForm({
        branch_code: selected.branch_code ?? '',
        category_code: selected.category_code ?? '',
        ...EMPTY_STUDENT,
    });

    const branch = branches.find((item) => item.code === form.data.branch_code);
    const canEnter = period !== null && branches.length > 0;
    const optionName = (option: ReferenceOption) =>
        locale === 'en' ? option.name_en : option.name_ar;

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

    const input = (
        field: StudentField,
        props: Partial<React.ComponentProps<typeof Input>> = {},
    ) => (
        <Input
            id={field}
            name={field}
            value={form.data[field]}
            onChange={(event) =>
                form.setData(
                    field,
                    NAME_FIELDS.includes(field)
                        ? event.target.value.trimStart()
                        : event.target.value,
                )
            }
            aria-invalid={form.errors[field] ? true : undefined}
            aria-describedby={describedBy(field, undefined, form.errors[field])}
            {...props}
        />
    );

    const nameField = (field: StudentField) => (
        <Field
            key={field}
            id={field}
            label={t(`fields.${field}`)}
            error={form.errors[field]}
            required
        >
            {input(field, { lang: 'ar', dir: 'rtl' })}
        </Field>
    );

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
                            <section
                                aria-label={t('apply.your_choice')}
                                className="grid gap-5 rounded-3xl border border-white/60 bg-white/75 p-5 shadow-[var(--examis-navy)]/5 shadow-xl backdrop-blur-md sm:grid-cols-2 sm:p-6 dark:border-white/10 dark:bg-white/5"
                            >
                                <Field
                                    id="branch_code"
                                    label={t('apply.branch')}
                                    error={form.errors.branch_code}
                                    required
                                >
                                    <select
                                        id="branch_code"
                                        className={cn(selectClassName, 'h-11')}
                                        value={form.data.branch_code}
                                        onChange={(event) =>
                                            form.setData((data) => ({
                                                ...data,
                                                branch_code: event.target.value,
                                                category_code: '',
                                            }))
                                        }
                                        aria-invalid={
                                            form.errors.branch_code
                                                ? true
                                                : undefined
                                        }
                                        data-test="branch-select"
                                    >
                                        <option value="">
                                            {t('apply.choose_branch')}
                                        </option>
                                        {branches.map((item) => (
                                            <option
                                                key={item.code}
                                                value={item.code}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    id="category_code"
                                    label={t('apply.specialization')}
                                    error={form.errors.category_code}
                                    required
                                >
                                    <select
                                        id="category_code"
                                        className={cn(selectClassName, 'h-11')}
                                        value={form.data.category_code}
                                        disabled={!branch}
                                        onChange={(event) =>
                                            form.setData(
                                                'category_code',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            form.errors.category_code
                                                ? true
                                                : undefined
                                        }
                                        data-test="specialization-select"
                                    >
                                        <option value="">
                                            {branch
                                                ? t(
                                                      'apply.choose_specialization',
                                                  )
                                                : t(
                                                      'apply.choose_branch_first',
                                                  )}
                                        </option>
                                        {branch?.specializations.map((item) => (
                                            <option
                                                key={item.code}
                                                value={item.code}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            </section>

                            <section
                                aria-label={t('applicant.steps.personal')}
                                className="grid gap-5 rounded-3xl border border-white/60 bg-white/75 p-5 shadow-[var(--examis-navy)]/5 shadow-xl backdrop-blur-md sm:grid-cols-2 sm:p-6 dark:border-white/10 dark:bg-white/5"
                            >
                                {NAME_FIELDS.map(nameField)}
                                <Field
                                    id="birth_date"
                                    label={t('fields.birth_date')}
                                    error={form.errors.birth_date}
                                    required
                                >
                                    {/* Years as the server allows: over 10, born after 1940. */}
                                    <DatePartsInput
                                        id="birth_date"
                                        value={form.data.birth_date}
                                        onChange={(value) =>
                                            form.setData('birth_date', value)
                                        }
                                        fromYear={new Date().getFullYear() - 10}
                                        toYear={1941}
                                        invalid={!!form.errors.birth_date}
                                        describedBy={describedBy(
                                            'birth_date',
                                            undefined,
                                            form.errors.birth_date,
                                        )}
                                    />
                                </Field>
                                <Field
                                    id="birth_place_code"
                                    label={t('fields.birth_place')}
                                    error={form.errors.birth_place_code}
                                    required
                                >
                                    <select
                                        id="birth_place_code"
                                        name="birth_place_code"
                                        className={selectClassName}
                                        value={form.data.birth_place_code}
                                        onChange={(event) =>
                                            form.setData((data) => ({
                                                ...data,
                                                birth_place_code:
                                                    event.target.value,
                                                birth_place_other: '',
                                            }))
                                        }
                                        aria-invalid={
                                            form.errors.birth_place_code
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy(
                                            'birth_place_code',
                                            undefined,
                                            form.errors.birth_place_code,
                                        )}
                                        data-test="birth-place"
                                    >
                                        <option value="">
                                            {t('common.choose')}
                                        </option>
                                        {options.governorates.map((item) => (
                                            <option
                                                key={item.code}
                                                value={item.code}
                                            >
                                                {optionName(item)}
                                            </option>
                                        ))}
                                        <option value={OTHER_CODE}>
                                            {t(
                                                'fields.birth_place_other_option',
                                            )}
                                        </option>
                                    </select>
                                </Field>
                                {form.data.birth_place_code === OTHER_CODE && (
                                    <Field
                                        id="birth_place_other"
                                        label={t('fields.birth_place_other')}
                                        error={form.errors.birth_place_other}
                                        required
                                        className="sm:col-span-2"
                                    >
                                        {input('birth_place_other', {
                                            autoFocus: true,
                                        })}
                                    </Field>
                                )}
                                <Field
                                    id="gender"
                                    label={t('fields.gender')}
                                    error={form.errors.gender}
                                    required
                                >
                                    <select
                                        id="gender"
                                        name="gender"
                                        className={selectClassName}
                                        value={form.data.gender}
                                        onChange={(event) =>
                                            form.setData(
                                                'gender',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            form.errors.gender
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={describedBy(
                                            'gender',
                                            undefined,
                                            form.errors.gender,
                                        )}
                                    >
                                        <option value="">
                                            {t('common.choose')}
                                        </option>
                                        <option value="male">
                                            {t('fields.male')}
                                        </option>
                                        <option value="female">
                                            {t('fields.female')}
                                        </option>
                                    </select>
                                </Field>
                            </section>

                            <section
                                aria-label={t('applicant.steps.contact')}
                                className="grid gap-5 rounded-3xl border border-white/60 bg-white/75 p-5 shadow-[var(--examis-navy)]/5 shadow-xl backdrop-blur-md sm:grid-cols-2 sm:p-6 dark:border-white/10 dark:bg-white/5"
                            >
                                <Field
                                    id="governorate"
                                    label={t('fields.governorate')}
                                >
                                    <Input
                                        id="governorate"
                                        value={t('fields.karbala')}
                                        readOnly
                                        className="bg-muted"
                                    />
                                </Field>
                                <Field
                                    id="district"
                                    label={t('fields.district')}
                                    error={form.errors.district}
                                    required
                                >
                                    {input('district')}
                                </Field>
                                {ADDRESS_NUMBERS.map((field) => (
                                    <Field
                                        key={field}
                                        id={field}
                                        label={t(`fields.${field}`)}
                                        error={form.errors[field]}
                                    >
                                        {input(field, {
                                            dir: 'ltr',
                                            inputMode: 'numeric',
                                            placeholder: t('common.optional'),
                                            className:
                                                'rtl:placeholder:text-right',
                                        })}
                                    </Field>
                                ))}
                                <Field
                                    id="phone"
                                    label={t('fields.phone')}
                                    error={form.errors.phone}
                                    required
                                >
                                    {input('phone', {
                                        type: 'tel',
                                        dir: 'ltr',
                                        inputMode: 'tel',
                                        autoComplete: 'off',
                                        placeholder: '07XXXXXXXXX',
                                        className: 'rtl:text-right',
                                    })}
                                </Field>
                            </section>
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
