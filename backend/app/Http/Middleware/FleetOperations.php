<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class FleetOperations
{
    public function handle(Request $request, Closure $next)
    {
        $user=$request->user();
        $roles=['fleet_manager','maintenance_staff','manager','admin'];
        if ($request->isMethodSafe() && !$request->routeIs('maintenance.create')) $roles=array_merge($roles,['super_admin','finance']);
        abort_unless($user && $user->is_active && in_array($user->role,$roles,true),403);
        return $next($request);
    }
}
