<?php

use App\Models\Application;
use App\Models\User;
use Database\Seeders\PerfSeeder;
use Database\Seeders\Support\SyntheticTarget;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The k6 suite (tests/load) replays these steps over HTTP with the same
 * accounts. If the application changes and this test fails, the k6 scripts
 * are out of date too. The student journey scripts still follow the old
 * sign-in and step-by-step form (see tests/load/README.md).
 */
beforeEach(function () {
    if (DB::getDriverName() === 'pgsql' && SyntheticTarget::facts()['marker'] !== SyntheticTarget::MARKER) {
        $this->markTestSkipped("examis_testing has no '".SyntheticTarget::MARKER."' marker yet (needs the owner's approval).");
    }

    config(['examis.load_test_users' => 3]);
    $this->seed(PerfSeeder::class);
});

/**
 * @return array<string, int>
 */
function integrityViolations(): array
{
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents(base_path('tests/load/sql/post-run-integrity.sql')));
    $results = [];

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $row = (array) DB::selectOne($statement);
        $results[(string) $row['check_name']] = (int) $row['violations'];
    }

    return $results;
}

test('synthetic staff follow the k6 staff steps', function () {
    $password = 'qe-contract-'.bin2hex(random_bytes(8));
    $_ENV['QE_STAFF_PASSWORD'] = $_SERVER['QE_STAFF_PASSWORD'] = $password;
    putenv("QE_STAFF_PASSWORD={$password}");

    try {
        $this->seed(PerfSeeder::class);
    } finally {
        unset($_ENV['QE_STAFF_PASSWORD'], $_SERVER['QE_STAFF_PASSWORD']);
        putenv('QE_STAFF_PASSWORD');
    }

    $application = Application::factory()->submitted()->create();

    $this->get(route('staff.login'))->assertInertia(fn (Assert $page) => $page->component('auth/staff-login'));
    $this->followingRedirects()
        ->post(route('login.store'), ['email' => 'perf.supervisor.1@qe.localhost', 'password' => $password])
        ->assertInertia(fn (Assert $page) => $page->component('admin/home'));

    $this->get(route('admin.applications.index', ['status' => 'submitted']))
        ->assertInertia(fn (Assert $page) => $page->component('admin/applications/index')
            ->where('applications.data.0.uuid', $application->uuid));
    $this->get(route('admin.applications.show', $application))
        ->assertInertia(fn (Assert $page) => $page->component('admin/applications/show')
            ->where('application.uuid', $application->uuid));
    $this->followingRedirects()
        ->post(route('admin.applications.transition', $application), ['target' => 'under_review'])
        ->assertInertia(fn (Assert $page) => $page->component('admin/applications/show')
            ->where('application.status', 'under_review'));

    $this->followingRedirects()->post(route('logout'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/staff-login'));

    $this->followingRedirects()
        ->post(route('login.store'), ['email' => 'perf.reviewer.1@qe.localhost', 'password' => $password])
        ->assertInertia(fn (Assert $page) => $page->component('admin/home'));
    $this->get(route('admin.users.index'))->assertForbidden();

    expect(User::query()->where('email', 'like', '%@'.PerfSeeder::STAFF_DOMAIN)->count())
        ->toBe(PerfSeeder::REVIEWERS + PerfSeeder::SUPERVISORS);
});

test('public pages answer as k6 expects', function () {
    foreach (['start' => 'start', 'apply.specialization' => 'apply/specialization', 'home' => 'welcome', 'track.create' => 'public/track', 'staff.login' => 'auth/staff-login'] as $route => $component) {
        $this->get(route($route))
            ->assertOk()
            ->assertHeader('X-Request-Id')
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }
});

test('the integrity checks see a planted inconsistency', function () {
    expect(array_filter(integrityViolations()))->toBe([]);

    DB::table('exam_periods')->update(['last_sequence' => 7]);
    DB::table('users')->where('student_number', PerfSeeder::studentNumber(3))->update(['phone' => '07701234567']);

    expect(integrityViolations())
        ->toMatchArray(['period_counter_mismatch' => 1, 'non_synthetic_applicants' => 1]);
});
