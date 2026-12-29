<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Driver\Session;

class WorkOrderInventoryService
{
    public function issue(
        WorkOrder $workOrder,
        array $input,
        User $actor
    ): string {
        abort_unless(
            $actor->is_active
            && in_array($actor->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        $data = Validator::make($input, [
            'request_id' => ['required', 'uuid'],
            'spare_part_id' => [
                'required', 'string', 'regex:/^[a-f0-9]{24}$/i',
            ],
            'quantity' => [
                'required', 'numeric', 'min:0.001', 'max:1000000',
            ],
        ])->validate();

        $quantity = (float) $data['quantity'];

        if (abs($quantity - round($quantity, 3)) > 0.0000001) {
            throw ValidationException::withMessages([
                'quantity' => 'Use at most three decimal places.',
            ]);
        }

        $quantity = round($quantity, 3);
        $movementRef = 'MOV-' . strtolower($data['request_id']);
        $partId = new ObjectId($data['spare_part_id']);
        $orderId = new ObjectId((string) $workOrder->getKey());
        $actorId = (string) $actor->getKey();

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

        $parts = $database->selectCollection('spare_parts');
        $orders = $database->selectCollection('work_orders');
        $movements = $database->selectCollection('stock_movements');
        $session = $client->startSession();

        try {
            \MongoDB\with_transaction(
                $session,
                function (Session $session) use (
                    $parts,
                    $orders,
                    $movements,
                    $partId,
                    $orderId,
                    $actorId,
                    $quantity,
                    $movementRef
                ): void {
                    $options = ['session' => $session];

                    // Replaying the same request must not deduct stock twice.
                    $existing = $movements->findOne(
                        ['movement_ref' => $movementRef],
                        $options
                    );

                    if ($existing) {
                        $sameIssue =
                            ($existing['type'] ?? '') === 'issue'
                            && ($existing['spare_part_id'] ?? '') === (string) $partId
                            && ($existing['work_order_id'] ?? '') === (string) $orderId
                            && ($existing['actor_id'] ?? '') === $actorId
                            && (float) ($existing['quantity'] ?? 0) === $quantity;

                        if (!$sameIssue) {
                            throw ValidationException::withMessages([
                                'request_id' =>
                                    'This form was already used for another stock movement. Refresh the page.',
                            ]);
                        }

                        return;
                    }

                    $order = $orders->findOne([
                        '_id' => $orderId,
                        'deleted_at' => null,
                    ], $options);

                    if (!$order || !in_array(
                        $order['status'] ?? '',
                        [
                            WorkOrder::STATUS_APPROVED,
                            WorkOrder::STATUS_IN_PROGRESS,
                        ],
                        true
                    )) {
                        throw ValidationException::withMessages([
                            'status' =>
                                'Parts can only be issued to an Approved or In Progress work order.',
                        ]);
                    }

                    $part = $parts->findOne(
                        ['_id' => $partId],
                        $options
                    );

                    if (!$part || !($part['is_active'] ?? false)) {
                        throw ValidationException::withMessages([
                            'spare_part_id' => 'Choose an active spare part.',
                        ]);
                    }

                    if (
                        ($part['unit'] ?? '') !== 'litre'
                        && abs($quantity - round($quantity)) > 0.0000001
                    ) {
                        throw ValidationException::withMessages([
                            'quantity' =>
                                'Pieces, sets and bottles require whole quantities.',
                        ]);
                    }

                    $before = (float) ($part['quantity_in_stock'] ?? 0);

                    if ($quantity > $before) {
                        throw ValidationException::withMessages([
                            'quantity' =>
                                'Insufficient stock. Available quantity: ' . $before,
                        ]);
                    }

                    // Use the catalog price, not a price submitted by the browser.
                    $unitCost = round(
                        (float) (string) ($part['unit_cost'] ?? 0),
                        2
                    );

                    if (!is_finite($unitCost) || $unitCost < 0) {
                        throw ValidationException::withMessages([
                            'spare_part_id' =>
                                'This part has an invalid catalog price.',
                        ]);
                    }

                    $after = round($before - $quantity, 3);
                    $timestamp = new UTCDateTime();

                    $consumed = $order['parts_consumed'] ?? [];
                    $storedAsJson = is_string($consumed);

                    // Existing records may store the parts list as JSON text.
                    if ($storedAsJson) {
                        try {
                            $consumed = json_decode(
                                $consumed,
                                true,
                                512,
                                JSON_THROW_ON_ERROR
                            );
                        } catch (\JsonException $e) {
                            throw ValidationException::withMessages([
                                'parts_consumed' =>
                                    'The saved parts list is invalid. No stock was changed.',
                            ]);
                        }
                    }

                    if (!is_array($consumed) || !array_is_list($consumed)) {
                        throw ValidationException::withMessages([
                            'parts_consumed' =>
                                'The saved parts list must be a list. No stock was changed.',
                        ]);
                    }

                    foreach ($consumed as $savedPart) {
                        if (!is_array($savedPart)) {
                            throw ValidationException::withMessages([
                                'parts_consumed' =>
                                    'A saved part entry is invalid. No stock was changed.',
                            ]);
                        }
                    }


                    $consumed[] = [
                        'movement_ref' => $movementRef,
                        'spare_part_id' => (string) $partId,
                        'sku' => $part['sku'],
                        'name' => $part['name'],
                        'qty' => $quantity,
                        'unit_cost' => $unitCost,
                    ];

                    $partsTotal = 0.0;

                    foreach ($consumed as $line) {
                        $partsTotal +=
                            (float) ($line['qty'] ?? 0)
                            * (float) (string) ($line['unit_cost'] ?? 0);
                    }

                    $totalCost = round(
                        $partsTotal
                        + (float) (string) ($order['labor_cost'] ?? 0),
                        2
                    );

                    $parts->updateOne(
                        ['_id' => $partId],
                        ['$set' => [
                            'quantity_in_stock' => $after,
                            'updated_at' => $timestamp,
                        ]],
                        $options
                    );

                    $orders->updateOne(
                        ['_id' => $orderId],
                        ['$set' => [
                            'parts_consumed' => $storedAsJson
                                ? json_encode($consumed, JSON_THROW_ON_ERROR)
                                : $consumed,
                            'cost' => $totalCost,
                            'updated_at' => $timestamp,
                        ]],
                        $options
                    );

                    $movements->insertOne([
                        'movement_ref' => $movementRef,
                        'spare_part_id' => (string) $partId,
                        'work_order_id' => (string) $orderId,
                        'type' => 'issue',
                        'quantity' => $quantity,
                        'balance_before' => $before,
                        'balance_after' => $after,
                        'unit_cost' => $unitCost,
                        'reference' => 'WO-' . (string) $orderId,
                        'actor_id' => $actorId,
                        'occurred_at' => $timestamp,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ], $options);
                }
            );
        } finally {
            $session->endSession();
        }

        return $movementRef;
    }
}
