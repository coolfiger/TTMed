<?php

namespace App\Livewire\Tenant\Settings;

use App\Integrations\Scribe\ClaudeNoteDrafter;
use App\Integrations\Scribe\ScribeException;
use App\Integrations\Scribe\ScribeService;
use App\Models\Tenant\IntegrationConfig;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Settings → Integrations → Consultation assistant. Two optional tools for doctors:
 * the AI scribe (speech-to-text + Claude drafting) and an OpenEvidence link-out.
 * API keys are write-only: the form never receives stored values back.
 */
class ConsultationAssistantSettings extends Component
{
    public const MODELS = [
        'claude-opus-5-5'   => 'Claude Opus 5.5 (most accurate, recommended)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (faster, lower cost)',
        'claude-haiku-5-5'  => 'Claude Haiku 5.5 (fastest, lowest cost)',
    ];

    public bool $scribeEnabled = false;
    public string $sttProvider = 'deepgram';
    public string $sttKey = '';
    public string $anthropicKey = '';
    public string $model = ClaudeNoteDrafter::DEFAULT_MODEL;
    public string $effort = 'medium';
    public int $retentionDays = 30;
    public int $maxMinutes = 30;
    public string $language = 'en';
    public bool $hasSttKey = false;
    public bool $hasAnthropicKey = false;

    public bool $oeEnabled = false;
    public string $oeUrl = 'https://www.openevidence.com/';

    public string $message = '';
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeManage();
        if ($c = IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first()) {
            $this->scribeEnabled = $c->is_active;
            $this->sttProvider = $c->setting('stt_provider', 'deepgram');
            $this->model = $c->setting('model', ClaudeNoteDrafter::DEFAULT_MODEL);
            $this->effort = $c->setting('effort', 'medium');
            $this->retentionDays = (int) $c->setting('retention_days', 30);
            $this->maxMinutes = (int) $c->setting('max_minutes', 30);
            $this->language = $c->setting('language', 'en');
            $this->hasSttKey = $c->hasSecret('stt_key');
            $this->hasAnthropicKey = $c->hasSecret('anthropic_key');
        }
        if ($c = IntegrationConfig::on('tenant')->where('type', 'openevidence')->first()) {
            $this->oeEnabled = $c->is_active;
            $this->oeUrl = $c->setting('url', $this->oeUrl);
        }
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
    }

    public function saveScribe(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $this->validate([
            'sttProvider'   => 'required|in:none,deepgram,assemblyai',
            'model'         => 'required|in:' . implode(',', array_keys(self::MODELS)),
            'effort'        => 'required|in:low,medium,high',
            'retentionDays' => 'required|integer|min:1|max:365',
            'maxMinutes'    => 'required|integer|min:1|max:60',
            'language'      => 'required|in:en,en-US,en-GB',
            'sttKey'        => 'nullable|string|max:300',
            'anthropicKey'  => 'nullable|string|max:300',
        ]);

        $c = IntegrationConfig::on('tenant')->firstOrNew(['type' => 'ai_scribe']);
        $c->provider = 'anthropic';
        $c->protocol = 'https';
        $c->settings = [
            'stt_provider' => $this->sttProvider, 'model' => $this->model, 'effort' => $this->effort,
            'retention_days' => $this->retentionDays, 'max_minutes' => $this->maxMinutes, 'language' => $this->language,
        ];
        $c->putSecrets(['stt_key' => $this->sttKey, 'anthropic_key' => $this->anthropicKey]);
        if ($this->scribeEnabled && !$c->hasSecret('anthropic_key')) {
            $this->error = 'Add an Anthropic API key before enabling the AI scribe.';
            return;
        }
        $c->is_active = $this->scribeEnabled;
        $c->save();

        $audit->logTenant('integration.ai_scribe_updated', 'integration_config', $c->id, null,
            $c->settings + ['enabled' => $c->is_active, 'stt_key_changed' => $this->sttKey !== '', 'anthropic_key_changed' => $this->anthropicKey !== '']);

        $this->sttKey = $this->anthropicKey = '';
        $this->hasSttKey = $c->hasSecret('stt_key');
        $this->hasAnthropicKey = $c->hasSecret('anthropic_key');
        $this->message = 'AI scribe settings saved.';
    }

    public function removeKey(string $which, AuditService $audit): void
    {
        $this->authorizeManage();
        if (!in_array($which, ['stt_key', 'anthropic_key'], true)) return;
        $c = IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first();
        if (!$c) return;
        $c->putSecrets([$which => null]);
        if ($which === 'anthropic_key') $c->is_active = false;
        $c->save();
        $audit->logTenant('integration.ai_scribe_key_removed', 'integration_config', $c->id, null, ['key' => $which]);
        $this->mount();
        $this->message = 'Key removed.';
    }

    public function testScribe(ScribeService $scribe): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $c = IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first();
        if (!$c) { $this->error = 'Save the settings first.'; return; }
        $done = [];
        try {
            if ($c->hasSecret('anthropic_key')) { $scribe->drafter($c)->ping(); $done[] = 'Anthropic OK'; }
            if ($c->setting('stt_provider') !== 'none' && $c->hasSecret('stt_key')) { $scribe->transcriber($c)->ping(); $done[] = ucfirst($c->setting('stt_provider')) . ' OK'; }
            $this->message = $done ? implode(' · ', $done) : 'No keys saved yet.';
        } catch (ScribeException $e) {
            $this->error = trim(implode(' · ', $done) . ' ' . $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $this->error = 'Connection test failed. Check the server can reach the provider.';
        }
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
        $c = IntegrationConfig::on('tenant')->firstOrNew(['type' => 'openevidence']);
        $c->provider = 'openevidence';
        $c->protocol = 'link';
        $c->settings = ['url' => $this->oeUrl];
        $c->is_active = $this->oeEnabled;
        $c->save();
        $audit->logTenant('integration.openevidence_updated', 'integration_config', $c->id, null, ['enabled' => $c->is_active, 'url' => $this->oeUrl]);
        $this->message = 'OpenEvidence settings saved.';
    }

    public function render()
    {
        return view('livewire.tenant.settings.consultation-assistant-settings', ['models' => self::MODELS]);
    }
}
