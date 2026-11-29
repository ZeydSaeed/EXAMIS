<?php

namespace App\Http\Requests\Applications;

use App\Enums\Gender;
use App\Enums\ReferenceType;
use App\Models\Application;
use App\Models\ExamPeriod;
use App\Services\Applications\OpenPeriodChoices;
use App\Services\ReferenceData;
use App\Services\Students\StudentIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The student data entry page: the branch and specialization, and the
 * personal details, last school and phone number of one student, saved
 * and submitted together. Every field is required.
 */
class StudentEntryRequest extends FormRequest
{
    private ?ExamPeriod $period = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $namePart = ['required', 'string', 'min:2', 'max:40', 'regex:/^[\p{Arabic}\s\.\-]+$/u'];
        $governorates = app(ReferenceData::class)->codes(ReferenceType::Governorate);
        $choices = app(OpenPeriodChoices::class);
        $branches = $choices->branches($this->period());

        return [
            'branch_code' => ['required', 'string', Rule::in(array_column($branches, 'code'))],
            'category_code' => ['required', 'string', Rule::in($choices->categoryCodesOf($branches, (string) $this->input('branch_code')))],
            'student_name' => $namePart,
            'father_name' => $namePart,
            'grandfather_name' => $namePart,
            'great_grandfather_name' => $namePart,
            'mother_first_name' => $namePart,
            'mother_father_name' => $namePart,
            'mother_grandfather_name' => $namePart,
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:-10 years', 'after:1940-01-01'],
            'birth_place_code' => ['required', 'string', Rule::in([...$governorates, Application::BIRTH_PLACE_OTHER])],
            'birth_place_other' => [
                Rule::requiredIf($this->input('birth_place_code') === Application::BIRTH_PLACE_OTHER),
                'nullable', 'string', 'min:2', 'max:100',
            ],
            'gender' => ['required', Rule::enum(Gender::class)],
            'school_name' => ['required', 'string', 'min:3', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['category_code.in' => __('applications.errors.specialization_branch')];
    }

    /**
     * The open period the student is entered for. Without one nothing can be
     * saved.
     */
    public function period(): ExamPeriod
    {
        return $this->period ??= app(OpenPeriodChoices::class)->period()
            ?? throw ValidationException::withMessages(['branch_code' => __('ui.apply.no_open_period')]);
    }

    /**
     * Stray spaces are removed and Arabic-Indic digits in the phone number
     * read as digits, so typing on an Arabic keyboard is not rejected.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach ([...Application::NAME_PARTS, ...Application::MOTHER_NAME_PARTS, 'birth_place_other', 'school_name'] as $field) {
            if (is_string($this->input($field))) {
                $normalized[$field] = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        // A written place of birth only goes with "other".
        if ($this->input('birth_place_code') !== Application::BIRTH_PLACE_OTHER) {
            $normalized['birth_place_other'] = null;
        }

        if ($this->has('phone')) {
            $normalized['phone'] = StudentIdentity::normalizePhone(is_string($this->input('phone')) ? $this->input('phone') : null)
                ?? $this->input('phone');
        }

        $this->merge($normalized);
    }
}
