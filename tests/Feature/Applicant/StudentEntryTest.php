<?php

use App\Enums\ApplicationEventType;
use App\Enums\ApplicationStatus;
use App\Enums\Role;
use App\Http\Controllers\Public\StudentEntryController;
use App\Jobs\WarmApplicationForm;
use App\Models\Application;
use App\Models\AuditEvent;
use App\Models\ExamPeriod;
use App\Models\User;
use App\Services\Applications\ReferenceNumberGenerator;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The student data entry page: open to anyone, one page, and Save submits
 * the application to staff at once.
 */
beforeEach(function () {
    seedReferenceData();
});

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function studentEntry(array $changes = []): array
{
    return [
        'branch_code' => 'IND',
        'category_code' => 'IND_ELC',
        'student_name' => 'سجاد',
        'father_name' => 'حيدر',
        'grandfather_name' => 'كاظم',
        'great_grandfather_name' => 'جواد',
        'mother_first_name' => 'زهراء',
        'mother_father_name' => 'مهدي',
        'mother_grandfather_name' => 'كريم',
        'birth_date' => '2006-05-20',
        'birth_place_code' => 'KRB',
        'gender' => 'male',
        'school_name' => 'إعدادية الفردوس للبنين',
        'phone' => '07701234567',
        ...$changes,
    ];
}

test('the start page leads straight to the data entry page', function () {
    $this->get(route('start'))->assertInertia(fn (Assert $page) => $page->component('start'));

    $this->get(route('apply.specialization'))->assertOk();
});

test('the page opens for anyone with the branches, specializations and governorates', function () {
    ExamPeriod::factory()->create();

    $this->get(route('apply.specialization'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('apply/specialization')
        ->where('branches.0.code', 'IND')
        ->has('branches.0.specializations', 6)
        ->has('branches', 6)
        ->has('options.governorates')
        ->where('selected.branch_code', null)
        ->where('saved', null));
});

test('the page still opens when no period is open, with nothing to choose', function () {
    $this->get(route('apply.specialization'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('period', null)
        ->where('branches', []));
});

test('save submits the application to staff with a reference number', function () {
    Queue::fake();
    $period = ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry())
        ->assertRedirect(route('apply.specialization', absolute: false))
        ->assertSessionHasNoErrors();

    $application = Application::query()->sole();

    expect($application->status)->toBe(ApplicationStatus::Submitted)
        ->and($application->exam_period_id)->toBe($period->id)
        ->and(ReferenceNumberGenerator::isWellFormed((string) $application->reference_number))->toBeTrue()
        ->and($application->submitted_at)->not->toBeNull()
        ->and($application->full_name_ar)->toBe('سجاد حيدر كاظم جواد')
        ->and($application->mother_name_ar)->toBe('زهراء مهدي كريم')
        ->and($application->branch_code)->toBe('IND')
        ->and($application->category_code)->toBe('IND_ELC')
        ->and($application->phone)->toBe('07701234567')
        ->and($application->school_name)->toBe('إعدادية الفردوس للبنين')
        ->and($application->district)->toBeNull()
        ->and($application->house_number)->toBeNull()
        ->and($application->events()->pluck('type')->all())->toBe([ApplicationEventType::Created, ApplicationEventType::StatusChanged])
        ->and(AuditEvent::query()->where('action', 'application.submitted')->where('subject_id', $application->id)->exists())->toBeTrue();

    Queue::assertPushed(WarmApplicationForm::class, fn (WarmApplicationForm $job): bool => $job->applicationId === $application->id);
});

test('each student gets an account of their own that cannot sign in', function () {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry());
    $this->post(route('apply.specialization.store'), studentEntry(['student_name' => 'علي']));

    $students = User::query()->whereIn('id', Application::query()->select('user_id'))->get();

    expect($students)->toHaveCount(2)
        ->and($students->every(fn (User $student): bool => $student->isClosed() && $student->student_number !== null))->toBeTrue()
        ->and($students->pluck('phone')->unique()->all())->toBe(['07701234567'])
        ->and(Application::query()->distinct()->count('user_id'))->toBe(2);

    $this->assertGuest('web');
});

test('the branch and specialization stay chosen for the next student, and the saved one is reported', function () {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry(['branch_code' => 'COM', 'category_code' => 'COM_ACC']));
    $application = Application::query()->sole();

    $this->get(route('apply.specialization'))
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->where('selected.branch_code', 'COM')
            ->where('selected.category_code', 'COM_ACC')
            ->where('saved.reference', $application->reference_number)
            ->where('saved.student_number', $application->user->student_number)
            ->where('saved.name', 'سجاد حيدر كاظم جواد'));

    // The report is shown once; the choice stays.
    $this->get(route('apply.specialization'))->assertInertia(fn (Assert $page) => $page
        ->where('selected.branch_code', 'COM')
        ->where('saved', null));

    expect(session(StudentEntryController::SESSION_KEY))->toBe(['branch_code' => 'COM', 'category_code' => 'COM_ACC']);
});

test('every field is required, and the address is no longer taken', function () {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), [])
        ->assertSessionHasErrors([
            'branch_code', 'category_code', 'student_name', 'father_name', 'grandfather_name', 'great_grandfather_name',
            'mother_first_name', 'mother_father_name', 'mother_grandfather_name', 'birth_date', 'birth_place_code',
            'gender', 'school_name', 'phone',
        ])
        ->assertSessionDoesntHaveErrors(['district', 'mahalla', 'alley', 'house_number']);

    $this->post(route('apply.specialization.store'), studentEntry(['district' => 'حي الحسين', 'house_number' => '164']))
        ->assertSessionHasNoErrors();

    expect(Application::query()->sole()->only(['district', 'house_number']))->toBe(['district' => null, 'house_number' => null]);
});

test('the phone number is typed in, normalised and checked', function () {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry(['phone' => '123']))
        ->assertSessionHasErrors('phone');

    $this->post(route('apply.specialization.store'), studentEntry(['phone' => '٠٧٧٠ ١٢٣ ٤٥٦٧']))
        ->assertSessionHasNoErrors();

    expect(Application::query()->sole()->phone)->toBe('07701234567');
});

test('a birth date that does not exist is refused, though every month offers 31 days', function (string $date) {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry(['birth_date' => $date]))
        ->assertSessionHasErrors('birth_date');

    expect(Application::query()->count())->toBe(0);
})->with(['2006-02-31', '2006-02-29', '2006-04-31']);

test('a written place of birth is required with other and dropped otherwise', function () {
    ExamPeriod::factory()->create();

    $this->post(route('apply.specialization.store'), studentEntry(['birth_place_code' => 'OTHER']))
        ->assertSessionHasErrors('birth_place_other');

    $this->post(route('apply.specialization.store'), studentEntry(['birth_place_other' => 'البصرة']))
        ->assertSessionHasNoErrors();

    expect(Application::query()->sole()->birth_place_other)->toBeNull();
});

test('a specialization must belong to the branch and be eligible in the period', function () {
    ExamPeriod::factory()->create(['eligible_category_codes' => ['IND_ELC']]);

    $this->post(route('apply.specialization.store'), studentEntry(['category_code' => 'COM_ACC']))
        ->assertSessionHasErrors('category_code');

    $this->post(route('apply.specialization.store'), studentEntry(['branch_code' => 'IND', 'category_code' => 'IND_MEC']))
        ->assertSessionHasErrors('category_code');

    expect(Application::query()->count())->toBe(0);
});

test('nothing is saved when no period is open', function () {
    $this->post(route('apply.specialization.store'), studentEntry())
        ->assertSessionHasErrors('branch_code');

    expect(Application::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0);
});

test('staff see the entered student in the review queue', function () {
    ExamPeriod::factory()->create();
    $this->post(route('apply.specialization.store'), studentEntry());
    $application = Application::query()->sole();

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.applications.show', $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('application.uuid', $application->uuid));
});

test('the old student pages are gone', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/apply/terms', '/register', '/dashboard', '/student/card', '/s/01966a1e-0000-7000-8000-000000000000']);
