<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\DriverShift;
use App\Models\User;
use App\Services\DriverScheduleService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DriverShiftController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isManager = $user->role === User::ROLE_FLEET_MANAGER;
        abort_unless($isManager || $user->role === User::ROLE_DRIVER, 403);

        $query = DriverShift::with('driver')->orderByDesc('starts_at');
        $drivers = collect();
        if ($isManager) {
            $driverId = $request->validate(['driver' => 'nullable|string'])['driver'] ?? null;
            if ($driverId) {
                $query->where('driver_id', $driverId);
            }
            $drivers = Driver::active()->orderBy('last_name')->get();
        } else {
            $query->where('driver_id', (string) ($user->driverProfile?->getKey() ?? '__no_driver__'));
        }

        $shifts = $query->paginate(20)->withQueryString();

        return view('driver_shifts.index', compact('shifts', 'drivers', 'isManager'));
    }

    public function store(Request $request, DriverScheduleService $schedule): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_FLEET_MANAGER, 403);
        $data = $request->validate([
            'driver_id' => 'required|string',
            'type' => ['required', Rule::in([DriverShift::DUTY, DriverShift::REST])],
            'starts_at' => 'required|date|after_or_equal:now',
            'ends_at' => 'required|date|after:starts_at',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $schedule->schedule($data);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['shift' => $e->getMessage()]);
        }

        return back()->with('success', 'Driver schedule saved.');
    }

    public function attendance(Request $request, DriverShift $shift, DriverScheduleService $schedule): RedirectResponse
    {
        $user = $request->user();
        $driverId = $user->driverProfile?->getKey();
        abort_unless(
            $user->role === User::ROLE_DRIVER
                && $driverId !== null
                && (string) $driverId === (string) $shift->driver_id,
            403
        );

        $data = $request->validate(['action' => ['required', Rule::in(['check_in', 'check_out'])]]);
        try {
            $schedule->recordAttendance($shift, $data['action']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Attendance recorded.');
    }

    public function cancel(Request $request, DriverShift $shift, DriverScheduleService $schedule): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_FLEET_MANAGER, 403);
        try {
            $schedule->cancel($shift);
        } catch (DomainException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back()->with('success', 'Shift cancelled.');
    }
}
