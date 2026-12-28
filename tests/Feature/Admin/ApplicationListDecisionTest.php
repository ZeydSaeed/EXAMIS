<?php

use App\Enums\ApplicationStatus;
use App\Enums\Role;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\AuditEvent;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function listedApplication(ApplicationStatus $status = ApplicationStatus::Submitted): Application
{
    return Application::factory()
        ->for(User::factory()->student()->create(['student_number' => 647179]))
        ->inStatus($status)
        ->create();
}

/**
 * @param  Application|list<Application>  $applications
 */
function decide(Application|array $applications, string $target)
{
    return test()->post(route('admin.applications.decisions'), [
        'target' => $target,
        'applications' => collect(is_array($applications) ? $applications : [$applications])->pluck('uuid')->all(),
    ]);
}

it('lists the student number and four-part name, without assignee or date', function () {
    $application = listedApplication();

    $this->actingAs(staffWith(Role::Administrator))
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.data.0.uuid', $application->uuid)
            ->where('applications.data.0.student_number', 647179)
            ->where('applications.data.0.full_name_ar', $application->full_name_ar)
            ->missing('applications.data.0.assignee')
            ->missing('applications.data.0.submitted_at'));
});

it('shows the mobile number of each student', function () {
    $application = listedApplication();
    $application->forceFill(['phone' => '07701234567'])->save();

    $this->actingAs(staffWith(Role::Reviewer))
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('applications.data.0.phone', '07701234567'));
});

it('offers each staff member the statuses they may set', function (Role $role, array $expected) {
    listedApplication();

    $this->actingAs(staffWith($role))
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('applications.data.0.status_label', 'قيد التدقيق')
            ->where('decisions', $expected));
})->with([
    'supervisor' => [Role::Supervisor, [
        ['value' => 'under_review', 'label' => 'قيد التدقيق'],
        ['value' => 'accepted', 'label' => 'مقبول'],
        ['value' => 'rejected', 'label' => 'مرفوض'],
        ['value' => 'requires_correction', 'label' => 'وجود نقص بالمعاملة'],
        ['value' => 'fees_paid', 'label' => 'تم دفع الرسوم (القبول النهائي)'],
    ]],
    'reviewer' => [Role::Reviewer, [
        ['value' => 'under_review', 'label' => 'قيد التدقيق'],
        ['value' => 'requires_correction', 'label' => 'وجود نقص بالمعاملة'],
    ]],
    'auditor' => [Role::Auditor, []],
]);

it('sends no ready-made message or contact with the list', function () {
    listedApplication();

    $this->actingAs(staffWith(Role::Administrator))
        ->get(route('admin.applications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('templates')
            ->missing('applications.data.0.contact'));
});

it('sets one status on every ticked application and no other', function () {
    $ticked = Application::factory()->count(3)->submitted()->create();
    $other = Application::factory()->submitted()->create();

    $this->actingAs(staffWith(Role::Supervisor));

    decide($ticked->all(), 'accepted')
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('decision', ['status' => 'مقبول', 'changed' => 3, 'unchanged' => 0]);

    expect($ticked->map(fn (Application $application) => $application->fresh()->status)->unique()->all())->toBe([ApplicationStatus::Accepted])
        ->and($other->fresh()->status)->toBe(ApplicationStatus::Submitted);
});

it('changes what it can and counts the rest', function () {
    $review = Application::factory()->inStatus(ApplicationStatus::UnderReview)->create();
    $accepted = Application::factory()->inStatus(ApplicationStatus::Accepted)->create();

    $this->actingAs(staffWith(Role::Supervisor));

    decide([$review, $accepted], 'fees_paid')
        ->assertInertiaFlash('decision', ['status' => 'تم دفع الرسوم (القبول النهائي)', 'changed' => 1, 'unchanged' => 1]);

    expect($review->fresh()->status)->toBe(ApplicationStatus::UnderReview)
        ->and($accepted->fresh()->status)->toBe(ApplicationStatus::FeesPaid);
});

it('leaves an application the staff member cannot see alone', function () {
    $application = Application::factory()->inStatus(ApplicationStatus::UnderReview)->create(['assigned_to' => staffWith(Role::Reviewer)->id]);

    $this->actingAs(staffWith(Role::Reviewer));

    decide($application, 'requires_correction')
        ->assertInertiaFlash('decision', ['status' => 'وجود نقص بالمعاملة', 'changed' => 0, 'unchanged' => 1]);

    expect($application->fresh()->status)->toBe(ApplicationStatus::UnderReview);
});

it('needs at least one application', function () {
    $this->actingAs(staffWith(Role::Supervisor));

    decide([], 'accepted')->assertSessionHasErrors('applications');
});

it('accepts a submitted application through the state machine', function () {
    $application = listedApplication();
    $supervisor = staffWith(Role::Supervisor);

    $this->actingAs($supervisor);

    decide($application, 'accepted')->assertSessionHasNoErrors();

    $events = ApplicationEvent::query()->where('application_id', $application->id)->orderBy('id')->get();

    expect($application->fresh()->status)->toBe(ApplicationStatus::Accepted)
        ->and($events->pluck('to_status')->all())->toBe([ApplicationStatus::UnderReview, ApplicationStatus::Accepted])
        ->and($events->pluck('actor_id')->unique()->all())->toBe([$supervisor->id])
        ->and(AuditEvent::query()->where('action', 'application.accepted')->where('actor_id', $supervisor->id)->exists())->toBeTrue();
});

it('sets every status without asking for a reason', function (ApplicationStatus $from, string $target) {
    $application = listedApplication($from);

    $this->actingAs(staffWith(Role::Supervisor));

    decide($application, $target)->assertSessionHasNoErrors();

    expect($application->fresh()->status->value)->toBe($target)
        ->and(ApplicationEvent::query()->where('application_id', $application->id)->pluck('reason')->filter()->all())->toBe([]);
})->with([
    [ApplicationStatus::Submitted, 'rejected'],
    [ApplicationStatus::Submitted, 'requires_correction'],
    [ApplicationStatus::Accepted, 'rejected'],
    [ApplicationStatus::Accepted, 'under_review'],
    [ApplicationStatus::Accepted, 'fees_paid'],
    [ApplicationStatus::RequiresCorrection, 'under_review'],
    [ApplicationStatus::RequiresCorrection, 'accepted'],
    [ApplicationStatus::RequiresCorrection, 'rejected'],
]);

it('leaves a withdrawn application alone', function () {
    $application = listedApplication(ApplicationStatus::Withdrawn);

    $this->actingAs(staffWith(Role::Administrator));

    decide($application, 'accepted')->assertInertiaFlash('decision', ['status' => 'مقبول', 'changed' => 0, 'unchanged' => 1]);

    expect($application->fresh()->status)->toBe(ApplicationStatus::Withdrawn);
});

it('refuses a decision without the permission, and any other target', function () {
    $application = listedApplication();

    $this->actingAs(staffWith(Role::Reviewer));
    decide($application, 'accepted')->assertForbidden();

    $this->actingAs(staffWith(Role::Supervisor));
    decide($application, 'withdrawn')->assertSessionHasErrors('target');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Submitted);
});

it('opens the student form from the list', function () {
    $application = listedApplication();

    $response = $this->actingAs(staffWith(Role::Reviewer))
        ->get(route('admin.applications.receipt', $application))
        ->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('inline');
});

it('counts the five staff statuses on the dashboard, sent applications as under review', function () {
    Application::factory()->submitted()->create();
    Application::factory()->inStatus(ApplicationStatus::UnderReview)->create();
    Application::factory()->inStatus(ApplicationStatus::FeesPaid)->create();

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('statusCounts', 5)
            ->where('statusCounts.0', ['status' => 'under_review', 'label' => 'قيد التدقيق', 'count' => 2])
            ->where('statusCounts.4', ['status' => 'fees_paid', 'label' => 'تم دفع الرسوم (القبول النهائي)', 'count' => 1]));
});
