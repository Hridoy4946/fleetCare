<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Driver\Session;

class WorkOrderClosureService
{
    public function close(
        WorkOrder $workOrder,
        array $input,
        User $actor
    ): void {
        abort_unless(
            $actor->is_active
            && in_array($actor->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        $data = Validator::make($input, [
            'closure_confirmed' => ['required', 'accepted'],
            'service_interval_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'service_interval_km' => [
                'nullable', 'numeric', 'min:1', 'max:1000000',
            ],
        ])->validate();

        $client = \App\Support\MongoConnection::client(
            config('database.connections.mongodb.dsn'),
            [],
            [
                'typeMap' => [
                    'root' => 'array',
                    'document' => 'array',
                    'array' => 'array',
                ],
            ]
        );

        $database = $client->selectDatabase(
            config('database.connections.mongodb.database')
        );

        $orders = $database->selectCollection('work_orders');
        $vehicles = $database->selectCollection('vehicles');
        $audits = $database->selectCollection('audit_logs');
        $orderId = new ObjectId((string) $workOrder->getKey());
        $session = $client->startSession();

        try {
            \MongoDB\with_transaction(
                $session,
                function (Session $session) use (
                    $orders,
                    $vehicles,
                    $audits,
                    $orderId,
                    $data,
                    $actor
                ): void {
                    $options = ['session' => $session];

                    $order = $orders->findOne([
                        '_id' => $orderId,
                        'deleted_at' => null,
                    ], $options);

                    if (!$order) {
                        throw ValidationException::withMessages([
                            'status' => 'Work order not found.',
                        ]);
                    }

                    // A repeated closure must not post the cost again.
                    if ($order['status'] === WorkOrder::STATUS_CLOSED) {
                        return;
                    }

                    if ($order['status'] !== WorkOrder::STATUS_COMPLETED) {
                        throw ValidationException::withMessages([
                            'status' => 'Only a Completed order can be closed.',
                        ]);
                    }

                    if (
                        !($order['completed_date'] ?? null) instanceof UTCDateTime
                        || !($order['parts_reviewed_at'] ?? null) instanceof UTCDateTime
                    ) {
                        throw ValidationException::withMessages([
                            'status' =>
                                'Completion date and parts review are required.',
                        ]);
                    }

                    $vehicleId = new ObjectId($order['vehicle_id']);
                    $vehicle = $vehicles->findOne([
                        '_id' => $vehicleId,
                        'deleted_at' => null,
                    ], $options);

                    if (
                        !$vehicle
                        || !in_array($vehicle['lifecycle_state'] ?? '', [
                            Vehicle::LIFECYCLE_ACTIVE,
                            Vehicle::LIFECYCLE_IN_MAINTENANCE,
                        ], true)
                    ) {
                        throw ValidationException::withMessages([
                            'vehicle_id' =>
                                'The vehicle must exist and must not be retired.',
                        ]);
                    }

                    $serviceKm = $order['odometer_at_service'] ?? null;
                    $cost = $order['cost'] ?? null;

                    if (
                        !is_numeric($serviceKm)
                        || !is_finite((float) $serviceKm)
                        || (float) $serviceKm < 0
                        || !is_numeric($cost)
                        || !is_finite((float) $cost)
                        || (float) $cost < 0
                    ) {
                        throw ValidationException::withMessages([
                            'status' => 'Valid service mileage and cost are required.',
                        ]);
                    }

                    $serviceKm = (float) $serviceKm;
                    $cost = round((float) $cost, 2);
                    $timestamp = new UTCDateTime();

                    $vehicleChanges = [
                        'odometer_km' => max(
                            (float) ($vehicle['odometer_km'] ?? 0),
                            $serviceKm
                        ),
                        'updated_at' => $timestamp,
                    ];

                    $interval = null;

                    if ($order['scope'] === WorkOrder::SCOPE_PREVENTIVE) {
                        $interval = $data['service_interval_km'] ?? null;

                        if ($interval === null) {
                            throw ValidationException::withMessages([
                                'service_interval_km' =>
                                    'Enter the next service interval in kilometres.',
                            ]);
                        }

                        if (
                            $serviceKm < (float) ($vehicle['last_service_km'] ?? 0)
                        ) {
                            throw ValidationException::withMessages([
                                'odometer_at_service' =>
                                    'This service predates the latest recorded service mileage.',
                            ]);
                        }

                        $interval = (float) $interval;
                        if (isset($vehicle['last_service_at']) && $vehicle['last_service_at'] instanceof UTCDateTime
                            && $vehicle['last_service_at']->toDateTime() > $order['completed_date']->toDateTime()) {
                            throw ValidationException::withMessages(['status' => 'A newer preventive service is already recorded.']);
                        }
                        $vehicleChanges['last_service_at'] = $order['completed_date'];
                        $nextDate = $order['completed_date']->toDateTime();
                        $nextDate->modify('+' . (int) $data['service_interval_days'] . ' days');
                        $vehicleChanges['next_service_at'] = new UTCDateTime($nextDate);
                        $vehicleChanges['last_service_km'] = $serviceKm;
                        $vehicleChanges['next_service_km'] =
                            $serviceKm + $interval;
                    }

                    $vehicles->updateOne(
                        ['_id' => $vehicleId],
                        [
                            '$set' => $vehicleChanges,
                            '$inc' => ['total_maintenance_cost' => !empty($order['legacy_cost_posted']) ? 0 : $cost],
                        ],
                        $options
                    );

                    $orders->updateOne(
                        ['_id' => $orderId],
                        ['$set' => [
                            'status' => WorkOrder::STATUS_CLOSED,
                            'closed_at' => $timestamp,
                            'closed_by' => (string) $actor->getKey(),
                            'cost_posted_at' => $order['cost_posted_at'] ?? $timestamp,
                            'posted_cost' => $cost,
                            'service_interval_km' => $interval,
                            'service_interval_days' => $interval !== null ? (int)$data['service_interval_days'] : null,
                            'updated_at' => $timestamp,
                        ]],
                        $options
                    );

                    // Match the existing AuditLog model's JSON array cast.
                    $payload = [
                        'before' => [
                            'status' => $order['status'],
                            'last_service_km' => $vehicle['last_service_km'] ?? null,
                            'next_service_km' => $vehicle['next_service_km'] ?? null,
                            'total_maintenance_cost' =>
                                $vehicle['total_maintenance_cost'] ?? 0,
                        ],
                        'after' => [
                            'status' => WorkOrder::STATUS_CLOSED,
                            'vehicle_id' => (string) $vehicleId,
                            'posted_cost' => $cost,
                            'last_service_km' =>
                                $vehicleChanges['last_service_km']
                                ?? $vehicle['last_service_km']
                                ?? null,
                            'next_service_km' =>
                                $vehicleChanges['next_service_km']
                                ?? $vehicle['next_service_km']
                                ?? null,
                        ],
                    ];

                    $audits->insertOne([
                        'actor_id' => (string) $actor->getKey(),
                        'actor_name' => $actor->name,
                        'actor_role' => $actor->role,
                        'action' => 'work_order.closed',
                        'entity' => 'WorkOrder',
                        'entity_id' => (string) $orderId,
                        'before_after_payload' => json_encode(
                            $payload,
                            JSON_THROW_ON_ERROR
                        ),
                        'ip_address' => request()->ip(),
                        'user_agent' => request()->userAgent(),
                        'timestamp' => $timestamp,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ], $options);
                }
            );
        } finally {
            $session->endSession();
        }
    }
}
