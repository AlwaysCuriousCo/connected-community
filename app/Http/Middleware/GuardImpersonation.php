<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends impersonation as soon as it stops being allowed: the admin was
 * suspended or lost the role, or the person was suspended, deleted or made
 * an admin. Suspending an admin cannot find this session by its user id.
 * Suspending the member can, so with database sessions that signs the admin
 * out too, and they sign in again.
 */
class GuardImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Impersonation::isActive()) {
            return $next($request);
        }

        // "Sign out" gives the admin their own account back. A real sign-out
        // would end the member's remembered logins on their own devices.
        if (! Impersonation::isAllowed() || $request->routeIs('filament.*.auth.logout')) {
            return redirect()->to(Impersonation::stop());
        }

        return $next($request);
    }
}
