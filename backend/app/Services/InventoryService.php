<?php

namespace App\Services;

use App\Models\SparePart;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Driver\Session;

class InventoryService
{
    public function receive(
        SparePart $part,
        array $input,
        User $actor
    ): string {
        abort_unless(
            $actor->is_active
            && in_array($actor->role, [
                'super_admin',
                'fleet_manager',
                'maintenance_staff',
                'manager',
                'admin',
            ], true),
            403
        );

        $data = Validator::make($input, [
            'request_id' => ['required', 'uuid'],
            'quantity' => [
                'required', 'numeric', 'min:0.001', 'max:1000000',
            ],
            'unit_cost' => [
                'required', 'numeric', 'min:0', 'max:100000000',
            ],
            'reference' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $quantity = (float) $data['quantity'];

        if (abs($quantity - round($quantity, 3)) > 0.0000001) {
            throw ValidationException::withMessages([
                'quantity' => 'Use at most three decimal places.',
            ]);
        }

        $quantity = round($quantity, 3);
        $unitCost = round((float) $data['unit_cost'], 2);
        $movementRef = 'MOV-' . strtolower($data['request_id']);

        // Uses the local replica-set URI configured in .env.
        $client = \App\Support\MongoConnection::client(
            config('database.connections.mongodb.dsn')
        );

        $database = $client->selectDatabase(
            config('database.connections.mongodb.database')
        );

        $parts = $database->selectCollection('spare_parts');
        $movements = $database->selectCollection('stock_movements');
        $partId = new ObjectId((string) $part->getKey());
        $session = $client->startSession();

        try {
            \MongoDB\with_transaction(
                $session,
                function (Session $session) use (
                    $parts,
                    $movements,
                    $partId,
                    $quantity,
                    $unitCost,
                    $movementRef,
                    $data,
                    $actor
                ): void {
                    $options = ['session' => $session];
                    // Reusing the same form must not receive stock twice.
                    $existing = $movements->findOne(
                        ['movement_ref' => $movementRef],
                        $options
                    );

                    if ($existing) {
                        $sameReceipt =
                            (string) $existing['spare_part_id'] === (string) $partId
                            && (string) $existing['actor_id'] === (string) $actor->getKey()
                            && $existing['type'] === 'receipt'
                            && (float) $existing['quantity'] === $quantity
                            && (float) $existing['unit_cost'] === $unitCost
                            && $existing['reference'] === $data['reference']
                            && ($existing['notes'] ?? null) === ($data['notes'] ?? null);

                        if (!$sameReceipt) {
                            throw ValidationException::withMessages([
                                'request_id' =>
                                    'This form was already used for a different receipt. Refresh the inventory page and try again.',
                            ]);
                        }

                        // Already recorded: leave the stock and ledger unchanged.
                        return;
                    }

                    $current = $parts->findOne(
                        ['_id' => $partId],
                        $options
                    );

                    if (!$current || !($current['is_active'] ?? false)) {
                        throw ValidationException::withMessages([
                            'spare_part_id' =>
                                'Choose an existing active spare part.',
                        ]);
                    }

                    if (
                        ($current['unit'] ?? '') !== 'litre'
                        && abs($quantity - round($quantity)) > 0.0000001
                    ) {
                        throw ValidationException::withMessages([
                            'quantity' =>
                                'Pieces, sets and bottles require whole quantities.',
                        ]);
                    }

                    $before = (float) (
                        $current['quantity_in_stock'] ?? 0
                    );
                    $after = round($before + $quantity, 3);
                    $timestamp = new UTCDateTime();

                    $parts->updateOne(
                        ['_id' => $partId],
                        ['$set' => [
                            'quantity_in_stock' => $after,
                            'updated_at' => $timestamp,
                        ]],
                        $options
                    );

                    $movements->insertOne([
                        'movement_ref' => $movementRef,
                        'spare_part_id' => (string) $partId,
                        'type' => 'receipt',
                        'quantity' => $quantity,
                        'balance_before' => $before,
                        'balance_after' => $after,
                        'unit_cost' => $unitCost,
                        'reference' => $data['reference'],
                        'notes' => $data['notes'] ?? null,
                        'actor_id' => (string) $actor->getKey(),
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
