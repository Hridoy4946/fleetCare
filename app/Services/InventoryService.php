<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SparePart;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /** Two-document receipt: stock quantity + immutable movement, within one Mongo transaction. */
    public function receive(SparePart $part, int $quantity, string $notes = ''): void
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'The received quantity must be at least one.']);
        }
        DB::connection('mongodb')->transaction(function () use ($part, $quantity, $notes): void {
            $before = (int) $part->fresh()->stock_quantity;
            SparePart::where('_id', (string) $part->getKey())->increment('stock_quantity', $quantity);
            StockMovement::create([
                'spare_part_id' => (string) $part->getKey(), 'movement_type' => 'receipt',
                'quantity_delta' => $quantity, 'quantity_before' => $before, 'quantity_after' => $before + $quantity,
                'unit_cost' => (float) $part->unit_cost, 'reference_type' => 'stock_receipt',
                'actor_id' => (string) auth()->id(), 'notes' => $notes,
            ]);
            app(ReorderAlertService::class)->reconcile($part->fresh());
            AuditLog::record('inventory.received', 'SparePart', (string) $part->getKey(), ['stock_quantity' => $before], ['stock_quantity' => $before + $quantity]);
        });
    }

    /** Call ONLY inside the enclosing work-order completion transaction. */
    public function consumeForWorkOrder(WorkOrder $workOrder): array
    {
        if ($workOrder->parts_consumed && count($workOrder->parts_consumed) > 0) {
            // Preserve legacy records created before an inventory ledger existed.
            // Their parts were already recorded; never deduct them a second time.
            if (! ($workOrder->parts_planned ?? [])) {
                return array_map(function ($line) {
                    $line['line_total'] = (float) ($line['qty'] ?? 0) * (float) ($line['unit_cost'] ?? 0);
                    return $line;
                }, $workOrder->parts_consumed);
            }
            throw ValidationException::withMessages(['parts' => 'This work order already has consumed parts.']);
        }
        $planned = $workOrder->parts_planned ?? [];
        if (count($planned) === 0 && ! $workOrder->no_parts_required) {
            throw ValidationException::withMessages(['parts' => 'Record planned parts or explicitly select No parts required before completion.']);
        }

        $consumed = [];
        $ids = [];
        foreach ($planned as $line) {
            $id = (string) ($line['spare_part_id'] ?? '');
            $qty = (int) ($line['qty'] ?? 0);
            if ($qty < 1 || isset($ids[$id]) || ! $id) {
                throw ValidationException::withMessages(['parts' => 'Each spare part must be unique with a positive integer quantity.']);
            }
            $ids[$id] = true;
            $part = SparePart::find($id);
            if (! $part || ! $part->active) {
                throw ValidationException::withMessages(['parts' => 'A planned spare part is unavailable or inactive.']);
            }
            $before = (int) $part->stock_quantity;
            // The conditional decrement is atomic and prevents negative stock, including under contention.
            $changed = SparePart::where('_id', $id)->where('stock_quantity', '>=', $qty)->decrement('stock_quantity', $qty);
            if ($changed !== 1) {
                throw ValidationException::withMessages(['parts' => "Insufficient stock for {$part->sku} ({$part->name})."]);
            }
            $unitCost = (float) $part->unit_cost;
            app(ReorderAlertService::class)->reconcile($part->fresh());
            $consumed[] = ['spare_part_id' => $id, 'sku' => $part->sku, 'part_name' => $part->name, 'qty' => $qty, 'unit_cost' => $unitCost, 'line_total' => $qty * $unitCost];
            StockMovement::create([
                'spare_part_id' => $id, 'movement_type' => 'work_order_consumption',
                'quantity_delta' => -$qty, 'quantity_before' => $before, 'quantity_after' => $before - $qty,
                'unit_cost' => $unitCost, 'reference_type' => 'work_order',
                'reference_id' => (string) $workOrder->getKey(), 'actor_id' => (string) auth()->id(),
                'notes' => "Parts consumed for work order #{$workOrder->getKey()}",
            ]);
        }
        return $consumed;
    }
}
