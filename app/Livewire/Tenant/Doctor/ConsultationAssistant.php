<?php

namespace App\Livewire\Tenant\Doctor;

use App\Integrations\Evidence\EvidenceException;
use App\Integrations\Evidence\EvidenceService;
use App\Integrations\Scribe\ScribeException;
use App\Integrations\Scribe\ScribeService;
use App\Jobs\ProcessScribeSession;
use App\Models\Tenant\Encounter;
use App\Models\Tenant\IntegrationConfig;
use App\Models\Tenant\ScribeSession;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * AI scribe + OpenEvidence panel inside the consultation screen.
 * The scribe never writes to the consultation note; "Insert into note" hands the session id to
 * DoctorDashboard, which re-loads the draft server-side and puts it in the editable SOAP fields.
 */
class ConsultationAssistant extends Component
{
    use WithFileUploads;

    #[Locked] public int $encounterId;
    #[Locked] public int $patientId;
    #[Locked] public bool $locked = false;

    #[Locked] public ?int $sessionId = null;
    public string $status = '';
    public string $mode = 'recording';
    public bool $consent = false;
    public string $consentMethod = 'verbal';
    public string $transcriptText = '';
    public $audio = null;
    public string $error = '';
    public bool $open = false;

    // Evidence search (PubMed)
    public string $evQuestion = '';
    public array $evResult = [];
    public string $evError = '';
    /** True only on the render right after the doctor pressed Start, so the mic starts without a second click. */
    public bool $justStarted = false;

    public function mount(int $encounterId, int $patientId, bool $locked = false): void
    {
        $user = Auth::guard('tenant')->user();
        abort_unless($user?->hasPermission('encounters.view'), 403);
        abort_unless(Encounter::on('tenant')->whereKey($encounterId)->where('patient_id', $patientId)->exists(), 404);
        $this->encounterId = $encounterId;
        $this->patientId = $patientId;
        $this->locked = $locked;

        // Resume this doctor's latest unfinished session for the consultation.
        $s = ScribeSession::on('tenant')->where('encounter_id', $encounterId)->where('user_id', $user->id)
            ->whereIn('status', ['consented', 'uploaded', 'transcribing', 'drafting', 'drafted', 'failed'])
            ->latest('id')->first();
        if ($s) {
            $this->sessionId = $s->id;
            $this->status = $s->status;
            $this->mode = $s->mode;
            $this->open = true;
        }
    }

    private function scribe(): ScribeService { return app(ScribeService::class); }
    private function user() { return Auth::guard('tenant')->user(); }

    private function session(): ScribeSession
    {
        return $this->scribe()->find($this->user(), (int) $this->sessionId, $this->encounterId);
    }

    public function begin(string $mode): void
    {
        $this->error = '';
        if ($this->locked) return;
        if (!$this->consent) { $this->error = 'Confirm the patient has agreed before starting.'; return; }
        try {
            $s = $this->scribe()->start($this->user(), $this->encounterId, $this->patientId, $mode, $this->consentMethod);
            $this->sessionId = $s->id;
            $this->status = $s->status;
            $this->mode = $s->mode;
            $this->justStarted = $mode === 'recording';
        } catch (ScribeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function dehydrate(): void
    {
        $this->justStarted = false;
    }

    public function submitAudio(int $seconds, TenantContext $tenant): void
    {
        $this->error = '';
        try {
            $this->validate(['audio' => 'required|file|max:12288']);
            $s = $this->scribe()->attachAudio($this->user(), $this->session(), $this->audio, $seconds);
            $this->audio = null;
            ProcessScribeSession::dispatchAfterResponse($tenant->uuid(), $s->id);
            $this->status = 'uploaded';
        } catch (ScribeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function submitText(TenantContext $tenant): void
    {
        $this->error = '';
        try {
            $s = $this->scribe()->attachTranscript($this->user(), $this->session(), $this->transcriptText);
            ProcessScribeSession::dispatchAfterResponse($tenant->uuid(), $s->id);
            $this->status = 'uploaded';
            $this->transcriptText = '';
        } catch (ScribeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function refreshStatus(): void
    {
        if (!$this->sessionId) return;
        try {
            $this->status = $this->session()->status;
        } catch (ScribeException) {
            $this->reset('sessionId', 'status');
        }
    }

    public function insert(string $how): void
    {
        if (!in_array($how, ['append', 'replace'], true) || !$this->sessionId) return;
        $this->dispatch('scribe-draft-apply', sessionId: $this->sessionId, mode: $how);
    }

    /** Parent confirms the draft went into the note. */
    #[\Livewire\Attributes\On('scribe-draft-applied')]
    public function applied(int $sessionId): void
    {
        if ($sessionId === $this->sessionId) $this->status = 'applied';
    }

    public function retry(TenantContext $tenant): void
    {
        $this->error = '';
        try {
            $s = $this->session();
            if ($s->status !== 'failed') return;
            if ($s->transcript) {
                $s->update(['status' => 'uploaded', 'error' => null]);
                ProcessScribeSession::dispatchAfterResponse($tenant->uuid(), $s->id);
                $this->status = 'uploaded';
            } else {
                $s->update(['status' => 'consented', 'error' => null]);
                $this->status = 'consented';
            }
        } catch (ScribeException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function discard(): void
    {
        try {
            $this->scribe()->discard($this->user(), $this->session());
        } catch (ScribeException) {}
        $this->reset('sessionId', 'status', 'consent', 'transcriptText', 'error');
        $this->consentMethod = 'verbal';
    }

    public function searchEvidence(EvidenceService $evidence): void
    {
        $this->reset('evResult', 'evError');
        try {
            $r = $evidence->ask($this->evQuestion, $this->patientId, $this->encounterId);
            // Keep only what the panel shows.
            $r['papers'] = array_map(fn ($p) => [
                'pmid' => $p['pmid'], 'title' => $p['title'], 'journal' => $p['journal'], 'year' => $p['year'],
                'types' => $p['types'], 'url' => $p['url'], 'abstract' => mb_strimwidth($p['abstract'], 0, 700, '…'),
            ], $r['papers']);
            $this->evResult = $r;
            $this->evQuestion = $r['question'];
        } catch (EvidenceException $e) {
            $this->evError = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $this->evError = 'Evidence search is unavailable right now. Check the server can reach PubMed.';
        }
    }

    public function logOpenEvidence(AuditService $audit): void
    {
        if (!IntegrationConfig::openEvidence()) return;
        $audit->logTenant('openevidence.opened', 'encounter', $this->encounterId, null, null, 'Doctor opened OpenEvidence from consultation');
    }

    public function render()
    {
        $user = $this->user();
        $scribe = $this->scribe();
        $session = $this->sessionId ? ScribeSession::on('tenant')->where('user_id', $user->id)->find($this->sessionId) : null;
        $oe = IntegrationConfig::openEvidence();
        $evidence = app(EvidenceService::class);
        $evidenceOn = $evidence->config() !== null;

        $question = '';
        if ($oe || $evidenceOn) {
            $ctx = $scribe->context(new ScribeSession(['encounter_id' => $this->encounterId]));
            $who = trim(($ctx['age'] ? str_replace(' years', '-year-old', $ctx['age']) : '') . ' ' . ($ctx['sex'] ?? 'patient'));
            $question = ucfirst(trim($who)) . ($ctx['chief_complaint'] ? ' presenting with ' . lcfirst(rtrim($ctx['chief_complaint'], '. ')) : '') . '. Question: ';
        }

        if ($evidenceOn && $this->evQuestion === '' && !$this->evResult) $this->evQuestion = $question;

        return view('livewire.tenant.doctor.consultation-assistant', [
            'scribeOn'   => $scribe->enabledFor($user),
            'canRecord'  => $scribe->canRecord(),
            'maxMinutes' => (int) ($scribe->config()?->setting('max_minutes', 30) ?? 30),
            'session'    => $session,
            'oeUrl'      => $oe?->setting('url', 'https://www.openevidence.com/'),
            'question'   => $question,
            'evidenceOn' => $evidenceOn,
            'canSummarize' => $evidenceOn && $evidence->canSummarize(),
            'justStarted' => $this->justStarted,
        ]);
    }
}
