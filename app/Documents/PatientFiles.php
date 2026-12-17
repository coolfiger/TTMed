<?php

namespace App\Documents;

use App\Models\Tenant\ImagingReport;
use App\Models\Tenant\LabResultAttachment;
use App\Models\Tenant\PatientDocument;
use App\Models\Tenant\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Every viewable file in one patient's record (imaging, scanned/uploaded documents, lab attachments),
 * listed for the comparison viewer and streamed through one authenticated route. Each kind of file
 * keeps its own permission. Files are never exposed through public URLs.
 */
class PatientFiles
{
    public const TYPES = ['imaging', 'document', 'lab'];

    public static function canSee(?User $u, string $type): bool
    {
        if (!$u) return false;
        return match ($type) {
            'imaging'  => $u->hasPermission('encounters.view'),
            'document' => $u->hasPermission('documents.view'),
            'lab'      => $u->hasPermission('encounters.view') || $u->hasPermission('lab.orders.create'),
            default    => false,
        };
    }

    public static function canCompare(?User $u): bool
    {
        return collect(self::TYPES)->contains(fn ($t) => self::canSee($u, $t));
    }

    /** Files the user may view for this patient, newest first. */
    public function list(User $u, int $patientId): Collection
    {
        $out = collect();
        if (self::canSee($u, 'imaging')) {
            ImagingReport::with('order')->where('patient_id', $patientId)->whereNotNull('report_pdf_path')->get()
                ->each(function ($r) use ($out) {
                    $o = $r->order;
                    $date = $o?->performed_at ?? $r->report_datetime ?? $r->created_at;
                    $out->push($this->item('imaging', $r->id,
                        trim(strtoupper((string) ($o?->modality ?? 'Imaging')) . ' ' . ($o?->body_part ? '· ' . $o->body_part : '')),
                        'Imaging' . ($r->source === 'patient_provided' ? ' (brought in by patient)' : ''), $date, $this->kindFromPath($r->report_pdf_path)));
                });
        }
        if (self::canSee($u, 'document')) {
            PatientDocument::with('category')->where('patient_id', $patientId)->where('is_archived', false)->get()
                ->filter(fn ($d) => $d->isViewable())
                ->each(fn ($d) => $out->push($this->item('document', $d->id, $d->title ?: $d->original_filename,
                    $d->category?->name ?? 'Document', $d->created_at, str_starts_with((string) $d->mime_type, 'image/') ? 'image' : 'pdf')));
        }
        if (self::canSee($u, 'lab')) {
            LabResultAttachment::where('patient_id', $patientId)->get()
                ->each(fn ($a) => $out->push($this->item('lab', $a->id, $a->file_name ?: 'Lab result', 'Lab result', $a->created_at,
                    str_starts_with((string) $a->mime_type, 'image/') ? 'image' : 'pdf')));
        }
        return $out->sortByDesc('sort')->values();
    }

    private function item(string $type, int $id, string $title, string $group, $date, string $kind): array
    {
        return [
            'key' => "$type:$id", 'type' => $type, 'id' => $id, 'title' => $title ?: ucfirst($type), 'group' => $group,
            'date' => $date?->format('j M Y'), 'sort' => $date?->timestamp ?? 0, 'kind' => $kind,
            'url' => route('tenant.patient-files.view', ['type' => $type, 'id' => $id]),
        ];
    }

    /**
     * Locate a file on disk. Returns [absolute path, mime type, download name, patient id] or null.
     */
    public function resolve(string $type, int $id): ?array
    {
        [$path, $mime, $name, $pid] = match ($type) {
            'imaging'  => (function () use ($id) { $r = ImagingReport::findOrFail($id); return [$r->report_pdf_path, null, "IMG-{$r->id}", $r->patient_id]; })(),
            'document' => (function () use ($id) { $d = PatientDocument::where('is_archived', false)->findOrFail($id); return [$d->storage_path, $d->mime_type, $d->original_filename ?: "DOC-{$d->id}", $d->patient_id]; })(),
            'lab'      => (function () use ($id) { $a = LabResultAttachment::findOrFail($id); return [$a->storage_path, $a->mime_type, $a->file_name ?: "LAB-{$a->id}", $a->patient_id]; })(),
            default    => abort(404),
        };
        $abs = self::absolute($path);
        if (!$abs) return null;
        return [$abs, self::mime($abs, $mime), $name, $pid];
    }

    /** Paths are stored either absolute (uploads moved into tenant storage) or relative to the local disk. */
    public static function absolute(?string $path): ?string
    {
        if (!$path || str_contains($path, '..')) return null;
        if (str_starts_with($path, '/') && is_file($path)) return $path;
        $disk = Storage::disk('local');
        return $disk->exists($path) ? $disk->path($path) : null;
    }

    /** Trust the file's contents over the stored label, and only serve safe inline types. */
    public static function mime(string $abs, ?string $stored = null): string
    {
        $detected = @mime_content_type($abs) ?: $stored;
        $allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/tiff', 'image/bmp'];
        return in_array($detected, $allowed, true) ? $detected : 'application/octet-stream';
    }

    private function kindFromPath(?string $p): string
    {
        return preg_match('/\.(jpe?g|png|gif|webp|bmp|tiff?)$/i', (string) $p) ? 'image' : 'pdf';
    }
}
