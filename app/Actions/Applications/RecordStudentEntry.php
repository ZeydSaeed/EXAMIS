<?php

namespace App\Actions\Applications;

use App\Enums\ApplicationEventType;
use App\Enums\ApplicationStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\Application;
use App\Models\ExamPeriod;
use App\Models\User;
use App\Services\Applications\ReferenceNumberGenerator;
use App\Services\Audit\AuditLogger;
use App\Services\Students\StudentIdentity;
use Illuminate\Support\Facades\DB;

/**
 * Records one student from the data entry page and submits the application
 * to staff at once, with its reference number. There is no sign-in: each
 * entry gets its own student account, closed from the start, which only
 * owns the application and its student number (ADR-0010 one-time accounts).
 */
class RecordStudentEntry
{
    public function __construct(
        private StudentIdentity $identity,
        private ReferenceNumberGenerator $referenceNumbers,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated fields, branch and specialization included
     */
    public function handle(ExamPeriod $period, array $data): Application
    {
        return DB::transaction(function () use ($period, $data): Application {
            $period = ExamPeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();

            if (! $period->isAcceptingApplications()) {
                throw DomainRuleViolation::periodClosed();
            }

            $student = User::create([
                'name' => (string) $data['phone'],
                'phone' => (string) $data['phone'],
                'locale' => app()->getLocale(),
            ]);
            $this->identity->ensureIdentity($student);
            $student->forceFill([
                'name' => (string) ($student->student_number ?? $data['phone']),
                'closed_at' => now(),
            ])->save();

            $now = now();
            $application = new Application(array_intersect_key($data, array_flip(Application::FORM_FIELDS)));
            $application->user_id = $student->id;
            $application->exam_period_id = $period->id;
            $application->status = ApplicationStatus::Submitted;
            $application->reference_number = $this->referenceNumbers->next($period);
            $application->submitted_at = $now;
            $application->last_submitted_at = $now;
            $application->declaration_accepted_at = $now;
            $application->save();

            $application->events()->create([
                'actor_id' => $student->id,
                'type' => ApplicationEventType::Created,
            ]);
            $application->events()->create([
                'actor_id' => $student->id,
                'type' => ApplicationEventType::StatusChanged,
                'from_status' => ApplicationStatus::Draft,
                'to_status' => ApplicationStatus::Submitted,
            ]);

            $this->audit->record('application.submitted', $application, [
                'reference' => $application->reference_number,
                'student_number' => $student->student_number,
                'source' => 'data_entry',
            ], $student);

            return $application;
        }, 3);
    }
}
