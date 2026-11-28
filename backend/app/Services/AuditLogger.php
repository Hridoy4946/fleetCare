<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

/**
 * AuditLogger
 *
 * Feature 20 — System Audit Trail & Administrative Activity Logging
 *
 * Domain service for recording immutable audit trail events, computing
 * structured Before/After diffs, and enforcing auditor access policies.
 */
class AuditLogger
{
    /**
     * Roles authorized to view and export the system audit trail.
     */
    public const AUTHORIZED_ROLES = [
        User::ROLE_SUPER_ADMIN,
        User::ROLE_FLEET_MANAGER,
        User::ROLE_ADMIN,
        User::ROLE_MANAGER,
    ];

    /**
     * Record an immutable audit entry.
     */
    public function log(
        string $action,
        string $entity,
        string $entityId,
        ?array $before = null,
        ?array $after = null,
        ?User $actor = null,
        ?string $summary = null,
        array $metadata = []
    ): AuditLog {
        return AuditLog::record(
            action:   $action,
            entity:   $entity,
            entityId: $entityId,
            before:   $before,
            after:    $after,
            actor:    $actor,
            summary:  $summary,
            metadata: $metadata,
        );
    }

    /**
     * Record a blocked trip dispatch attempt for compliance auditing.
     */
    public function logDispatchBlocked(
        string $vehicleId,
        string $driverId,
        array $errors,
        ?User $actor = null
    ): AuditLog {
        return $this->log(
            action:   'trip.dispatch_blocked',
            entity:   'Vehicle',
            entityId: $vehicleId,
            before:   null,
            after:    [
                'vehicle_id' => $vehicleId,
                'driver_id'  => $driverId,
                'reasons'    => array_values($errors),
            ],
            actor:    $actor,
            summary:  'Dispatch blocked for Vehicle #' . $vehicleId . ': ' . implode('; ', $errors),
        );
    }

    /**
     * Record a user role or status administrative change.
     */
    public function logRoleChange(
        User $targetUser,
        ?string $oldRole,
        string $newRole,
        ?User $actor = null
    ): AuditLog {
        return $this->log(
            action:   'user.role_changed',
            entity:   'User',
            entityId: (string) $targetUser->getKey(),
            before:   ['role' => $oldRole, 'is_active' => $targetUser->is_active],
            after:    ['role' => $newRole, 'is_active' => $targetUser->is_active],
            actor:    $actor,
            summary:  "User [{$targetUser->email}] role changed from [{$oldRole}] to [{$newRole}]",
        );
    }

    /**
     * Determine whether a user is authorized to view/export audit logs.
     */
    public function canView(?User $user): bool
    {
        return $user !== null
            && (bool) $user->is_active
            && in_array($user->role, self::AUTHORIZED_ROLES, true);
    }

    /**
     * Compute a field-by-field Before vs. After diff for display in audit_logs.show.
     *
     * @return array<int, array{field: string, before: mixed, after: mixed, changed: bool}>
     */
    public function computeDiff(?array $before, ?array $after): array
    {
        $before = $before ?? [];
        $after  = $after ?? [];

        $keys = array_values(array_unique(array_merge(array_keys($before), array_keys($after))));
        $rows = [];

        foreach ($keys as $key) {
            $bVal = $before[$key] ?? null;
            $aVal = $after[$key] ?? null;

            $rows[] = [
                'field'   => (string) $key,
                'before'  => $bVal,
                'after'   => $aVal,
                'changed' => $this->normalizeForCompare($bVal) !== $this->normalizeForCompare($aVal),
            ];
        }

        return $rows;
    }

    private function normalizeForCompare(mixed $val): string
    {
        if ($val === null) {
            return '__NULL__';
        }
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        if (is_array($val) || is_object($val)) {
            return json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return (string) $val;
    }
}
