<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\DriverDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * DriverDocumentController
 *
 * Feature 2: Driver License & Compliance Document Vault
 * Secure storage of driver NID, driving license, medical clearance, and training certificates with expiry dates.
 */
class DriverDocumentController extends Controller
{
    /**
     * Upload and store a compliance document in the vault.
     * POST /drivers/{driver}/documents
     */
    public function store(Request $request, Driver $driver): RedirectResponse
    {
        $validated = $request->validate([
            'document_type'   => 'required|in:' . implode(',', DriverDocument::DOCUMENT_TYPES),
            'document_number' => 'nullable|string|max:100',
            'issue_date'      => 'nullable|date',
            'expiry_date'     => 'nullable|date',
            'document_file'   => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240', // Max 10MB
            'notes'           => 'nullable|string|max:500',
        ]);

        $file = $request->file('document_file');
        $fileName = time() . '_' . preg_replace('/[^A-Za-z0-9\._-]/', '', $file->getClientOriginalName());
        
        // Store securely on the local private disk or public storage
        $storedPath = $file->storeAs('driver_vault/' . $driver->getKey(), $fileName, 'local');

        $doc = DriverDocument::create([
            'driver_id'       => (string) $driver->getKey(),
            'document_type'   => $validated['document_type'],
            'document_number' => $validated['document_number'] ?? null,
            'issue_date'      => $validated['issue_date'] ?? null,
            'expiry_date'     => $validated['expiry_date'] ?? null,
            'file_path'       => $storedPath,
            'file_name'       => $file->getClientOriginalName(),
            'file_size'       => $file->getSize(),
            'mime_type'       => $file->getClientMimeType(),
            'status'          => DriverDocument::STATUS_VALID,
            'verified_by'     => auth()->user()?->name ?? 'Fleet Manager',
            'verified_at'     => now(),
            'notes'           => $validated['notes'] ?? null,
        ]);

        // Sync driver's primary expiry dates if this document updates them
        if ($validated['document_type'] === DriverDocument::TYPE_DRIVING_LICENSE && !empty($validated['expiry_date'])) {
            $driver->update([
                'license_expiry' => $validated['expiry_date'],
                'license_number' => $validated['document_number'] ?? $driver->license_number,
            ]);
        } elseif ($validated['document_type'] === DriverDocument::TYPE_MEDICAL_CLEARANCE && !empty($validated['expiry_date'])) {
            $driver->update([
                'medical_clearance_expiry' => $validated['expiry_date'],
            ]);
        } elseif ($validated['document_type'] === DriverDocument::TYPE_NID && !empty($validated['document_number'])) {
            $driver->update([
                'NID' => $validated['document_number'],
            ]);
        }

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'driver_document.uploaded',
                entity: 'DriverDocument',
                entityId: (string) $doc->getKey(),
                before: null,
                after: [
                    'driver_id'     => (string) $driver->getKey(),
                    'document_type' => $doc->document_type,
                    'file_name'     => $doc->file_name,
                    'expiry_date'   => $doc->expiry_date?->toDateString(),
                ]
            );
        }

        return redirect()->route('drivers.show', $driver)
            ->with('success', "Document [{$doc->document_type}] securely uploaded to vault.");
    }

    /**
     * Download or view a stored compliance document.
     * GET /drivers/{driver}/documents/{document}/download
     */
    public function download(Driver $driver, DriverDocument $document): StreamedResponse|BinaryFileResponse|RedirectResponse
    {
        // Verify document belongs to driver
        if ((string) $document->driver_id !== (string) $driver->getKey()) {
            abort(403, 'Unauthorized access to document.');
        }

        if (! $document->file_path || ! Storage::disk('local')->exists($document->file_path)) {
            return back()->with('error', 'No file is stored for this document. Upload it again to download it.');
        }

        return Storage::disk('local')->download($document->file_path, $document->file_name);
    }

    /**
     * Delete a document from the vault.
     * DELETE /drivers/{driver}/documents/{document}
     */
    public function destroy(Driver $driver, DriverDocument $document): RedirectResponse
    {
        if ((string) $document->driver_id !== (string) $driver->getKey()) {
            abort(403, 'Unauthorized.');
        }

        if ($document->file_path && Storage::disk('local')->exists($document->file_path)) {
            Storage::disk('local')->delete($document->file_path);
        }

        $document->delete();

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'driver_document.deleted',
                entity: 'DriverDocument',
                entityId: (string) $document->getKey(),
                before: $document->toArray(),
                after: ['deleted_at' => now()]
            );
        }

        return redirect()->route('drivers.show', $driver)
            ->with('success', "Document [{$document->document_type}] removed from vault.");
    }
}

