<?php

namespace App\Http\Controllers;

use App\Services\BulkFleetImportService;
use Illuminate\Http\Request;

/**
 * ImportController
 *
 * Feature 19 — Bulk Asset & Fleet Data Import Processor with Validation
 *
 * Routes:
 *   GET  /imports              → index (upload form + instructions)
 *   POST /imports              → store (process uploaded file)
 *   GET  /imports/template     → template (download sample CSV)
 */
class ImportController extends Controller
{
    public function __construct(private BulkFleetImportService $importService) {}

    // -----------------------------------------------------------------------
    // Import Dashboard
    // -----------------------------------------------------------------------

    public function index()
    {
        return view('imports.index', [
            'types' => BulkFleetImportService::SUPPORTED_TYPES,
        ]);
    }

    // -----------------------------------------------------------------------
    // Process Upload
    // -----------------------------------------------------------------------

    public function store(Request $request)
    {
        $request->validate([
            'import_type' => 'required|in:' . implode(',', BulkFleetImportService::SUPPORTED_TYPES),
            'file'        => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $type    = $request->input('import_type');
        $file    = $request->file('file');
        $dryRun  = (bool) $request->boolean('dry_run', false);

        // Reject Excel files explicitly
        $extension = strtolower($file->getClientOriginalExtension());
        if (in_array($extension, ['xlsx', 'xls', 'ods'], true)) {
            return back()->withErrors([
                'file' => 'Excel format is not supported. Please export your spreadsheet as CSV (.csv) and re-upload.',
            ])->withInput();
        }

        $summary = $this->importService->import(
            filePath: $file->getRealPath(),
            type:     $type,
            options:  ['dry_run' => $dryRun],
        );

        return redirect()->route('imports.index')
            ->with('import_summary', $summary)
            ->with('import_dry_run', $dryRun);
    }

    // -----------------------------------------------------------------------
    // Sample CSV Template Download
    // -----------------------------------------------------------------------

    public function template(Request $request)
    {
        $type = $request->input('type', BulkFleetImportService::TYPE_VEHICLE);

        if (! in_array($type, BulkFleetImportService::SUPPORTED_TYPES, true)) {
            abort(404, 'Unknown template type.');
        }

        $csv      = $this->importService->sampleCsv($type);
        $filename = "fleetcare_{$type}_import_template.csv";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control'       => 'no-cache, no-store',
        ]);
    }
}
