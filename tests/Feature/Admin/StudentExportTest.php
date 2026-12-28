<?php

use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\ReferenceType;
use App\Enums\Role;
use App\Models\Application;
use App\Models\AuditEvent;
use App\Models\ExamPeriod;
use App\Models\ReferenceItem;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @return list<list<string>>
 */
function workbookRows(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
    file_put_contents($path, $content);

    $reader = new Reader;
    $reader->open($path);
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(strval(...), $row->toArray());
        }
    }

    $reader->close();
    unlink($path);

    return $rows;
}

function submittedOn(string $utc, array $attributes = [], ApplicationStatus $status = ApplicationStatus::Submitted): Application
{
    return Application::factory()->inStatus($status)->create([...$attributes, 'submitted_at' => CarbonImmutable::parse($utc, 'UTC')]);
}

it('lists the requested columns in order and leaves drafts out', function () {
    $application = submittedOn('2026-10-10 09:00', [
        'student_name' => 'أحمد', 'father_name' => 'محمد', 'grandfather_name' => 'علي', 'great_grandfather_name' => 'حسن',
        'mother_first_name' => 'زينب', 'mother_father_name' => 'مهدي', 'mother_grandfather_name' => 'كريم',
        'phone' => '07701234567', 'district' => 'حي الموظفين', 'mahalla' => '12', 'alley' => '3', 'house_number' => '7',
        'school_name' => 'ثانوية كربلاء', 'gender' => Gender::Male,
    ]);
    Application::factory()->create(['status' => ApplicationStatus::Draft]);

    $this->actingAs(staffWith(Role::Supervisor))->get(route('admin.student-export.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/student-export/index')
            ->where('columns', [
                'الاسم الرباعي', 'اسم الأم', 'التولد', 'محل الولادة', 'الجنس', 'الاختصاص', 'الفرع',
                'الحي', 'رقم المحلة', 'رقم الزقاق', 'رقم الدار', 'رقم الموبايل', 'اسم آخر مدرسة كان فيها الطالب', 'المحافظة',
                'الحالة',
            ])
            ->where('students.total', 1)
            ->where('students.data.0.uuid', $application->uuid)
            ->where('students.data.0.cells.0', 'أحمد محمد علي حسن')
            ->where('students.data.0.cells.1', 'زينب مهدي كريم')
            ->where('students.data.0.cells.4', 'ذكر')
            ->where('students.data.0.cells.11', '07701234567')
            ->where('students.data.0.cells.14', 'قيد التدقيق')
            ->has('students.data.0.cells', 15));
});

it('covers whole days of the chosen range as read in Iraq', function () {
    submittedOn('2026-10-09 20:59');
    $firstDay = submittedOn('2026-10-09 21:00');
    $lastDay = submittedOn('2026-10-11 20:59');
    submittedOn('2026-10-11 21:00');

    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.index', ['from' => '2026-10-10', 'to' => '2026-10-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.total', 2)
            ->where('students.data.0.uuid', $firstDay->uuid)
            ->where('students.data.1.uuid', $lastDay->uuid));
});

it('accepts one end of the range alone', function () {
    submittedOn('2026-10-01 09:00');
    submittedOn('2026-10-20 09:00');
    $staff = staffWith(Role::Supervisor);

    $this->actingAs($staff)->get(route('admin.student-export.index', ['from' => '2026-10-10']))
        ->assertInertia(fn (Assert $page) => $page->where('students.total', 1));

    $this->actingAs($staff)->get(route('admin.student-export.index', ['to' => '2026-10-10']))
        ->assertInertia(fn (Assert $page) => $page->where('students.total', 1));
});

it('rejects a range that ends before it starts', function () {
    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.index', ['from' => '2026-10-10', 'to' => '2026-10-09']))
        ->assertSessionHasErrors('to');
});

it('exports all the data under a title row, without the status, and audits it', function () {
    ExamPeriod::factory()->create(['academic_year' => '2026-2027']);
    submittedOn('2026-10-01 09:00', [
        'student_name' => 'زهراء', 'father_name' => 'محمد', 'grandfather_name' => 'علي', 'great_grandfather_name' => 'حسن',
        'mother_first_name' => 'زينب', 'mother_father_name' => 'مهدي', 'mother_grandfather_name' => 'كريم',
        'phone' => '07701234567', 'gender' => Gender::Female, 'birth_date' => '2005-03-09',
    ]);
    submittedOn('2026-10-20 09:00');

    $response = $this->actingAs(staffWith(Role::Supervisor))->get(route('admin.student-export.download'))->assertOk();

    expect($response->baseResponse)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->headers->get('Content-Type'))->toContain('spreadsheetml');

    $rows = workbookRows($response->streamedContent());

    expect($rows)->toHaveCount(4)
        ->and($rows[0][0])->toBe('أسماء الطلبة المقبولين للامتحانات التمهيدية للعام الدراسي (2026-2027) الوجبة الأولى')
        ->and(array_slice($rows[1], 0, 7))->toBe(['ت', 'الاسم الرباعي', 'اسم الأم', 'التولد', 'محل الولادة', 'الجنس', 'الاختصاص'])
        ->and($rows[1])->toHaveCount(15)
        ->and($rows[1])->not->toContain('الحالة')
        ->and($rows[2][0])->toBe('1')
        ->and($rows[2][1])->toBe('زهراء محمد علي حسن')
        ->and($rows[2][2])->toBe('زينب مهدي كريم')
        ->and($rows[2][3])->toBe('2005-03-09')
        ->and($rows[2][5])->toBe('أنثى')
        ->and($rows[2][12])->toBe('07701234567')
        ->and($rows[3][0])->toBe('2')
        ->and(AuditEvent::query()->where('action', 'students.exported')->sole()->metadata['filters'])->toBe([]);
});

it('exports only the chosen range and audits it', function () {
    submittedOn('2026-10-01 09:00');
    submittedOn('2026-10-20 09:00');

    $content = $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.download', ['from' => '2026-10-10', 'to' => '2026-10-31']))
        ->assertOk()
        ->streamedContent();

    expect(workbookRows($content))->toHaveCount(3)
        ->and(AuditEvent::query()->where('action', 'students.exported')->sole()->metadata['filters'])
        ->toBe(['from' => '2026-10-10', 'to' => '2026-10-31']);
});

it('names each status as staff filter by it', function (ApplicationStatus $status, string $label) {
    submittedOn('2026-10-01 09:00', [], $status);

    $this->actingAs(staffWith(Role::Supervisor))->get(route('admin.student-export.index'))
        ->assertInertia(fn (Assert $page) => $page->where('students.data.0.cells.14', $label));
})->with([
    'submitted' => [ApplicationStatus::Submitted, 'قيد التدقيق'],
    'resubmitted' => [ApplicationStatus::Resubmitted, 'قيد التدقيق'],
    'under review' => [ApplicationStatus::UnderReview, 'بدأ التدقيق'],
    'accepted' => [ApplicationStatus::Accepted, 'مقبول'],
    'rejected' => [ApplicationStatus::Rejected, 'مرفوض'],
    'requires correction' => [ApplicationStatus::RequiresCorrection, 'وجود نقص بالمعاملة'],
    'fees paid' => [ApplicationStatus::FeesPaid, 'تم دفع الرسوم (القبول النهائي)'],
]);

it('offers five statuses, final acceptance first, and filters the list by one', function () {
    submittedOn('2026-10-01 09:00', [], ApplicationStatus::Submitted);
    $accepted = submittedOn('2026-10-02 09:00', [], ApplicationStatus::Accepted);
    $feesPaid = submittedOn('2026-10-03 09:00', [], ApplicationStatus::FeesPaid);
    $staff = staffWith(Role::Supervisor);

    $this->actingAs($staff)->get(route('admin.student-export.index', ['status' => 'accepted']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('statuses', [
                ['value' => 'fees_paid', 'label' => 'تم دفع الرسوم (القبول النهائي)'],
                ['value' => 'accepted', 'label' => 'مقبول'],
                ['value' => 'rejected', 'label' => 'مرفوض'],
                ['value' => 'requires_correction', 'label' => 'وجود نقص بالمعاملة'],
                ['value' => 'under_review', 'label' => 'قيد التدقيق'],
            ])
            ->where('filters.status', 'accepted')
            ->where('students.total', 1)
            ->where('students.data.0.uuid', $accepted->uuid));

    $this->actingAs($staff)->get(route('admin.student-export.index', ['status' => 'fees_paid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('students.total', 1)
            ->where('students.data.0.uuid', $feesPaid->uuid));
});

it('lists and exports every application under review, opened by a reviewer or not', function () {
    submittedOn('2026-10-01 09:00', [], ApplicationStatus::Submitted);
    submittedOn('2026-10-02 09:00', [], ApplicationStatus::Resubmitted);
    submittedOn('2026-10-03 09:00', [], ApplicationStatus::UnderReview);
    submittedOn('2026-10-04 09:00', [], ApplicationStatus::Accepted);
    $staff = staffWith(Role::Supervisor);

    $this->actingAs($staff)->get(route('admin.student-export.index', ['status' => 'under_review']))
        ->assertInertia(fn (Assert $page) => $page->where('students.total', 3));

    // The title, the header and the three students.
    expect(workbookRows($this->actingAs($staff)
        ->get(route('admin.student-export.download', ['status' => 'under_review']))
        ->assertOk()
        ->streamedContent()))->toHaveCount(5);
});

it('exports only the students of the chosen status and dates', function () {
    submittedOn('2026-10-01 09:00', [], ApplicationStatus::Rejected);
    submittedOn('2026-10-20 09:00', ['student_name' => 'سجاد'], ApplicationStatus::Rejected);
    submittedOn('2026-10-21 09:00', [], ApplicationStatus::Accepted);

    $rows = workbookRows($this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.download', ['status' => 'rejected', 'from' => '2026-10-10']))
        ->assertOk()
        ->streamedContent());

    expect($rows)->toHaveCount(3)
        ->and($rows[2][1])->toStartWith('سجاد ')
        ->and(AuditEvent::query()->where('action', 'students.exported')->sole()->metadata['filters'])
        ->toBe(['from' => '2026-10-10', 'status' => 'rejected']);
});

it('offers the specializations students applied for and filters the list and the file by one', function () {
    ReferenceItem::factory()->create(['type' => ReferenceType::Category, 'code' => 'CMP_MNT', 'name_ar' => 'تجميع وصيانة الحاسوب']);
    ReferenceItem::factory()->create(['type' => ReferenceType::Category, 'code' => 'IND_ELC', 'name_ar' => 'كهرباء']);
    ReferenceItem::factory()->create(['type' => ReferenceType::Category, 'code' => 'UNUSED', 'name_ar' => 'غير مستخدم']);
    $computer = submittedOn('2026-10-01 09:00', ['category_code' => 'CMP_MNT', 'student_name' => 'حيدر']);
    submittedOn('2026-10-02 09:00', ['category_code' => 'IND_ELC']);
    $staff = staffWith(Role::Supervisor);

    $this->actingAs($staff)->get(route('admin.student-export.index', ['category' => 'CMP_MNT']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('specializations', [
                ['value' => 'CMP_MNT', 'label' => 'تجميع وصيانة الحاسوب'],
                ['value' => 'IND_ELC', 'label' => 'كهرباء'],
            ])
            ->where('filters.category', 'CMP_MNT')
            ->where('students.total', 1)
            ->where('students.data.0.uuid', $computer->uuid)
            ->where('students.data.0.cells.5', 'تجميع وصيانة الحاسوب'));

    $rows = workbookRows($this->actingAs($staff)
        ->get(route('admin.student-export.download', ['category' => 'CMP_MNT', 'title' => 'طلبة الحاسوب']))
        ->assertOk()
        ->streamedContent());

    expect($rows)->toHaveCount(3)
        ->and($rows[0][0])->toBe('طلبة الحاسوب')
        ->and($rows[2][1])->toStartWith('حيدر ')
        ->and($rows[2][6])->toBe('تجميع وصيانة الحاسوب')
        ->and(AuditEvent::query()->where('action', 'students.exported')->sole()->metadata['filters'])
        ->toBe(['category' => 'CMP_MNT']);
});

it('rejects a status it does not offer', function (string $status) {
    $this->actingAs(staffWith(Role::Supervisor))
        ->get(route('admin.student-export.index', ['status' => $status]))
        ->assertSessionHasErrors('status');
})->with(['draft', 'submitted', 'pending']);

it('keeps a value that looks like a formula as text', function () {
    submittedOn('2026-10-01 09:00', ['district' => '=HYPERLINK("http://evil")']);

    $response = $this->actingAs(staffWith(Role::Supervisor))->get(route('admin.student-export.download'));
    $path = tempnam(sys_get_temp_dir(), 'export');
    file_put_contents($path, $response->streamedContent());

    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($sheet)->not->toContain('<f>')
        ->and($sheet)->toContain('=HYPERLINK');
});

it('shows personal data only to those who see every application', function (Role $role, int $status) {
    $staff = staffWith($role);

    $this->actingAs($staff)->get(route('admin.student-export.index'))->assertStatus($status);
    $this->actingAs($staff)->get(route('admin.student-export.download'))->assertStatus($status);
})->with([
    'administrator' => [Role::Administrator, 200],
    'supervisor' => [Role::Supervisor, 200],
    'auditor' => [Role::Auditor, 200],
    'reviewer' => [Role::Reviewer, 403],
]);
