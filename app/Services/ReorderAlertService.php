<?php

namespace App\Services;

use App\Models\ReorderAlert;
use App\Models\SparePart;

/** One alert per SKU; raised at/below reorder point and resolved on replenishment. */
class ReorderAlertService
{
    public function reconcile(SparePart $part): void
    {
        $id = (string) $part->getKey();
        $record = ReorderAlert::where('spare_part_id', $id)->first();
        if ($part->isLowStock() && $part->active) {
            $fields = [
                'sku' => $part->sku, 'name' => $part->name,
                'current_stock' => (int) $part->stock_quantity,
                'reorder_level' => (int) $part->reorder_level,
                'status' => 'Open', 'resolved_at' => null,
            ];
            if ($record) {
                if ($record->status !== 'Open') $fields['raised_at'] = now();
                $record->update($fields);
            } else {
                ReorderAlert::create($fields + ['spare_part_id' => $id, 'raised_at' => now()]);
            }
        } elseif ($record && $record->status === 'Open') {
            $record->update(['status' => 'Resolved', 'current_stock' => (int) $part->stock_quantity, 'resolved_at' => now()]);
        }
    }
}
