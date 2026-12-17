<?php

namespace App\Http\Controllers\Tenant;

use App\Documents\PatientFiles;
use App\Http\Controllers\Controller;
use App\Models\Tenant\ImagingReport;
use Illuminate\Support\Facades\Auth;

class ImagingReportDownloadController extends Controller
{
    public function __invoke(int $id)
    {
        $user = Auth::guard('tenant')->user();
        if (!$user || !$user->hasPermission('encounters.view')) {
            abort(403);
        }

        $report = ImagingReport::on('tenant')->findOrFail($id);
        // Uploaded imaging is stored with an absolute path; older reports relative to the local disk.
        $path = PatientFiles::absolute($report->report_pdf_path);
        abort_unless($path, 404);

        $mime = PatientFiles::mime($path, 'application/pdf');
        $ext  = pathinfo($path, PATHINFO_EXTENSION) ?: 'pdf';

        return response()->file($path, [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="IMG-' . $report->id . '.' . $ext . '"',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
