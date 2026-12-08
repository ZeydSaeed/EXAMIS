<?php

namespace App\Http\Requests\Applications;

use App\Models\Application;
use App\Models\ExamPeriod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * Staff correcting a student's details: the same fields and rules as the
 * data entry page, checked against the application's own period (which may
 * have closed since), plus the version the form was opened at.
 */
class UpdateStudentEntryRequest extends StudentEntryRequest
{
    public function authorize(): bool
    {
        Gate::authorize('editDetails', $this->application());

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }

    public function period(): ExamPeriod
    {
        return $this->application()->examPeriod;
    }

    public function application(): Application
    {
        /** @var Application */
        return $this->route('application');
    }
}
