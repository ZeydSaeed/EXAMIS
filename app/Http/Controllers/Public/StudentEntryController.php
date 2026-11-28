<?php

namespace App\Http\Controllers\Public;

use App\Actions\Applications\RecordStudentEntry;
use App\Enums\ReferenceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\StudentEntryRequest;
use App\Jobs\WarmApplicationForm;
use App\Services\Applications\OpenPeriodChoices;
use App\Services\ReferenceData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The student data entry page, open to anyone: the branch and
 * specialization, the personal details and the contact details on one
 * page, and Save submits the application. The chosen branch and
 * specialization stay selected for the next student until changed.
 */
class StudentEntryController extends Controller
{
    /** The last branch and specialization saved from this browser. */
    public const SESSION_KEY = 'entry.choice';

    public function show(Request $request, OpenPeriodChoices $choices, ReferenceData $referenceData): Response
    {
        $period = $choices->period();
        $choice = $request->session()->get(self::SESSION_KEY);
        $choice = is_array($choice) ? $choice : [];

        return Inertia::render('apply/specialization', [
            'period' => $period !== null ? [
                'name' => $period->localizedName(),
                'academic_year' => $period->academic_year,
            ] : null,
            'branches' => $period !== null ? $choices->branches($period) : [],
            'selected' => [
                'branch_code' => $choice['branch_code'] ?? null,
                'category_code' => $choice['category_code'] ?? null,
            ],
            'options' => [
                'governorates' => $referenceData->items(ReferenceType::Governorate),
            ],
            'saved' => $request->session()->get('entry.saved'),
        ]);
    }

    public function store(StudentEntryRequest $request, RecordStudentEntry $record): RedirectResponse
    {
        $validated = $request->validated();
        $application = $record->handle($request->period(), $validated);

        // Staff print the form later; build it now, off the request.
        WarmApplicationForm::dispatch($application->id, app()->getLocale());

        $request->session()->put(self::SESSION_KEY, [
            'branch_code' => $validated['branch_code'],
            'category_code' => $validated['category_code'],
        ]);

        return to_route('apply.specialization')->with('entry.saved', [
            'reference' => $application->reference_number,
            'student_number' => $application->user->student_number,
            'name' => $application->full_name_ar,
        ]);
    }
}
