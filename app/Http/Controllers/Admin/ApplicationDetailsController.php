<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Applications\UpdateStudentEntry;
use App\Enums\ReferenceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\UpdateStudentEntryRequest;
use App\Jobs\WarmApplicationForm;
use App\Models\Application;
use App\Services\Applications\OpenPeriodChoices;
use App\Services\ReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrators and supervisors correct a student's details on the same
 * form as the data entry page. The student number is shown, never edited.
 */
class ApplicationDetailsController extends Controller
{
    public function edit(Application $application, OpenPeriodChoices $choices, ReferenceData $referenceData): Response
    {
        Gate::authorize('editDetails', $application);

        $application->load('user:id,student_number', 'examPeriod');

        return Inertia::render('admin/applications/edit', [
            'application' => [
                'uuid' => $application->uuid,
                'student_number' => $application->user->student_number,
                'reference_number' => $application->reference_number,
                'lock_version' => $application->lock_version,
                'form' => [
                    'branch_code' => $application->branch_code ?? '',
                    'category_code' => $application->category_code ?? '',
                    'student_name' => $application->student_name ?? '',
                    'father_name' => $application->father_name ?? '',
                    'grandfather_name' => $application->grandfather_name ?? '',
                    'great_grandfather_name' => $application->great_grandfather_name ?? '',
                    'mother_first_name' => $application->mother_first_name ?? '',
                    'mother_father_name' => $application->mother_father_name ?? '',
                    'mother_grandfather_name' => $application->mother_grandfather_name ?? '',
                    'birth_date' => $application->birth_date?->format('Y-m-d'),
                    'birth_place_code' => $application->birth_place_code ?? '',
                    'birth_place_other' => $application->birth_place_other ?? '',
                    'gender' => $application->gender->value ?? '',
                    'school_name' => $application->school_name ?? '',
                    'phone' => $application->phone ?? '',
                ],
            ],
            'branches' => $choices->branches($application->examPeriod),
            'governorates' => $referenceData->items(ReferenceType::Governorate),
        ]);
    }

    public function update(UpdateStudentEntryRequest $request, Application $application, UpdateStudentEntry $update): RedirectResponse
    {
        $validated = $request->validated();
        $update->handle($application, $validated, (int) $validated['lock_version'], $request->user());

        // The printed form follows the corrected details.
        WarmApplicationForm::dispatch($application->id, app()->getLocale());

        return to_route('admin.applications.edit', $application);
    }
}
