<?php
namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Clients must never access fleet, driver, dispatch, expense or admin routes directly. */
class RestrictClientPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->user()?->role, [User::ROLE_INTERNAL_CLIENT, User::ROLE_CLIENT], true)) {
            if ($request->is('/')) return redirect()->route('bookings.index');
            if (! $request->routeIs('bookings.*', 'profile.*', 'notifications.*', 'logout')) {
                abort(403, 'Client accounts are limited to their own bookings.');
            }
        }
        return $next($request);
    }
}
