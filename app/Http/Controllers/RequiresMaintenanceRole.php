<?php

namespace App\Http\Controllers;

trait RequiresMaintenanceRole
{
    protected function authorizeMaintenanceRead(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['super_admin', 'fleet_manager', 'maintenance_staff', 'finance'], true), 403);
    }

    protected function authorizeMaintenanceWrite(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['fleet_manager', 'maintenance_staff'], true), 403);
    }
}
