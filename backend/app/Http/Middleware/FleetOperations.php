<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class FleetOperations
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_unless($user && $user->is_active && in_array($user->role,
            ['fleet_manager', 'manager', 'admin'], true), 403);
        return $next($request);
    }
}
