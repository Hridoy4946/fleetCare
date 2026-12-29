<?php

namespace App\Services;

use App\Models\Trip;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Feature 14: issue and store one waybill after a successful dispatch. */
class WaybillService
{
    public function snapshot(Trip $trip): array
    {
        $trip->loadMissing(['vehicle', 'driver.user', 'clientBooking']);

        return [
            // The full trip ObjectId is unique; do not truncate it for references.
            'reference' => 'WB-'.strtoupper((string) $trip->getKey()),
            'issued_at' => now()->toIso8601String(),
            'trip_id' => (string) $trip->getKey(),
            'vehicle' => $trip->vehicle?->plate_number ?? 'N/A',
            'vehicle_description' => trim(($trip->vehicle?->make ?? '').' '.($trip->vehicle?->model ?? '')),
            'driver' => $trip->driver?->full_name ?: ($trip->driver?->user?->name ?? 'N/A'),
            'license' => $trip->driver?->license_number ?? 'N/A',
            'origin' => $trip->route_details['origin'] ?? '',
            'destination' => $trip->route_details['destination'] ?? '',
            'distance_km' => $trip->route_details['distance_km'] ?? null,
            'departure' => $trip->scheduled_time?->format('d M Y, H:i'),
            'arrival' => $trip->scheduled_end_time?->format('d M Y, H:i'),
            'timezone' => config('app.timezone'),
            'purpose' => $trip->purpose,
            'notes' => $trip->notes,
            'load_details' => $trip->clientBooking?->load_size ?? 'Not recorded',
            'issued_by' => auth()->user()?->name ?? 'Fleet Manager',
            'pdf_path' => null,
        ];
    }

    public function path(Trip $trip): string
    {
        $id = (string) $trip->getKey();
        if (! preg_match('/^[a-f0-9]{24}$/i', $id)) {
            throw new RuntimeException('Invalid trip identifier.');
        }
        return storage_path('app/private/waybills/'.$id.'.pdf');
    }

    public function available(Trip $trip): bool
    {
        return ! empty($trip->waybill['pdf_path']) && is_file($this->path($trip));
    }

    public function generate(Trip $trip): void
    {
        if (! $trip->waybill || $trip->status === Trip::STATUS_CANCELLED) {
            throw new RuntimeException('This trip has no active waybill.');
        }
        $document = $trip->waybill;
        $pdf = new Dompdf(new Options([
            'isRemoteEnabled' => false, 'isPhpEnabled' => false,
            'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans',
        ]));
        $pdf->loadHtml(view('waybills.pdf', compact('document'))->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        // Laravel handles private file storage; no separate recovery workflow.
        $this->path($trip); // Validate the identifier before using it as a filename.
        $relativePath = 'waybills/'.(string) $trip->getKey().'.pdf';
        Storage::build([
            'driver' => 'local', 'root' => storage_path('app/private'),
            'visibility' => 'private', 'throw' => true,
        ])->put($relativePath, $pdf->output());
        $document['pdf_path'] = $relativePath;
        $document['pdf_generated_at'] = now()->toIso8601String();
        $trip->forceFill(['waybill' => $document])->save();
    }
}
