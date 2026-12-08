<?php

use App\Enums\ApplicationEventType;
use App\Enums\Role;
use App\Jobs\WarmApplicationForm;
use App\Models\Application;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Administrators and supervisors correct a student's details on the same
 * form as the data entry page; the student number never changes.
 */
beforeEach(function () {
    seedReferenceData();
});

function editableApplication(): Application
{
    return Application::factory()
        ->for(User::factory()->student()->create(['student_number' => 647179]))
        ->submitted()
        ->create([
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
        ]);
}

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function editedEntry(Application $application, array $changes = []): array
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
        'lock_version' => $application->lock_version,
        ...$changes,
    ];
}

test('administrators and supervisors see the edit button, others do not', function (Role $role, bool $canEdit) {
    editableApplication();

    $this->actingAs(staffWith($role))
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('applications.data.0.can_edit', $canEdit));
})->with([
    'administrator' => [Role::Administrator, true],
    'supervisor' => [Role::Supervisor, true],
    'reviewer' => [Role::Reviewer, false],
]);

test('the edit page opens the data entry form filled with the student details', function () {
    $application = editableApplication();

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.applications.edit', $application))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/applications/edit')
            ->where('application.student_number', 647179)
            ->where('application.lock_version', $application->lock_version)
            ->where('application.form.student_name', 'سجاد')
            ->where('application.form.birth_date', '2006-05-20')
            ->where('application.form.phone', '07701234567')
            ->has('branches', 6)
            ->has('governorates'));
});

test('saving corrects the details and keeps the student number', function (Role $role) {
    Queue::fake();
    $application = editableApplication();
    $version = $application->lock_version;

    $this->actingAs($staff = staffWith($role))
        ->put(route('admin.applications.update', $application), editedEntry($application, [
            'student_name' => 'علي',
            'phone' => '07809876543',
            'branch_code' => 'COM',
            'category_code' => 'COM_ACC',
            'student_number' => 111111,
        ]))
        ->assertRedirect(route('admin.applications.edit', $application, absolute: false))
        ->assertSessionHasNoErrors();

    $application->refresh();

    expect($application->student_name)->toBe('علي')
        ->and($application->full_name_ar)->toBe('علي حيدر كاظم جواد')
        ->and($application->phone)->toBe('07809876543')
        ->and($application->branch_code)->toBe('COM')
        ->and($application->category_code)->toBe('COM_ACC')
        ->and($application->user->student_number)->toBe(647179)
        ->and($application->lock_version)->toBe($version + 1);

    $event = $application->events()->where('type', ApplicationEventType::DataCorrected)->sole();
    expect($event->actor_id)->toBe($staff->id)
        ->and($event->metadata['fields'])->toContain('student_name', 'phone', 'branch_code', 'category_code')
        ->and(AuditEvent::query()->where('action', 'application.details_edited')->where('subject_id', $application->id)->exists())->toBeTrue();

    Queue::assertPushed(WarmApplicationForm::class);
})->with([Role::Administrator, Role::Supervisor]);

test('reviewers and auditors may not open or save the edit form', function (Role $role) {
    $application = editableApplication();

    $this->actingAs(staffWith($role))
        ->get(route('admin.applications.edit', $application))
        ->assertForbidden();

    $this->put(route('admin.applications.update', $application), editedEntry($application, ['student_name' => 'علي']))
        ->assertForbidden();

    expect($application->refresh()->student_name)->toBe('سجاد');
})->with([Role::Reviewer, Role::Auditor]);

test('a save based on an older version is refused', function () {
    $application = editableApplication();

    $this->actingAs(staffWith(Role::Administrator))
        ->put(route('admin.applications.update', $application), editedEntry($application, [
            'student_name' => 'علي',
            'lock_version' => $application->lock_version + 5,
        ]))
        ->assertSessionHasErrors('lock_version');

    expect($application->refresh()->student_name)->toBe('سجاد');
});

test('the same rules as the data entry page apply', function () {
    $application = editableApplication();

    $this->actingAs(staffWith(Role::Administrator))
        ->put(route('admin.applications.update', $application), editedEntry($application, [
            'student_name' => '',
            'phone' => '123',
            'birth_date' => '2006-02-31',
        ]))
        ->assertSessionHasErrors(['student_name', 'phone', 'birth_date']);

    expect($application->refresh()->student_name)->toBe('سجاد');
});

test('saving without changes records nothing', function () {
    $application = editableApplication();
    $version = $application->lock_version;

    $this->actingAs(staffWith(Role::Administrator))
        ->put(route('admin.applications.update', $application), editedEntry($application))
        ->assertSessionHasNoErrors();

    expect($application->refresh()->lock_version)->toBe($version)
        ->and($application->events()->where('type', ApplicationEventType::DataCorrected)->exists())->toBeFalse();
});
