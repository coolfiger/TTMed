<?php

namespace App\Livewire\Tenant;

use App\Email\EmailException;
use App\Email\PatientDocuments;
use App\Email\PatientMailer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Email" button for a document: opens a small form with the patient's email filled in,
 * an optional note, and sends the PDF in the centre's name.
 *
 * <livewire:tenant.email-document type="invoice" :doc-id="$invoice->id" />
 */
class EmailDocument extends Component
{
    #[Locked] public string $type;
    #[Locked] public int $docId;
    public string $size = 'md';
    public string $align = 'left';

    public bool $open = false;
    public string $to = '';
    public string $note = '';
    public string $result = '';
    public string $error = '';
    public ?string $lastSent = null;

    public function mount(string $type, int $docId, string $size = 'md', string $align = 'left'): void
    {
        abort_unless(isset(PatientDocuments::TYPES[$type]), 404);
        $this->type = $type;
        $this->docId = $docId;
        $this->size = $size;
        $this->align = $align === 'right' ? 'right' : 'left';
        $last = DB::connection('tenant')->table('document_emails')->where('document_type', $type)->where('document_id', $docId)
            ->where('status', 'sent')->latest('id')->first(['recipient', 'created_at']);
        $this->lastSent = $last ? $last->recipient . ' on ' . \Illuminate\Support\Carbon::parse($last->created_at)->format('d M H:i') : null;
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function toggle(PatientDocuments $docs): void
    {
        $this->reset('error', 'result');
        $this->open = !$this->open;
        if ($this->open && $this->to === '') $this->to = (string) $docs->patientEmail($this->type, $this->docId);
    }

    public function send(PatientMailer $mailer): void
    {
        abort_unless($this->user() && $mailer->allowed($this->user(), $this->type), 403);
        $this->reset('error', 'result');
        $this->validate(['to' => 'required|email|max:150', 'note' => 'nullable|string|max:1000'], [], ['to' => 'email address']);
        try {
            $mailer->sendDocument($this->user(), $this->type, $this->docId, $this->to, $this->note);
        } catch (EmailException $e) {
            $this->error = $e->getMessage();
            return;
        }
        $this->result = 'Sent to ' . strtolower($this->to) . '.';
        $this->lastSent = strtolower($this->to) . ' just now';
        $this->open = false;
        $this->note = '';
    }

    public function render()
    {
        $can = $this->user() && app(PatientMailer::class)->allowed($this->user(), $this->type);
        return view('livewire.tenant.email-document', ['can' => $can, 'label' => PatientDocuments::label($this->type)]);
    }
}
