<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Reports\ReportRegistry;
use App\Services\ReportRunner;
use Illuminate\Http\Request;

/**
 * CSV download of a report. Requires the report's own permission plus reports.export.
 * Runs inside the current centre's tenant context only (ResolveTenant middleware).
 */
class ReportExportController extends Controller
{
    public function __invoke(Request $request, ReportRunner $runner, string $report)
    {
        $def = ReportRegistry::find($report) ?? abort(404);
        $user = auth()->guard('tenant')->user();
        $runner->authorize($user, $def, true);

        $filters = $runner->filters($request->only(['from', 'to', 'branch_id', 'doctor_id', 'q']), $def);
        $result  = $runner->run($user, $def, $filters, 'exported');
        $csv     = $runner->csv($def, $result, $filters, $user);
        $name    = $def->key() . ($def->usesDateRange() ? '_' . $filters->from->toDateString() . '_to_' . $filters->to->toDateString() : '_' . now()->toDateString()) . '.csv';

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control'       => 'no-store, private',
        ]);
    }
}
