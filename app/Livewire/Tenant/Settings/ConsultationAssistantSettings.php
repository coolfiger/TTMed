<?php

namespace App\Livewire\Tenant\Settings;

use App\Integrations\Modules;
use App\Integrations\Scribe\ClaudeNoteDrafter;
use App\Integrations\Scribe\LocalWhisperTranscriber;
use App\Integrations\Scribe\ScribeException;
use App\Integrations\Scribe\ScribeService;
use App\Models\Tenant\IntegrationConfig;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Settings → Integrations → AI Scribe & Evidence. Configuration only; each tool is switched on
 * or off in the Modules tab. API keys are write-only: stored values are never sent back.
 */
class ConsultationAssistantSettings extends Component
{
    public const MODELS = [
        'claude-opus-5-5'   => 'Claude Opus 5.5 (most accurate, recommended)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (faster, lower cost)',
        'claude-haiku-5-5'  => 'Claude Haiku 5.5 (fastest, lowest cost)',
    ];

    // Shared Claude settings (stored on the ai_scribe row)
    public string $anthropicKey = '';
    public string $model = ClaudeNoteDrafter::DEFAULT_MODEL;
    public string $effort = 'medium';
    public bool $hasAnthropicKey = false;

    // AI scribe
    public string $sttProvider = 'deepgram';
    public string $sttKey = '';
    public int $retentionDays = 30;
    public int $maxMinutes = 30;
    public string $language = 'en';
    public bool $hasSttKey = false;

    // Evidence search
    public bool $evSummarize = true;
    public int $evMaxPapers = 6;
    public string $ncbiKey = '';
    public bool $hasNcbiKey = false;

    // OpenEvidence
    public string $oeUrl = 'https://www.openevidence.com/';

    public string $message = '';
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeManage();
        $this->load();
    }

    private function load(): void
    {
        if ($c = $this->row('ai_scribe')) {
            $this->sttProvider = $c->setting('stt_provider', 'deepgram');
            $this->model = $c->setting('model', ClaudeNoteDrafter::DEFAULT_MODEL);
            $this->effort = $c->setting('effort', 'medium');
            $this->retentionDays = (int) $c->setting('retention_days', 30);
            $this->maxMinutes = (int) $c->setting('max_minutes', 30);
            $this->language = $c->setting('language', 'en');
            $this->hasSttKey = $c->hasSecret('stt_key');
            $this->hasAnthropicKey = $c->hasSecret('anthropic_key');
        }
        if ($c = $this->row('evidence_search')) {
            $this->evSummarize = (bool) $c->setting('summarize', true);
            $this->evMaxPapers = (int) $c->setting('max_papers', 6);
            $this->hasNcbiKey = $c->hasSecret('ncbi_key');
        }
        if ($c = $this->row('openevidence')) {
            $this->oeUrl = $c->setting('url', $this->oeUrl);
        }
    }

    private function row(string $type): ?IntegrationConfig
    {
        return IntegrationConfig::on('tenant')->where('type', $type)->first();
    }

    private function newRow(string $type, string $provider, string $protocol): IntegrationConfig
    {
        $c = IntegrationConfig::on('tenant')->firstOrNew(['type' => $type]);
        $c->provider ??= $provider;
        $c->protocol = $protocol;
        if (!$c->exists) $c->is_active = false; // switched on in the Modules tab
        return $c;
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
    }

    public function saveClaude(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $this->validate([
            'model'        => 'required|in:' . implode(',', array_keys(self::MODELS)),
            'effort'       => 'required|in:low,medium,high',
            'anthropicKey' => 'nullable|string|max:300',
        ]);
        $c = $this->newRow('ai_scribe', 'anthropic', 'https');
        $c->settings = array_merge($c->settings ?? [], ['model' => $this->model, 'effort' => $this->effort]);
        $c->putSecrets(['anthropic_key' => $this->anthropicKey]);
        $c->save();
        $audit->logTenant('integration.claude_updated', 'integration_config', $c->id, null,
            ['model' => $this->model, 'effort' => $this->effort, 'key_changed' => $this->anthropicKey !== '']);
        $this->anthropicKey = '';
        $this->hasAnthropicKey = $c->hasSecret('anthropic_key');
        $this->message = 'Claude settings saved.';
    }

    public function saveScribe(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $this->validate([
            'sttProvider'   => 'required|in:none,deepgram,assemblyai,whisper_local',
            'retentionDays' => 'required|integer|min:1|max:365',
            'maxMinutes'    => 'required|integer|min:1|max:60',
            'language'      => 'required|in:en,en-US,en-GB',
            'sttKey'        => 'nullable|string|max:300',
        ]);
        if ($this->sttProvider === 'whisper_local' && !LocalWhisperTranscriber::available()) {
            $this->addError('sttProvider', 'Local Whisper is not installed on this server yet. Ask the platform administrator.');
            return;
        }
        $c = $this->newRow('ai_scribe', 'anthropic', 'https');
        $c->settings = array_merge($c->settings ?? [], [
            'stt_provider' => $this->sttProvider, 'retention_days' => $this->retentionDays,
            'max_minutes' => $this->maxMinutes, 'language' => $this->language,
        ]);
        $c->putSecrets(['stt_key' => $this->sttKey]);
        $c->save();
        $audit->logTenant('integration.ai_scribe_updated', 'integration_config', $c->id, null,
            ['stt_provider' => $this->sttProvider, 'retention_days' => $this->retentionDays, 'max_minutes' => $this->maxMinutes, 'stt_key_changed' => $this->sttKey !== '']);
        $this->sttKey = '';
        $this->hasSttKey = $c->hasSecret('stt_key');
        $this->message = 'AI scribe settings saved.';
    }

    public function saveEvidence(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $this->validate(['evMaxPapers' => 'required|integer|min:3|max:10', 'ncbiKey' => 'nullable|string|max:100']);
        $c = $this->newRow('evidence_search', 'pubmed', 'https');
        $c->settings = ['summarize' => $this->evSummarize, 'max_papers' => $this->evMaxPapers];
        $c->putSecrets(['ncbi_key' => $this->ncbiKey]);
        $c->save();
        $audit->logTenant('integration.evidence_updated', 'integration_config', $c->id, null, $c->settings);
        $this->ncbiKey = '';
        $this->hasNcbiKey = $c->hasSecret('ncbi_key');
        $this->message = 'Evidence search settings saved.';
    }

    public function saveOpenEvidence(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $this->validate(['oeUrl' => 'required|url:https|max:255']);
        $host = strtolower((string) parse_url($this->oeUrl, PHP_URL_HOST));
        if ($host !== 'openevidence.com' && !str_ends_with($host, '.openevidence.com')) {
            $this->addError('oeUrl', 'The link must point to openevidence.com.');
            return;
        }
        $c = $this->newRow('openevidence', 'openevidence', 'link');
        $c->settings = ['url' => $this->oeUrl];
        $c->save();
        $audit->logTenant('integration.openevidence_updated', 'integration_config', $c->id, null, ['url' => $this->oeUrl]);
        $this->message = 'OpenEvidence settings saved.';
    }

    public function removeKey(string $which, AuditService $audit): void
    {
        $this->authorizeManage();
        $type = ['stt_key' => 'ai_scribe', 'anthropic_key' => 'ai_scribe', 'ncbi_key' => 'evidence_search'][$which] ?? null;
        if (!$type || !($c = $this->row($type))) return;
        $c->putSecrets([$which => null]);
        if ($which === 'anthropic_key') $c->is_active = false; // the scribe cannot run without it
        $c->save();
        $audit->logTenant('integration.key_removed', 'integration_config', $c->id, null, ['key' => $which]);
        $this->load();
        $this->hasAnthropicKey = $this->row('ai_scribe')?->hasSecret('anthropic_key') ?? false;
        $this->message = $which === 'anthropic_key' ? 'Key removed. The AI scribe has been switched off.' : 'Key removed.';
    }

    public function testScribe(ScribeService $scribe): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $c = $this->row('ai_scribe');
        if (!$c) { $this->error = 'Save the settings first.'; return; }
        $done = [];
        try {
            if ($c->hasSecret('anthropic_key')) { $scribe->drafter($c)->ping(); $done[] = 'Claude OK'; }
            $p = $c->setting('stt_provider');
            if ($p === 'whisper_local' || ($p !== 'none' && $c->hasSecret('stt_key'))) {
                $scribe->transcriber($c)->ping();
                $done[] = ['deepgram' => 'Deepgram', 'assemblyai' => 'AssemblyAI', 'whisper_local' => 'Local Whisper'][$p] . ' OK';
            }
            $this->message = $done ? implode(' · ', $done) : 'No keys saved yet.';
        } catch (ScribeException $e) {
            $this->error = trim(implode(' · ', $done) . ' ' . $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $this->error = 'Connection test failed. Check the server can reach the provider.';
        }
    }

    public function render()
    {
        return view('livewire.tenant.settings.consultation-assistant-settings', [
            'models'          => self::MODELS,
            'states'          => Modules::states(),
            'whisperReady'    => LocalWhisperTranscriber::available(),
        ]);
    }
}
