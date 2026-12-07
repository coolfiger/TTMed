<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Reports\ReportRegistry;
use App\Services\ReportRunner;
use Illuminate\Http\Request;

/**
 * Printer-friendly page for a report (use the browser's Print → Save as PDF for a PDF copy).
 * Requires the report's own permission; printing is audited.
 */
class ReportPrintController extends Controller
{
    public function __invoke(Request $request, ReportRunner $runner, string $report)
    {
        $def = ReportRegistry::find($report) ?? abort(404);
        $user = auth()->guard('tenant')->user();
        $runner->authorize($user, $def);

        $filters = $runner->filters($request->only(['from', 'to', 'branch_id', 'doctor_id', 'q']), $def);
        $result  = $runner->run($user, $def, $filters, 'printed');

        return response()->view('reports.print', [
            'report'  => $def,
            'result'  => $result,
            'filters' => $filters,
            'runner'  => $runner,
            'user'    => $user,
            'doctor'  => $filters->doctorId ? \Illuminate\Support\Facades\DB::connection('tenant')->table('doctors')
                ->join('staff_profiles', 'staff_profiles.id', '=', 'doctors.staff_profile_id')->where('doctors.id', $filters->doctorId)
                ->selectRaw("first_name, last_name")->first() : null,
        ])->header('Cache-Control', 'no-store, private');
    }
}
