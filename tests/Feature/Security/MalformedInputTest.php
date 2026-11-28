<?php

use App\Enums\Role;
use App\Models\Application;

/*
 * Inputs the ZAP active scan sent on perf (2026-11-07) that answered 500.
 */

beforeEach(function () {
    seedReferenceData();
});

it('refuses a null byte in a date filter instead of failing', function () {
    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.index', ['from' => "2026-01-01\0<script>", 'to' => '2026-12-31']))
        ->assertStatus(400);
});

it('refuses a null byte in a form field instead of failing', function () {
    $this->post(route('apply.specialization.store'), ['student_name' => 'علي', 'birth_date' => "2006-05-20\0"])
        ->assertStatus(400);

    expect(Application::query()->count())->toBe(0);
});

it('answers 404 for an application or document key that is not a UUID', function (string $route, string $parameter) {
    Application::factory()->submitted()->create();

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route($route, [$parameter => '597592337783201897']))
        ->assertNotFound();
})->with([
    ['admin.applications.show', 'application'],
    ['admin.documents.show', 'document'],
]);

it('still opens an application by its UUID', function () {
    $application = Application::factory()->submitted()->create();

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.applications.show', $application))
        ->assertSuccessful();
});

it('lets ordinary text through', function () {
    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.index', ['from' => '2026-01-01', 'to' => '2026-12-31']))
        ->assertSuccessful();
});
