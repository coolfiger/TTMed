<?php

namespace App\Livewire\Tenant\Settings;

use App\Integrations\Modules;
use App\Integrations\Records\FhirClient;
use App\Integrations\Records\FhirR4Mapper;
use App\Integrations\Records\RecordFormatException;
use App\Integrations\Records\RecordSyncService;
use App\Jobs\SyncRecordSource;
use App\Models\Tenant\Branch;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\StagedRecord;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Settings → Integrations → EMR / EHR. Each tab manages the outside systems of one kind.
 * Records never go straight into TTMed: they land in staging, and only confident matches are
 * imported automatically (if the source allows it). Everything else waits for review.
 */
class RecordSourceSettings extends Component
{
    use WithFileUploads;

    #[Locked] public string $kind = 'emr';

    public ?int $editingId = null;
    public bool $showForm = false;
    public array $form = [];
    public array $secretSet = [];
    public $upload = null;
    public ?int $uploadSourceId = null;
    public string $message = '';
    public string $error = '';

    public function mount(string $kind): void
    {
        abort_unless(in_array($kind, ['emr', 'ehr'], true), 404);
        $this->authorizeManage();
        $this->kind = $kind;
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('settings.manage'), 403);
    }

    private function moduleOn(): bool
    {
        return Modules::enabled($this->kind . '_import');
    }

    private function requireModule(): bool
    {
        if ($this->moduleOn()) return true;
        $this->error = strtoupper($this->kind) . ' record import is switched off. Turn it on in the Modules tab.';
        return false;
    }

    private function source(int $id): ExternalRecordSource
    {
        return ExternalRecordSource::on('tenant')->where('kind', $this->kind)->findOrFail($id);
    }

    private function blank(): array
    {
        return [
            'name' => '', 'format' => 'fhir_r4', 'transport' => 'fhir_api', 'base_url' => '',
            'fhir_mode' => 'search', 'group_id' => '', 'patient_filter' => '',
            'resource_types' => FhirR4Mapper::RESOURCE_TYPES,
            'auth_type' => 'bearer', 'username' => '', 'token_url' => '', 'client_id' => '', 'scope' => 'system/*.read',
            'token' => '', 'password' => '', 'client_secret' => '',
            'national_id_system' => '', 'default_branch_id' => '',
            'is_active' => false, 'nightly_sync' => true, 'auto_import' => false,
        ];
    }

    public function create(): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error', 'editingId');
        $this->form = $this->blank();
        $this->secretSet = [];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();
        $s = $this->source($id);
        $this->reset('message', 'error');
        $this->editingId = $s->id;
        $this->form = array_merge($this->blank(), [
            'name' => $s->name, 'format' => $s->format, 'transport' => $s->transport, 'base_url' => (string) $s->base_url,
            'auth_type' => $s->auth_type, 'is_active' => $s->is_active, 'nightly_sync' => $s->nightly_sync, 'auto_import' => $s->auto_import,
        ], array_intersect_key($s->settings ?? [], $this->blank()), ['token' => '', 'password' => '', 'client_secret' => '']);
        $this->secretSet = ['token' => $s->hasSecret('token'), 'password' => $s->hasSecret('password'), 'client_secret' => $s->hasSecret('client_secret')];
        $this->showForm = true;
    }

    public function save(AuditService $audit): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $f = &$this->form;
        if ($f['format'] !== 'fhir_r4' && $f['transport'] === 'fhir_api') $f['transport'] = 'inbox';
        $this->validate([
            'form.name'           => 'required|string|max:120',
            'form.format'         => 'required|in:' . implode(',', array_keys(ExternalRecordSource::FORMATS)),
            'form.transport'      => 'required|in:' . implode(',', array_keys(ExternalRecordSource::TRANSPORTS)),
            'form.base_url'       => 'required_if:form.transport,fhir_api|nullable|url|max:500',
            'form.fhir_mode'      => 'in:search,bulk',
            'form.group_id'       => 'nullable|string|max:120',
            'form.patient_filter' => 'nullable|string|max:255',
            'form.resource_types' => 'array',
            'form.resource_types.*' => 'in:' . implode(',', FhirR4Mapper::RESOURCE_TYPES),
            'form.auth_type'      => 'required|in:none,bearer,basic,oauth2_client',
            'form.username'       => 'nullable|string|max:120',
            'form.token_url'      => 'required_if:form.auth_type,oauth2_client|nullable|url|max:500',
            'form.client_id'      => 'required_if:form.auth_type,oauth2_client|nullable|string|max:200',
            'form.scope'          => 'nullable|string|max:255',
            'form.national_id_system' => 'nullable|string|max:255',
            'form.default_branch_id'  => 'nullable|integer',
            'form.token'          => 'nullable|string|max:4000',
            'form.password'       => 'nullable|string|max:255',
            'form.client_secret'  => 'nullable|string|max:500',
        ], [], ['form.base_url' => 'FHIR base URL', 'form.token_url' => 'token URL', 'form.client_id' => 'client ID']);

        if ($f['transport'] === 'fhir_api') {
            try { FhirClient::assertSafeUrl($f['base_url']); } catch (RecordFormatException $e) { $this->addError('form.base_url', $e->getMessage()); return; }
        }
        if ($f['default_branch_id'] && !Branch::on('tenant')->whereKey($f['default_branch_id'])->exists()) {
            $this->addError('form.default_branch_id', 'Unknown branch.');
            return;
        }

        $s = $this->editingId ? $this->source($this->editingId) : new ExternalRecordSource(['kind' => $this->kind]);
        $s->setConnection('tenant');
        $s->fill([
            'name' => $f['name'], 'format' => $f['format'], 'transport' => $f['transport'],
            'base_url' => $f['transport'] === 'fhir_api' ? rtrim($f['base_url'], '/') : null,
            'auth_type' => $f['transport'] === 'fhir_api' ? $f['auth_type'] : 'none',
            'is_active' => (bool) $f['is_active'], 'nightly_sync' => (bool) $f['nightly_sync'], 'auto_import' => (bool) $f['auto_import'],
            'settings' => array_intersect_key($f, array_flip(['fhir_mode', 'group_id', 'patient_filter', 'resource_types', 'username',
                'token_url', 'client_id', 'scope', 'national_id_system', 'default_branch_id'])),
        ]);
        $s->created_by ??= Auth::guard('tenant')->id();
        $s->putSecrets(['token' => $f['token'], 'password' => $f['password'], 'client_secret' => $f['client_secret']]);
        $s->save();

        $audit->logTenant($this->editingId ? 'integration.source_updated' : 'integration.source_created', 'external_record_source', $s->id, null,
            ['kind' => $s->kind, 'name' => $s->name, 'format' => $s->format, 'transport' => $s->transport, 'active' => $s->is_active, 'auto_import' => $s->auto_import]);

        $this->showForm = false;
        $this->message = "Saved {$s->name}.";
    }

    public function testConnection(int $id): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $s = $this->source($id);
        try {
            if ($s->transport !== 'fhir_api') { $this->message = 'File sources have no connection to test. Upload a sample file instead.'; return; }
            $m = (new FhirClient($s))->metadata();
            $this->message = "Connected. FHIR {$m['fhirVersion']}" . ($m['software'] ? " · {$m['software']}" : '');
        } catch (RecordFormatException $e) {
            $this->error = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $this->error = 'Could not connect. Check the address and that this server can reach it.';
        }
    }

    public function syncNow(int $id, TenantContext $tenant, AuditService $audit): void
    {
        $this->authorizeManage();
        $s = $this->source($id);
        if (!$this->requireModule()) return;
        if (!$s->is_active) { $this->error = 'Enable the source first.'; return; }
        if ($s->transport === 'upload') { $this->error = 'This source takes uploaded files only.'; return; }
        SyncRecordSource::dispatchAfterResponse($tenant->uuid(), $s->id, Auth::guard('tenant')->id());
        $audit->logTenant('integration.sync_requested', 'external_record_source', $s->id);
        $this->message = "Sync started for {$s->name}. Results appear below when it finishes.";
    }

    public function startUpload(int $id): void
    {
        $this->authorizeManage();
        $this->source($id);
        $this->reset('message', 'error', 'upload');
        $this->uploadSourceId = $id;
    }

    public function importUpload(RecordSyncService $sync): void
    {
        $this->authorizeManage();
        $this->reset('message', 'error');
        $s = $this->source((int) $this->uploadSourceId);
        if (!$this->requireModule()) return;
        $this->validate(['upload' => 'required|file|max:10240|mimes:json,ndjson,txt,hl7,csv']);
        $content = file_get_contents($this->upload->getRealPath());
        $name = $this->upload->getClientOriginalName();
        @unlink($this->upload->getRealPath());
        $this->upload = null;

        $batch = $sync->ingestFile($s, $content, $name, Auth::guard('tenant')->id());
        $this->uploadSourceId = null;
        if ($batch->status === 'failed') { $this->error = 'Import failed: ' . $batch->error; return; }
        $c = $batch->counts ?? [];
        $this->message = sprintf('%s: %d records read, %d staged, %d imported, %d need review.', $name,
            $c['fetched'] ?? 0, $c['staged'] ?? 0, $c['imported'] ?? 0, $c['needs_review'] ?? 0);
    }

    public function toggle(int $id, AuditService $audit): void
    {
        $this->authorizeManage();
        $s = $this->source($id);
        $s->update(['is_active' => !$s->is_active]);
        $audit->logTenant('integration.source_' . ($s->is_active ? 'enabled' : 'disabled'), 'external_record_source', $s->id);
    }

    public function delete(int $id, AuditService $audit): void
    {
        $this->authorizeManage();
        $s = $this->source($id);
        $s->update(['is_active' => false]);
        $s->delete();
        $audit->logTenant('integration.source_deleted', 'external_record_source', $s->id, null, ['name' => $s->name]);
        $this->message = "Removed {$s->name}. Records already imported stay on patient files.";
    }

    public function render(TenantContext $tenant)
    {
        $sources = ExternalRecordSource::on('tenant')->where('kind', $this->kind)->orderBy('name')
            ->with(['batches' => fn ($q) => $q->latest('id')->limit(5)])->get();
        $pending = StagedRecord::on('tenant')->whereIn('source_id', $sources->pluck('id'))->where('status', 'pending')
            ->selectRaw('source_id, count(*) as n')->groupBy('source_id')->pluck('n', 'source_id');

        return view('livewire.tenant.settings.record-source-settings', [
            'sources'  => $sources,
            'pending'  => $pending,
            'branches' => Branch::on('tenant')->orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
            'inboxRoot' => fn (ExternalRecordSource $s) => $tenant->storagePath($s->inboxPath()),
            'canReview' => Auth::guard('tenant')->user()?->hasPermission('integrations.review') && $this->moduleOn(),
            'moduleOn'  => $this->moduleOn(),
        ]);
    }
}
