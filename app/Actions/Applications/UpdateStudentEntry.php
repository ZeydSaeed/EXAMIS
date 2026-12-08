<?php

namespace App\Actions\Applications;

use App\Enums\ApplicationEventType;
use App\Exceptions\DomainRuleViolation;
use App\Models\Application;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Staff correct the details a student was entered with. Only the form's
 * fields change: the student number, the reference number, the status and
 * the owner stay as they are. A save based on a version someone else has
 * changed since is refused (ADR-0005), and every change is recorded in the
 * history and the audit log with the fields it touched.
 */
class UpdateStudentEntry
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated fields
     */
    public function handle(Application $application, array $data, int $expectedVersion, User $staff): Application
    {
        return DB::transaction(function () use ($application, $data, $expectedVersion, $staff): Application {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();

            if ($locked->lock_version !== $expectedVersion) {
                throw DomainRuleViolation::staleVersion();
            }

            $locked->fill(array_intersect_key($data, array_flip(Application::FORM_FIELDS)));
            $changed = array_keys($locked->getDirty());

            if ($changed === []) {
                return $locked;
            }

            $locked->lock_version++;
            $locked->save();

            $locked->events()->create([
                'actor_id' => $staff->id,
                'type' => ApplicationEventType::DataCorrected,
                'metadata' => ['fields' => $changed],
            ]);

            $this->audit->record('application.details_edited', $locked, ['fields' => $changed], $staff);

            return $locked;
        }, 3);
    }
}
