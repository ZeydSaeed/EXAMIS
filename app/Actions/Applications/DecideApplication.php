<?php

namespace App\Actions\Applications;

use App\Enums\ApplicationStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The status staff set from the applications list. A list has no separate
 * "start review" step, so this walks the state machine for them: each step
 * goes through TransitionApplication, which keeps its rules, its event and its
 * audit record.
 */
class DecideApplication
{
    /**
     * @var list<ApplicationStatus>
     */
    public const DECISIONS = [
        ApplicationStatus::UnderReview,
        ApplicationStatus::Accepted,
        ApplicationStatus::Rejected,
        ApplicationStatus::RequiresCorrection,
        ApplicationStatus::FeesPaid,
    ];

    public function __construct(private TransitionApplication $transition) {}

    /**
     * The list sets a status without asking for a reason; reasons are written
     * on the application's own page.
     */
    public function handle(Application $application, ApplicationStatus $decision, User $actor): void
    {
        DB::transaction(function () use ($application, $decision, $actor): void {
            $locked = Application::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $steps = $locked->status->stepsTo($decision);

            if ($steps === []) {
                throw DomainRuleViolation::invalidTransition();
            }

            foreach ($steps as $step) {
                $this->transition->handle($locked, $step, $actor, reasonRequired: false);
                $locked->refresh();
            }
        }, 3);
    }

    /**
     * Whether this staff member may set the status at all. Reopening an earlier
     * decision needs a further permission, checked for each application.
     */
    public function allows(User $actor, ApplicationStatus $decision): bool
    {
        $permission = ApplicationStatus::UnderReview->permissionFor($decision);

        return $permission !== null && $actor->hasPermission($permission);
    }

    /**
     * The status buttons this staff member gets above the list.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(User $actor): array
    {
        $options = [];

        foreach (self::DECISIONS as $decision) {
            if ($this->allows($actor, $decision)) {
                $options[] = ['value' => $decision->value, 'label' => $decision->label()];
            }
        }

        return $options;
    }
}
