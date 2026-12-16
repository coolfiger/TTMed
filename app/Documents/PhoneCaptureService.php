<?php

namespace App\Documents;

use App\Models\Tenant\DocumentCaptureSession;
use App\Models\Tenant\DocumentCategory;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientDocument;
use App\Models\Tenant\User;
use App\Services\AuditService;
use App\Services\DocumentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * "Add with phone": staff open a capture session on one patient's file and show a QR code.
 * Whoever scans it can add photos or PDFs to that patient only, until the session is ended
 * or expires. The link carries a random token; only its hash is stored. The phone never sees
 * the patient's record, only first name, surname initial and file number to confirm it is right.
 */
class PhoneCaptureService
{
    public const MINUTES = 30;
    public const MAX_FILES = 40;
    public const MAX_EDGE = 2400;

    public function __construct(private DocumentService $documents, private AuditService $audit) {}

    /** @return array{0: DocumentCaptureSession, 1: string} the session and the plain token for the QR */
    public function start(User $actor, Patient $patient): array
    {
        if (!$actor->is_active || !$actor->hasPermission('documents.upload')) {
            throw new RuntimeException('You do not have permission to add documents.');
        }
        // One open session per person per patient: starting again replaces the old QR.
        DocumentCaptureSession::where('patient_id', $patient->id)->where('created_by', $actor->id)
            ->whereNull('ended_at')->update(['ended_at' => now()]);

        $token = Str::random(48);
        $session = DocumentCaptureSession::create([
            'patient_id' => $patient->id, 'created_by' => $actor->id,
            'token_hash' => self::hash($token), 'expires_at' => now()->addMinutes(self::MINUTES),
        ]);
        $this->audit->logTenant('document.capture_started', 'Patient', $patient->id, null, ['session' => $session->id],
            "Started adding documents by phone for {$patient->display_name}");
        return [$session, $token];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The open session for a token, or null. Also null if the patient or the staff member is gone. */
    public function find(string $token): ?DocumentCaptureSession
    {
        if (strlen($token) !== 48) return null;
        $s = DocumentCaptureSession::with(['patient', 'creator'])->where('token_hash', self::hash($token))->first();
        if (!$s || !$s->isOpen() || !$s->patient || !$s->creator?->is_active) return null;
        return $s;
    }

    public function add(DocumentCaptureSession $session, UploadedFile $file, ?int $categoryId, ?string $title): PatientDocument
    {
        return DB::connection('tenant')->transaction(function () use ($session, $file, $categoryId, $title) {
            // Lock the session row so the file limit holds when several photos arrive at once.
            $s = DocumentCaptureSession::whereKey($session->id)->lockForUpdate()->first();
            if (!$s || !$s->isOpen()) throw new RuntimeException('This link has ended. Ask reception for a new QR code.');
            if ($s->uploads_count >= self::MAX_FILES) throw new RuntimeException('This session has reached ' . self::MAX_FILES . ' files. Ask reception for a new QR code.');

            $clean = $this->clean($file);
            $category = $categoryId ? DocumentCategory::where('is_active', true)->find($categoryId) : null;
            $n = $s->uploads_count + 1;
            $title = trim((string) $title) !== '' ? mb_substr(trim($title), 0, 250)
                : ($category?->name ?? 'Document') . ' · ' . now()->format('d M Y') . ' · file ' . $n;

            $doc = $this->documents->upload(file: $clean, patientId: $s->patient_id, uploadedBy: $s->created_by,
                categoryId: $category?->id, title: $title, description: 'Added by phone (QR)');
            $doc->forceFill(['capture_session_id' => $s->id])->save();

            $s->forceFill(['uploads_count' => $n, 'last_used_at' => now()])->save();
            $this->audit->logTenant('document.uploaded_by_phone', 'PatientDocument', $doc->id, null,
                ['patient_id' => $s->patient_id, 'session' => $s->id, 'ip' => request()->ip()], "Phone upload: {$title}");
            return $doc;
        });
    }

    public function end(DocumentCaptureSession $session, string $by): void
    {
        if ($session->ended_at) return;
        $session->forceFill(['ended_at' => now()])->save();
        $this->audit->logTenant('document.capture_ended', 'Patient', $session->patient_id, null,
            ['session' => $session->id, 'files' => $session->uploads_count, 'ended_by' => $by], 'Ended phone document session');
    }

    /**
     * Photos are re-encoded as JPEG (turned upright, scaled to MAX_EDGE, location and camera data
     * dropped). PDFs are kept as they are after checking they really are PDFs.
     */
    private function clean(UploadedFile $file): UploadedFile
    {
        $path = $file->getRealPath();
        $head = (string) file_get_contents($path, false, null, 0, 5);
        if ($head === '%PDF-') {
            return new UploadedFile($path, 'document.pdf', 'application/pdf', null, true);
        }

        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (!$img) throw new RuntimeException('That file is not a photo or PDF this system can read. Try taking the photo again.');

        if (function_exists('exif_read_data') && str_starts_with($head, "\xFF\xD8")) {
            $o = (int) (@exif_read_data($path)['Orientation'] ?? 1);
            $img = match ($o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
        }
        $w = imagesx($img); $h = imagesy($img);
        $scale = min(1, self::MAX_EDGE / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale), IMG_BICUBIC);
        }
        $out = tempnam(sys_get_temp_dir(), 'cap');
        imagejpeg($img, $out, 85);
        imagedestroy($img);
        return new UploadedFile($out, 'photo.jpg', 'image/jpeg', null, true);
    }
}
