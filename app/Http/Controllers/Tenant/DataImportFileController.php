<?php

namespace App\Http\Controllers\Tenant;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\ImportTypes;
use App\DataImport\TemplateBuilder;
use App\Http\Controllers\Controller;
use App\DataImport\MigrationService;
use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataMigration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Template downloads and per-import result files. Results hold patient data: never cached, always permission-checked. */
class DataImportFileController extends Controller
{
    public function template(string $type, string $format, TemplateBuilder $builder)
    {
        abort_unless(ImportTypes::has($type) && in_array($format, ['csv', 'xlsx'], true), 404);
        $t = ImportTypes::get($type);
        abort_unless(ImportTypes::allowed(Auth::guard('tenant')->user(), $t), 403);
        $name = 'ttmed-import-' . str_replace('_', '-', $type) . '.' . $format;
        if ($format === 'csv') {
            return response($builder->csv($t), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}\""]);
        }
        return response()->download($builder->xlsx($t), $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    public function report(Request $request, int $id, ImportEngine $engine)
    {
        $imp = DataImport::findOrFail($id);
        try {
            $csv = $engine->report($imp, Auth::guard('tenant')->user(), $request->query('filter'));
        } catch (ImportException) {
            abort(403);
        }
        $name = 'import-' . $imp->id . '-' . str_replace('_', '-', $imp->type) . ($request->query('filter') ? '-' . $request->query('filter') : '') . '.csv';
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function migrationReport(int $id, MigrationService $service)
    {
        $m = DataMigration::findOrFail($id);
        try {
            $csv = $service->reportCsv($m, Auth::guard('tenant')->user());
        } catch (ImportException) {
            abort(403);
        }
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="migration-' . $m->id . '-reconciliation.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
