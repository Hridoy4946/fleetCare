<?php

namespace Database\Seeders;

use App\Models\SparePart;
use App\Models\Tire;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/** Non-destructive demo seed: safe to run again, no fleet or team records deleted. */
class ProjuktiDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Dhaka Auto Repair Hub', 'category' => 'Repair Workshop', 'phone' => '+8801700000001', 'contact_person' => 'Workshop Desk', 'address' => 'Tejgaon, Dhaka'],
            ['name' => 'Metro Fleet Spares', 'category' => 'Spare Parts Supplier', 'phone' => '+8801700000002', 'contact_person' => 'Warehouse Desk', 'address' => 'Motijheel, Dhaka'],
            ['name' => 'RoadSafe Tire Services', 'category' => 'Tire Supplier', 'phone' => '+8801700000003', 'contact_person' => 'Service Desk', 'address' => 'Uttara, Dhaka'],
        ] as $vendor) {
            Vendor::firstOrCreate(['name' => $vendor['name']], $vendor + ['active' => true, 'jobs_completed' => 0]);
        }
        foreach ([
            ['sku' => 'OIL-15W40-1L', 'name' => 'Engine Oil 15W40', 'category' => 'Lubricant', 'unit' => 'litre', 'unit_cost' => 450, 'reorder_level' => 8],
            ['sku' => 'GASKET-SET', 'name' => 'Engine Gasket Set', 'category' => 'Engine', 'unit' => 'set', 'unit_cost' => 2500, 'reorder_level' => 3],
            ['sku' => 'FILTER-OIL', 'name' => 'Oil Filter', 'category' => 'Filter', 'unit' => 'piece', 'unit_cost' => 650, 'reorder_level' => 6],
            ['sku' => 'BATTERY-12V', 'name' => '12V Battery', 'category' => 'Battery', 'unit' => 'piece', 'unit_cost' => 7500, 'reorder_level' => 2],
        ] as $part) {
            SparePart::firstOrCreate(['sku' => $part['sku']], $part + ['stock_quantity' => 0, 'active' => true]);
        }
        foreach ([
            ['serial_number' => 'TIRE-DEMO-1001', 'brand' => 'Apollo', 'size' => '205/75R16', 'purchase_cost' => 9200, 'current_tread_mm' => 8.0],
            ['serial_number' => 'TIRE-DEMO-1002', 'brand' => 'Apollo', 'size' => '205/75R16', 'purchase_cost' => 9200, 'current_tread_mm' => 2.8],
        ] as $tire) {
            Tire::firstOrCreate(['serial_number' => $tire['serial_number']], $tire + [
                'status' => Tire::STATUS_IN_STOCK, 'min_tread_mm' => 3,
                'replacement_required' => $tire['current_tread_mm'] < 3,
                'rotation_history' => [], 'tread_history' => [],
            ]);
        }
        $this->command?->info('Projukti demo records added. Receive inventory via UI to create an auditable stock ledger.');
    }
}
