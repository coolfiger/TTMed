<?php

namespace App\Livewire\Tenant\Documents;

use App\Documents\PhoneCaptureService;
use App\Models\Tenant\DocumentCaptureSession;
use App\Models\Tenant\Patient;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** "Add with phone" panel on a patient's file: shows a QR, then lists files as they arrive. */
class PhoneCapture extends Component
{
    #[Locked] public int $patientId;
    #[Locked] public ?int $sessionId = null;
    public string $qrSvg = '';
    public string $error = '';
    public bool $compact = false;
    public int $receivedCount = 0;

    public function mount(int $patientId, bool $compact = false): void
    {
        $this->patientId = $patientId;
        $this->compact = $compact;
    }

    private function canUpload(): bool
    {
        return (bool) Auth::guard('tenant')->user()?->hasPermission('documents.upload');
    }

    public function start(): void
    {
        abort_unless($this->canUpload(), 403);
        $this->error = '';
        try {
            [$session, $token] = app(PhoneCaptureService::class)->start(Auth::guard('tenant')->user(), Patient::findOrFail($this->patientId));
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
            return;
        }
        $this->sessionId = $session->id;
        $url = route('tenant.capture.show', $token);
        $this->qrSvg = (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd())))->writeString($url);
    }

    public function finish(): void
    {
        if ($s = $this->session()) app(PhoneCaptureService::class)->end($s, 'staff');
        $this->reset('sessionId', 'qrSvg', 'receivedCount');
        $this->dispatch('documents-added');
    }

    private function session(): ?DocumentCaptureSession
    {
        if (!$this->sessionId) return null;
        // Only a session this person started on this patient.
        return DocumentCaptureSession::where('id', $this->sessionId)->where('patient_id', $this->patientId)
            ->where('created_by', Auth::guard('tenant')->id())->first();
    }

    public function render()
    {
        $s = $this->session();
        $received = $s ? $s->documents()->orderByDesc('id')->get(['id', 'title', 'mime_type', 'created_at']) : collect();
        // Tell the patient's file to refresh its documents list when something new arrives.
        if ($received->count() > $this->receivedCount) $this->dispatch('documents-added');
        $this->receivedCount = $received->count();

        return view('livewire.tenant.documents.phone-capture', [
            'session'   => $s,
            'received'  => $received,
            'canUpload' => $this->canUpload(),
        ]);
    }
}
