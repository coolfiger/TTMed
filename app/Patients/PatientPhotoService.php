<?php

namespace App\Patients;

use App\Models\Tenant\Patient;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Patient photos: private storage only (served through an authenticated, permission-checked
 * route, never a public URL), re-encoded so location and camera data in the original are dropped.
 */
class PatientPhotoService
{
    public const SIZE = 512;

    public function __construct(private AuditService $audit) {}

    public function store(Patient $patient, UploadedFile $file): void
    {
        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (!$img) throw new RuntimeException('That file could not be read as a photo.');

        // Centre square crop, scaled to SIZE.
        $w = imagesx($img); $h = imagesy($img); $side = min($w, $h);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled($out, $img, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), self::SIZE, self::SIZE, $side, $side);
        ob_start(); imagejpeg($out, null, 85); $jpeg = ob_get_clean();
        imagedestroy($img); imagedestroy($out);

        $tenant = app(TenantContext::class)->get()?->code ?? 'default';
        $path = "tenants/{$tenant}/patient-photos/{$patient->id}-" . Str::random(20) . '.jpg';
        Storage::disk('local')->put($path, $jpeg);

        $old = $patient->photo_path;
        $patient->forceFill(['photo_path' => $path, 'photo_updated_at' => now()])->save();
        if ($old && $old !== $path) Storage::disk('local')->delete($old);

        $this->audit->logTenant($old ? 'patient.photo_replaced' : 'patient.photo_added', 'Patient', $patient->id, null, null,
            ($old ? 'Replaced' : 'Added') . " photo for {$patient->display_name}");
    }

    public function remove(Patient $patient): void
    {
        if (!$patient->photo_path) return;
        Storage::disk('local')->delete($patient->photo_path);
        $patient->forceFill(['photo_path' => null, 'photo_updated_at' => now()])->save();
        $this->audit->logTenant('patient.photo_removed', 'Patient', $patient->id, null, null, "Removed photo for {$patient->display_name}");
    }
}
