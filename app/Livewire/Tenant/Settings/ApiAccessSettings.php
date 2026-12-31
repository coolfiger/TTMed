<?php

namespace App\Livewire\Tenant\Settings;

use App\Api\ApiCredentials;
use App\Api\ApiException;
use App\Models\Tenant\ApiClient;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Patient;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Settings → API Access: credentials for other software, what each may read, the log, and the manual. */
#[Layout('layouts.app-workspace')]
class ApiAccessSettings extends Component
{
    use WithPagination;

    #[Url] public string $tab = 'credentials';
    public bool $enabled = false;
    public int $logDays = 365;
    public ?int $editing = null;          // 0 = new
    public array $form = [];
    public ?array $issued = null;         // client id + secret, shown once
    public string $message = '';
    public string $error = '';
    #[Url] public ?int $logClient = null;
    #[Url] public string $logOutcome = '';
    public ?int $openLog = null;

    public function mount(CentreSettingsService $s): void
    {
        $this->guard();
        $this->enabled = (bool) $s->get('api.enabled', false);
        $this->logDays = (int) $s->get('api.log_days', 365);
    }

    private function guard(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('api.manage'), 403);
    }

    private function run(callable $fn, string $ok = ''): void
    {
        $this->guard();
        $this->reset('message', 'error');
        try {
            $fn();
            if ($ok) $this->message = $ok;
        } catch (ApiException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveSwitch(CentreSettingsService $s, AuditService $audit): void
    {
        $this->guard();
        $this->validate(['logDays' => 'required|integer|min:30|max:3650'], [], ['logDays' => 'how long to keep the log']);
        $before = (bool) $s->get('api.enabled', false);
        $s->set('api.enabled', $this->enabled, 'boolean');
        $s->set('api.log_days', $this->logDays, 'integer');
        if ($before !== $this->enabled) $audit->logTenant('api.' . ($this->enabled ? 'enabled' : 'disabled'), 'Settings', null, null, null, 'API ' . ($this->enabled ? 'switched on' : 'switched off'));
        $this->message = $this->enabled ? 'The API is on. Only active credentials can use it.' : 'The API is off. Every request is refused.';
    }

    public function create(): void
    {
        $this->guard();
        $this->reset('issued', 'message', 'error');
        $this->editing = 0;
        $this->form = ['name' => '', 'purpose' => '', 'scopes' => [], 'identity' => 'none', 'branch_ids' => [], 'ips' => '', 'any_ip' => false,
            'expires_on' => today()->addYear()->toDateString(), 'rate_limit' => 120];
    }

    public function edit(int $id): void
    {
        $this->guard();
        $c = ApiClient::on('tenant')->findOrFail($id);
        $this->reset('issued', 'message', 'error');
        $this->editing = $c->id;
        $any = in_array('0.0.0.0/0', $c->ip_allowlist ?? [], true);
        $this->form = ['name' => $c->name, 'purpose' => (string) $c->purpose, 'scopes' => $c->scopes, 'identity' => $c->identity,
            'branch_ids' => array_map('strval', $c->branch_ids ?? []), 'ips' => $any ? '' : implode("\n", $c->ip_allowlist ?? []), 'any_ip' => $any,
            'expires_on' => $c->expires_on->toDateString(), 'rate_limit' => $c->rate_limit];
    }

    public function save(ApiCredentials $api): void
    {
        $this->run(function () use ($api) {
            $user = Auth::guard('tenant')->user();
            $data = $this->form + ['ips' => ''];
            $data['ips'] = [(string) $data['ips']];
            if ($this->editing) {
                $api->update($user, ApiClient::on('tenant')->findOrFail($this->editing), $data);
                $this->message = 'Saved. Tokens issued before the change stopped working; the software requests new ones automatically.';
            } else {
                $r = $api->create($user, $data);
                $this->issued = ['name' => $r['client']->name, 'client_id' => $r['client']->client_id, 'secret' => $r['secret']];
            }
            $this->editing = null;
        });
    }

    public function rotate(int $id, ApiCredentials $api): void
    {
        $this->run(function () use ($id, $api) {
            $c = ApiClient::on('tenant')->findOrFail($id);
            $secret = $api->rotate(Auth::guard('tenant')->user(), $c);
            $this->issued = ['name' => $c->name, 'client_id' => $c->client_id, 'secret' => $secret, 'rotated' => true];
        });
    }

    public function endOld(int $id, ApiCredentials $api): void
    {
        $this->run(fn () => $api->endOldSecret(Auth::guard('tenant')->user(), ApiClient::on('tenant')->findOrFail($id)), 'The old secret no longer works.');
    }

    public function toggle(int $id, ApiCredentials $api): void
    {
        $this->run(function () use ($id, $api) {
            $c = ApiClient::on('tenant')->findOrFail($id);
            $api->setActive(Auth::guard('tenant')->user(), $c, !$c->is_active);
            $this->message = $c->fresh()->is_active ? "{$c->name} can read again." : "{$c->name} is paused. Its tokens stopped working.";
        });
    }

    public function revoke(int $id, ApiCredentials $api): void
    {
        $this->run(fn () => $api->revoke(Auth::guard('tenant')->user(), ApiClient::on('tenant')->findOrFail($id)), 'Revoked. It can never be used again.');
    }

    public function render(ApiCredentials $api)
    {
        $logs = null;
        if ($this->tab === 'activity') {
            $q = DB::connection('tenant')->table('api_request_logs')->orderByDesc('id');
            if ($this->logClient) $q->where('api_client_id', $this->logClient);
            if ($this->logOutcome === 'problems') $q->where('status', '>=', 400);
            $logs = $q->paginate(50);
        }
        $openPatients = collect();
        if ($this->openLog) {
            $ids = json_decode((string) DB::connection('tenant')->table('api_request_logs')->where('id', $this->openLog)->value('patient_ids'), true) ?: [];
            $openPatients = Patient::on('tenant')->whereIn('id', array_slice($ids, 0, 200))->get(['id', 'patient_number', 'first_name', 'last_name']);
        }
        return view('livewire.tenant.settings.api-access-settings', [
            'clients' => ApiClient::on('tenant')->with('createdBy:id,name')->orderByRaw('revoked_at is not null')->orderBy('name')->get(),
            'branches' => Branch::on('tenant')->orderBy('name')->get(['id', 'name']),
            'logs' => $logs,
            'openPatients' => $openPatients,
            'base' => request()->getSchemeAndHttpHost() . '/api/v1',
            'platformOff' => (string) app(\App\Platform\PlatformSettings::class)->get('api.enabled', '1') === '0',
            'optedOut' => Patient::on('tenant')->where('api_opt_out', true)->count(),
        ]);
    }
}
