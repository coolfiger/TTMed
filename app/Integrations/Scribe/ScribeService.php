<?php

namespace App\Integrations\Scribe;

use App\Models\Tenant\ConsultationNote;
use App\Models\Tenant\Encounter;
use App\Models\Tenant\IntegrationConfig;
use App\Models\Tenant\ScribeSession;
use App\Models\Tenant\User;
use App\Models\Tenant\VitalSign;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;

/**
 * AI scribe workflow for one consultation:
 *   consent → audio upload (or typed/pasted transcript) → transcription → Claude draft → doctor inserts.
 *
 * Every step checks that the session belongs to the doctor and encounter it was started for,
 * that the consultation note is not finalised, and records an audit entry. Audio is deleted as
 * soon as transcription ends, whether it succeeded or not.
 */
class ScribeService
{
    public const MAX_AUDIO_BYTES = 12 * 1024 * 1024;
    public const AUDIO_MIMES = ['audio/webm', 'video/webm', 'audio/ogg', 'audio/mp4', 'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/x-m4a'];

    public function __construct(private AuditService $audit, private TenantContext $tenant) {}

    /** The scribe's settings row, only while the module is switched on. */
    public function config(): ?IntegrationConfig
    {
        return IntegrationConfig::aiScribe();
    }

    public function enabledFor(?User $user): bool
    {
        return $user && $user->hasPermission('ai_scribe.use') && $this->config() !== null;
    }

    /** Recording needs a speech-to-text key; typed/pasted transcripts only need Claude. */
    public function canRecord(): bool
    {
        $c = $this->config();
        if (!$c) return false;
        return match ($c->setting('stt_provider')) {
            'deepgram', 'assemblyai' => $c->hasSecret('stt_key'),
            'whisper_local' => LocalWhisperTranscriber::available(),
            default => false,
        };
    }

    public function start(User $user, int $encounterId, int $patientId, string $mode, string $consentMethod): ScribeSession
    {
        $cfg = $this->requireEnabled($user);
        $encounter = Encounter::on('tenant')->whereKey($encounterId)->where('patient_id', $patientId)->first();
        if (!$encounter) throw new ScribeException('Consultation not found.');
        $this->assertNoteOpen($encounterId);

        if (!in_array($mode, ['recording', 'text'], true)) throw new ScribeException('Unknown scribe mode.');
        if ($mode === 'recording' && !$this->canRecord()) throw new ScribeException('Recording is not configured for this centre.');
        if (!in_array($consentMethod, ['verbal', 'written'], true)) throw new ScribeException('Record how the patient consented.');

        $s = ScribeSession::on('tenant')->create([
            'encounter_id'        => $encounterId,
            'patient_id'          => $patientId,
            'user_id'             => $user->id,
            'mode'                => $mode,
            'status'              => 'consented',
            'consent_method'      => $consentMethod,
            'consent_at'          => now(),
            'consent_recorded_by' => $user->id,
            'stt_provider'        => $mode === 'recording' ? $cfg->setting('stt_provider') : null,
            'model'               => $cfg->setting('model', ClaudeNoteDrafter::DEFAULT_MODEL),
        ]);

        $this->audit->logTenant('ai_scribe.consent_recorded', 'scribe_session', $s->id, null,
            ['encounter_id' => $encounterId, 'patient_id' => $patientId, 'method' => $consentMethod, 'mode' => $mode],
            'Patient consent to AI scribe recorded');

        return $s;
    }

    /** Store the recording in the centre's private storage, ready for processing. */
    public function attachAudio(User $user, ScribeSession $s, UploadedFile $file, ?int $seconds): ScribeSession
    {
        $this->own($user, $s);
        if ($s->mode !== 'recording' || $s->status !== 'consented') throw new ScribeException('This session is not waiting for audio.');
        $this->assertNoteOpen($s->encounter_id);

        $mime = $file->getMimeType() ?: $file->getClientMimeType();
        if (!in_array($mime, self::AUDIO_MIMES, true)) throw new ScribeException('Unsupported audio format.');
        if ($file->getSize() > self::MAX_AUDIO_BYTES) throw new ScribeException('Recording is too large.');
        $maxMin = (int) ($this->config()?->setting('max_minutes', 30) ?? 30);
        if ($seconds !== null && $seconds > $maxMin * 60 + 30) throw new ScribeException("Recordings are limited to {$maxMin} minutes.");

        $dir = $this->tenant->storagePath('scribe');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new \RuntimeException('Could not create scribe storage.');
        $path = $dir . '/' . bin2hex(random_bytes(16)) . '.audio';
        if (!copy($file->getRealPath(), $path)) throw new \RuntimeException('Could not store recording.');
        @unlink($file->getRealPath());

        $s->update(['audio_path' => $path, 'audio_seconds' => $seconds, 'status' => 'uploaded', 'error' => null]);
        $this->audit->logTenant('ai_scribe.audio_uploaded', 'scribe_session', $s->id, null, ['seconds' => $seconds]);

        return $s;
    }

    /** Doctor typed, dictated (browser speech) or pasted the conversation. */
    public function attachTranscript(User $user, ScribeSession $s, string $text): ScribeSession
    {
        $this->own($user, $s);
        if ($s->status !== 'consented' && $s->status !== 'failed') throw new ScribeException('This session is not waiting for a transcript.');
        $text = trim($text);
        if (mb_strlen($text) < 20) throw new ScribeException('The transcript is too short to draft a note.');
        if (mb_strlen($text) > 60000) throw new ScribeException('The transcript is too long.');
        $this->assertNoteOpen($s->encounter_id);

        $s->update(['transcript' => $text, 'status' => 'uploaded', 'error' => null]);
        return $s;
    }

    /**
     * Transcribe (if needed) and draft. Runs after the HTTP response so the doctor keeps working;
     * the panel polls for the result.
     */
    public function process(ScribeSession $s): ScribeSession
    {
        $s->refresh();
        if ($s->status !== 'uploaded') return $s;
        $cfg = $this->config();

        try {
            if (!$cfg) throw new ScribeException('The AI scribe has been switched off.');

            if ($s->mode === 'recording' && !$s->transcript) {
                $s->update(['status' => 'transcribing']);
                try {
                    if (!$s->audio_path || !is_file($s->audio_path)) throw new ScribeException('The recording is missing.');
                    $mime = mime_content_type($s->audio_path) ?: 'audio/webm';
                    $result = $this->transcriber($cfg)->transcribe($s->audio_path, $mime);
                } finally {
                    $this->deleteAudio($s);
                }
                if (trim($result['text']) === '') throw new ScribeException('No speech was detected in the recording.');
                $s->update(['transcript' => $result['text'], 'audio_seconds' => $result['seconds'] ?? $s->audio_seconds]);
                $this->audit->logTenant('ai_scribe.transcribed', 'scribe_session', $s->id, null,
                    ['provider' => $s->stt_provider, 'seconds' => $s->audio_seconds]);
            }

            $s->update(['status' => 'drafting']);
            $draft = $this->drafter($cfg)->draft($s->transcript, $this->context($s));
            $s->update(['status' => 'drafted', 'draft' => $draft, 'drafted_at' => now(), 'error' => null]);
            $this->audit->logTenant('ai_scribe.drafted', 'scribe_session', $s->id, null,
                ['model' => $s->model, 'flags' => count($draft['flags'])]);
        } catch (ScribeException $e) {
            $s->update(['status' => 'failed', 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            $s->update(['status' => 'failed', 'error' => 'Something went wrong while drafting. Try again or write the note manually.']);
        } finally {
            if ($s->audio_path) $this->deleteAudio($s);
        }

        return $s->refresh();
    }

    /** Doctor chose to use the draft; the consultation note itself is written by the dashboard. */
    public function markApplied(User $user, ScribeSession $s): void
    {
        $this->own($user, $s);
        $s->update(['status' => 'applied', 'applied_at' => now(), 'applied_by' => $user->id]);
        $this->audit->logTenant('ai_scribe.applied', 'scribe_session', $s->id, null,
            ['encounter_id' => $s->encounter_id], 'AI-drafted text inserted into consultation note for review');
    }

    public function discard(User $user, ScribeSession $s): void
    {
        $this->own($user, $s);
        $this->deleteAudio($s);
        $s->update(['status' => 'discarded', 'transcript' => null, 'draft' => null]);
        $this->audit->logTenant('ai_scribe.discarded', 'scribe_session', $s->id);
    }

    /** Fetch a session only if it belongs to this doctor and consultation. */
    public function find(User $user, int $id, int $encounterId): ScribeSession
    {
        $s = ScribeSession::on('tenant')->whereKey($id)->where('encounter_id', $encounterId)->where('user_id', $user->id)->first();
        if (!$s) throw new ScribeException('Scribe session not found.');
        return $s;
    }

    /** De-identified context for the drafter: no name, number or contact details. */
    public function context(ScribeSession $s): array
    {
        $enc = Encounter::on('tenant')->with('patient')->find($s->encounter_id);
        $p = $enc?->patient;
        $v = VitalSign::on('tenant')->where('encounter_id', $s->encounter_id)->latest('recorded_at')->latest('id')->first();
        $vitals = $v ? implode(', ', array_filter([
            $v->systolic_bp && $v->diastolic_bp ? "BP {$v->systolic_bp}/{$v->diastolic_bp}" : null,
            $v->pulse_rate ? "pulse {$v->pulse_rate}" : null,
            $v->respiratory_rate ? "RR {$v->respiratory_rate}" : null,
            $v->temperature ? "temp {$v->temperature}°C" : null,
            $v->oxygen_saturation ? "SpO2 {$v->oxygen_saturation}%" : null,
            $v->weight_kg ? "weight {$v->weight_kg} kg" : null,
            $v->blood_glucose ? "glucose {$v->blood_glucose}" : null,
            $v->pain_score !== null ? "pain {$v->pain_score}/10" : null,
        ])) : null;

        return [
            'age'             => $p?->date_of_birth ? $p->date_of_birth->age . ' years' : null,
            'sex'             => ['M' => 'male', 'F' => 'female', 'O' => 'other'][$p?->gender] ?? null,
            'chief_complaint' => $enc?->chief_complaint,
            'triage_vitals'   => $vitals,
        ];
    }

    public function transcriber(IntegrationConfig $cfg): Transcriber
    {
        if (app()->bound(Transcriber::class)) return app(Transcriber::class);
        $lang = $cfg->setting('language', 'en');
        if ($cfg->setting('stt_provider') === 'whisper_local') {
            return new LocalWhisperTranscriber(config('scribe.whisper'), $lang);
        }
        $key = $cfg->secret('stt_key') ?? throw new ScribeException('No speech-to-text key is configured.');
        return match ($cfg->setting('stt_provider')) {
            'deepgram'   => new DeepgramTranscriber($key, $cfg->setting('deepgram_model', 'nova-3-medical'), $lang),
            'assemblyai' => new AssemblyAiTranscriber($key, $lang),
            default      => throw new ScribeException('No speech-to-text provider is selected.'),
        };
    }

    public function drafter(IntegrationConfig $cfg): NoteDrafter
    {
        if (app()->bound(NoteDrafter::class)) return app(NoteDrafter::class);
        $key = $cfg->secret('anthropic_key') ?? throw new ScribeException('No Anthropic API key is configured.');
        return new ClaudeNoteDrafter($key, $cfg->setting('model', ClaudeNoteDrafter::DEFAULT_MODEL), $cfg->setting('effort', 'medium'));
    }

    private function deleteAudio(ScribeSession $s): void
    {
        if ($s->audio_path && is_file($s->audio_path)) @unlink($s->audio_path);
        if ($s->audio_path) $s->update(['audio_path' => null, 'audio_deleted_at' => now()]);
    }

    private function requireEnabled(User $user): IntegrationConfig
    {
        if (!$user->hasPermission('ai_scribe.use')) throw new ScribeException('You do not have access to the AI scribe.');
        return $this->config() ?? throw new ScribeException('The AI scribe is not enabled for this centre.');
    }

    private function own(User $user, ScribeSession $s): void
    {
        if ((int) $s->user_id !== (int) $user->id) throw new ScribeException('Scribe session not found.');
    }

    private function assertNoteOpen(int $encounterId): void
    {
        $note = ConsultationNote::on('tenant')->where('encounter_id', $encounterId)->first();
        if ($note && $note->isFinalized()) throw new ScribeException('This consultation note is finalised.');
    }
}
