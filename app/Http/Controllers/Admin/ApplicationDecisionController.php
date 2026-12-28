<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Applications\DecideApplication;
use App\Enums\ApplicationStatus;
use App\Exceptions\DomainRuleViolation;
use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Sets one status on the rows ticked in the applications list. Each
 * application is decided on its own: one whose current status does not allow
 * the change is left as it is and counted, without holding back the others.
 */
class ApplicationDecisionController extends Controller
{
    public function store(Request $request, DecideApplication $decide): RedirectResponse
    {
        Gate::authorize('viewAny', Application::class);

        $validated = $request->validate([
            'target' => ['required', Rule::enum(ApplicationStatus::class)->only(DecideApplication::DECISIONS)],
            'applications' => ['required', 'array', 'list', 'max:100'],
            'applications.*' => ['required', 'uuid', 'distinct'],
        ]);

        $user = $request->user();
        $target = ApplicationStatus::from($validated['target']);

        abort_unless($decide->allows($user, $target), 403);

        $applications = Application::query()
            ->visibleToStaff($user)
            ->whereIn('uuid', $validated['applications'])
            ->orderBy('id')
            ->get();

        $changed = 0;

        foreach ($applications as $application) {
            try {
                $decide->handle($application, $target, $user);
                $changed++;
            } catch (DomainRuleViolation|AuthorizationException) {
                // Counted below as unchanged.
            }
        }

        Inertia::flash('decision', [
            'status' => $target->label(),
            'changed' => $changed,
            'unchanged' => count($validated['applications']) - $changed,
        ]);

        return back();
    }
}
