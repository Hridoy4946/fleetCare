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
        $writeForms = [
            'maintenance.create',
            'vehicles.create',
            'vehicles.edit',
            'drivers.create',
            'drivers.edit',
            'insurance.create',
            'insurance.edit',
            'insurance.renew.form',
        ];
        if ($request->isMethodSafe() && ! $request->routeIs($writeForms)) {
            $roles = array_merge($roles, ['super_admin', 'finance']);
        }
        abort_unless($user && $user->is_active && in_array($user->role,$roles,true),403);
        return $next($request);
    }
}
