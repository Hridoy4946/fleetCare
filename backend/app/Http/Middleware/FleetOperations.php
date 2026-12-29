<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class FleetOperations
{
    public function handle(Request $request, Closure $next)
    {
        $user=$request->user();
        // Keep this in step with the sidebar: a role opens only what its menu shows.
        $roles = $request->routeIs('imports.*')
            ? ['super_admin','fleet_manager']
            : ['super_admin','fleet_manager','maintenance_staff','manager','admin'];
        // Finance: Cost per KM and reading insurance policies, nothing else.
        if ($request->isMethodSafe() && $request->routeIs('analytics.cost-per-km','insurance.index','insurance.show')) {
            $roles[] = 'finance';
        }
        abort_unless($user && $user->is_active && in_array($user->role,$roles,true),403);
        return $next($request);
    }
}
