<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\User;
use App\Services\WaybillService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WaybillController extends Controller
{
    public function download(Trip $trip, WaybillService $waybills): BinaryFileResponse
    {
        $user = auth()->user();
        $staff = in_array($user?->role, [User::ROLE_FLEET_MANAGER, User::ROLE_SUPER_ADMIN, User::ROLE_FINANCE], true);
        $assignedDriver = $user?->role === User::ROLE_DRIVER
            && (string) $trip->driver?->user_id === (string) $user->getKey();
        abort_unless($user?->is_active && ($staff || $assignedDriver), 403);
        abort_if($trip->status === Trip::STATUS_CANCELLED, 409, 'This trip is cancelled; its waybill is no longer valid.');
        abort_unless($waybills->available($trip), 409, 'The waybill PDF is unavailable for this trip.');

        return response()->download($waybills->path($trip), $trip->waybill['reference'].'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
