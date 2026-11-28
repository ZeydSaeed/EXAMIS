<?php

use App\Enums\Role;
use App\Models\User;

/*
 * Students are entered from shared addresses: an office enters many students
 * from one IP, and mobile carriers in Iraq put many subscribers behind one
 * (CGNAT). The per-IP limits on the data entry page are wide, configurable,
 * and counted apart from staff sign-in (audit finding M1).
 */

it('lets one office enter a full day of students from one address', function () {
    expect(config('examis.security.students_per_ip.registrations_per_minute'))->toBeGreaterThanOrEqual(30)
        ->and(config('examis.security.students_per_ip.registrations_per_day'))->toBeGreaterThanOrEqual(2000);
});

it('limits saves per address by the configured numbers', function () {
    config(['examis.security.students_per_ip.registrations_per_minute' => 2]);

    $this->post(route('apply.specialization.store'), [])->assertStatus(302);
    $this->post(route('apply.specialization.store'), [])->assertStatus(302);
    $this->post(route('apply.specialization.store'), [])->assertTooManyRequests();
});

it('counts students apart from staff, so a busy office cannot block staff sign-in', function () {
    config(['examis.security.students_per_ip.registrations_per_minute' => 1]);
    $staff = User::factory()->staff(Role::Reviewer)->create();

    $this->post(route('apply.specialization.store'), [])->assertStatus(302);
    $this->post(route('apply.specialization.store'), [])->assertTooManyRequests();

    $this->post(route('login.store'), ['email' => $staff->email, 'password' => 'password'])
        ->assertRedirect(route('admin.home'));
    $this->assertAuthenticatedAs($staff);
});
