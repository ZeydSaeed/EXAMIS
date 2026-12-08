import type { InertiaFormProps } from '@inertiajs/react';
import { DatePartsInput } from '@/components/examis/date-parts-input';
import { describedBy, Field, selectClassName } from '@/components/examis/field';
import { Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import type { ReferenceOption } from '@/types';

export type EntryBranch = {
    code: string;
    name: string;
    specializations: { code: string; name: string }[];
};

/** A place of birth outside the governorate list. */
const OTHER_CODE = 'OTHER';

/** One student's details, empty. */
export const EMPTY_STUDENT = {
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
    school_name: '',
    phone: '',
};

export type StudentEntryData = typeof EMPTY_STUDENT & {
    branch_code: string;
    category_code: string;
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

/**
 * The student data entry fields: branch and specialization, the personal
 * details, the last school and the phone number. Shared by the public data
 * entry page and the staff edit page, so both stay the same form.
 */
export function StudentEntryFields<T extends StudentEntryData>({
    form,
    branches,
    governorates,
    sectionClassName,
}: {
    form: InertiaFormProps<T>;
    branches: EntryBranch[];
    governorates: ReferenceOption[];
    sectionClassName: string;
}) {
    const { t, locale } = useTrans();
    // The shared fields only; the page may add its own (lock_version).
    const entry = form as unknown as InertiaFormProps<StudentEntryData>;
    const branch = branches.find(
        (item) => item.code === entry.data.branch_code,
    );
    const optionName = (option: ReferenceOption) =>
        locale === 'en' ? option.name_en : option.name_ar;

    const input = (
        field: StudentField,
        props: Partial<React.ComponentProps<typeof Input>> = {},
    ) => (
        <Input
            id={field}
            name={field}
            value={entry.data[field]}
            onChange={(event) =>
                entry.setData(
                    field,
                    NAME_FIELDS.includes(field)
                        ? event.target.value.trimStart()
                        : event.target.value,
                )
            }
            aria-invalid={entry.errors[field] ? true : undefined}
            aria-describedby={describedBy(
                field,
                undefined,
                entry.errors[field],
            )}
            {...props}
        />
    );

    const nameField = (field: StudentField) => (
        <Field
            key={field}
            id={field}
            label={t(`fields.${field}`)}
            error={entry.errors[field]}
            required
        >
            {input(field, { lang: 'ar', dir: 'rtl' })}
        </Field>
    );

    return (
        <>
            <section
                aria-label={t('apply.your_choice')}
                className={sectionClassName}
            >
                <Field
                    id="branch_code"
                    label={t('apply.branch')}
                    error={entry.errors.branch_code}
                    required
                >
                    <select
                        id="branch_code"
                        className={cn(selectClassName, 'h-11')}
                        value={entry.data.branch_code}
                        onChange={(event) =>
                            entry.setData((data) => ({
                                ...data,
                                branch_code: event.target.value,
                                category_code: '',
                            }))
                        }
                        aria-invalid={
                            entry.errors.branch_code ? true : undefined
                        }
                        data-test="branch-select"
                    >
                        <option value="">{t('apply.choose_branch')}</option>
                        {branches.map((item) => (
                            <option key={item.code} value={item.code}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    id="category_code"
                    label={t('apply.specialization')}
                    error={entry.errors.category_code}
                    required
                >
                    <select
                        id="category_code"
                        className={cn(selectClassName, 'h-11')}
                        value={entry.data.category_code}
                        disabled={!branch}
                        onChange={(event) =>
                            entry.setData('category_code', event.target.value)
                        }
                        aria-invalid={
                            entry.errors.category_code ? true : undefined
                        }
                        data-test="specialization-select"
                    >
                        <option value="">
                            {branch
                                ? t('apply.choose_specialization')
                                : t('apply.choose_branch_first')}
                        </option>
                        {branch?.specializations.map((item) => (
                            <option key={item.code} value={item.code}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
            </section>

            <section
                aria-label={t('applicant.steps.personal')}
                className={sectionClassName}
            >
                {NAME_FIELDS.map(nameField)}
                <Field
                    id="birth_date"
                    label={t('fields.birth_date')}
                    error={entry.errors.birth_date}
                    required
                >
                    {/* Years as the server allows: over 10, born after 1940. */}
                    <DatePartsInput
                        id="birth_date"
                        value={entry.data.birth_date}
                        onChange={(value) => entry.setData('birth_date', value)}
                        fromYear={new Date().getFullYear() - 10}
                        toYear={1941}
                        invalid={!!entry.errors.birth_date}
                        describedBy={describedBy(
                            'birth_date',
                            undefined,
                            entry.errors.birth_date,
                        )}
                    />
                </Field>
                <Field
                    id="birth_place_code"
                    label={t('fields.birth_place')}
                    error={entry.errors.birth_place_code}
                    required
                >
                    <select
                        id="birth_place_code"
                        name="birth_place_code"
                        className={selectClassName}
                        value={entry.data.birth_place_code}
                        onChange={(event) =>
                            entry.setData((data) => ({
                                ...data,
                                birth_place_code: event.target.value,
                                birth_place_other: '',
                            }))
                        }
                        aria-invalid={
                            entry.errors.birth_place_code ? true : undefined
                        }
                        aria-describedby={describedBy(
                            'birth_place_code',
                            undefined,
                            entry.errors.birth_place_code,
                        )}
                        data-test="birth-place"
                    >
                        <option value="">{t('common.choose')}</option>
                        {governorates.map((item) => (
                            <option key={item.code} value={item.code}>
                                {optionName(item)}
                            </option>
                        ))}
                        <option value={OTHER_CODE}>
                            {t('fields.birth_place_other_option')}
                        </option>
                    </select>
                </Field>
                {entry.data.birth_place_code === OTHER_CODE && (
                    <Field
                        id="birth_place_other"
                        label={t('fields.birth_place_other')}
                        error={entry.errors.birth_place_other}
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
                    error={entry.errors.gender}
                    required
                >
                    <select
                        id="gender"
                        name="gender"
                        className={selectClassName}
                        value={entry.data.gender}
                        onChange={(event) =>
                            entry.setData('gender', event.target.value)
                        }
                        aria-invalid={entry.errors.gender ? true : undefined}
                        aria-describedby={describedBy(
                            'gender',
                            undefined,
                            entry.errors.gender,
                        )}
                    >
                        <option value="">{t('common.choose')}</option>
                        <option value="male">{t('fields.male')}</option>
                        <option value="female">{t('fields.female')}</option>
                    </select>
                </Field>
            </section>

            <section
                aria-label={t('applicant.steps.contact')}
                className={sectionClassName}
            >
                <Field
                    id="school_name"
                    label={t('fields.school_name')}
                    error={entry.errors.school_name}
                    required
                >
                    {input('school_name')}
                </Field>
                <Field
                    id="phone"
                    label={t('fields.phone')}
                    error={entry.errors.phone}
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
        </>
    );
}
