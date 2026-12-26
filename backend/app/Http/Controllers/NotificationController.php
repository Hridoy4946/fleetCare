<?php

namespace App\Http\Controllers;

use App\Services\NotificationBellService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Dismiss all currently active notification bell alerts for the authenticated user.
     * POST /notifications/clear
     */
    public function clear(Request $request, NotificationBellService $bell): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $bell->dismissAll($user);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'    => true,
                'state' => $bell->stateForUser($user->fresh()),
            ]);
        }

        return back();
    }

    /**
     * Restore any dismissed notification bell alerts for the authenticated user.
     * POST /notifications/restore
     */
    public function restore(Request $request, NotificationBellService $bell): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $bell->restoreAll($user);

        if ($request->expectsJson()) {
            return response()->json([
                'ok'    => true,
                'state' => $bell->stateForUser($user->fresh()),
            ]);
        }

        return back();
    }
}
