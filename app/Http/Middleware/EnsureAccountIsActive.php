<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of an account that was deactivated while signed in, or of
 * a one-time student account that has closed (ADR-0010).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isActive()) {
            return $next($request);
        }

        $closed = $user->isClosed();
        $message = $closed ? __('auth.account_closed') : __('auth.deactivated');

        $staff = $user->isStaff();

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The pages behind this one must not come back from the browser's history.
        Inertia::clearHistory();

        // Students have no sign-in any more: back to the start page.
        return redirect()->route($staff ? 'staff.login' : 'start')->with('status', $message);
    }
}
