<?php

namespace App\Http\Controllers\Tenant;

use App\Documents\PatientFiles;
use App\Http\Controllers\Controller;
use App\Models\Tenant\DocumentAccessLog;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;

/** Streams one patient file inline for viewing (never a public URL). */
class PatientFileController extends Controller
{
    public function __invoke(string $type, int $id, PatientFiles $files, AuditService $audit)
    {
        $user = Auth::guard('tenant')->user();
        abort_unless(in_array($type, PatientFiles::TYPES, true), 404);
        abort_unless(PatientFiles::canSee($user, $type), 403);

        $found = $files->resolve($type, $id);
        abort_unless($found, 404);
        [$path, $mime, $name, $patientId] = $found;

        if ($type === 'document') {
            DocumentAccessLog::create(['patient_document_id' => $id, 'accessed_by' => $user->id, 'access_type' => 'view', 'ip_address' => request()->ip()]);
        } else {
            $audit->logTenant('patient_file.viewed', ucfirst($type), $id, null, ['patient_id' => $patientId], "Viewed $type file #$id");
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        return response()->file($path, [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . $safeName . '"',
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
        ]);
    }
}
