<?php

namespace App\Livewire\Tenant\Integrations;

use App\Integrations\Modules;
use App\Integrations\Records\RecordImporter;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\Patient;
use App\Models\Tenant\StagedRecord;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Staging review: staff decide what happens to EMR/EHR records that were not imported
 * automatically (possible matches, conflicts, and everything when auto-import is off).
 */
#[Layout('layouts.app-workspace')]
class RecordImportReview extends Component
{
    use WithPagination;

    #[Url] public string $kind = 'emr';
    #[Url] public int $sourceId = 0;
    #[Url] public string $status = 'pending';
    #[Url] public string $type = 'patient';

    public ?int $linkingId = null;
    public string $patientSearch = '';
    public string $message = '';
    public string $error = '';

    public function mount(): void
    {
        $this->authorizeReview();
        $kinds = $this->kinds();
        if (!in_array($this->kind, $kinds, true)) $this->kind = $kinds[0] ?? 'emr';
    }

    /** Kinds whose import module is switched on. */
    private function kinds(): array
    {
        return array_values(array_filter(['emr', 'ehr'], fn ($k) => Modules::enabled($k . '_import')));
    }

    private function authorizeReview(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('integrations.review'), 403);
        // Decisions are refused for a kind whose module is off, whatever the URL says.
        abort_unless(in_array($this->kind, ['emr', 'ehr'], true), 404);
        if ($this->kind && !in_array($this->kind, $this->kinds(), true) && $this->kinds()) {
            $this->kind = $this->kinds()[0];
        }
    }

    private function moduleOn(): bool
    {
        return Modules::enabled($this->kind . '_import');
    }

    public function updating($name): void
    {
        if (in_array($name, ['kind', 'sourceId', 'status', 'type'], true)) $this->resetPage();
    }

    /** Only records from sources of the selected kind are reachable. */
    private function record(int $id): StagedRecord
    {
        abort_unless($this->moduleOn(), 403);
        return StagedRecord::on('tenant')
            ->whereIn('source_id', ExternalRecordSource::withTrashed()->where('kind', $this->kind)->select('id'))
            ->findOrFail($id);
    }

    public function approve(int $id, RecordImporter $importer, AuditService $audit): void
    {
        $this->authorizeReview();
        $r = $this->record($id);
        $decision = $r->resource_type === 'patient'
            ? (in_array($r->match_status, ['linked', 'matched', 'possible', 'conflict'], true) && $r->matched_patient_id ? 'link' : 'create')
            : null;
        $this->runImport($r, $importer, $audit, $decision, $r->matched_patient_id);
    }

    public function createNew(int $id, RecordImporter $importer, AuditService $audit): void
    {
        $this->authorizeReview();
        $r = $this->record($id);
        abort_unless($r->resource_type === 'patient', 400);
        $this->runImport($r, $importer, $audit, 'create', null);
    }

    public function startLink(int $id): void
    {
        $this->authorizeReview();
        $this->record($id);
        $this->linkingId = $id;
        $this->patientSearch = '';
    }

    public function linkTo(int $patientId, RecordImporter $importer, AuditService $audit): void
    {
        $this->authorizeReview();
        $r = $this->record((int) $this->linkingId);
        abort_unless($r->resource_type === 'patient', 400);
        abort_unless(Patient::on('tenant')->whereKey($patientId)->exists(), 404);
        $this->runImport($r, $importer, $audit, 'link', $patientId);
        $this->linkingId = null;
    }

    public function reject(int $id, RecordImporter $importer, AuditService $audit): void
    {
        $this->authorizeReview();
        $r = $this->record($id);
        $importer->reject($r, Auth::guard('tenant')->id());
        $audit->logTenant('integration.record_rejected', 'staged_record', $r->id, null, ['type' => $r->resource_type, 'source_id' => $r->source_id]);
        $this->message = 'Record rejected.';
    }

    /** Import everything that needs no judgement: exact matches, new patients, and clinical data for linked patients. */
    public function importConfident(RecordImporter $importer, AuditService $audit): void
    {
        $this->authorizeReview();
        abort_unless($this->moduleOn(), 403);
        $userId = Auth::guard('tenant')->id();
        $done = 0;
        $q = StagedRecord::on('tenant')->where('status', 'pending')
            ->whereIn('source_id', ExternalRecordSource::where('kind', $this->kind)->when($this->sourceId, fn ($q) => $q->whereKey($this->sourceId))->select('id'));
        (clone $q)->where('resource_type', 'patient')->whereIn('match_status', ['linked', 'matched', 'new'])->orderBy('id')->limit(2000)
            ->get()->each(function ($r) use ($importer, $userId, &$done) { $importer->import($r, $userId); $done += $r->status === 'imported' ? 1 : 0; });
        (clone $q)->where('resource_type', '!=', 'patient')->orderBy('id')->limit(5000)
            ->get()->each(function ($r) use ($importer, $userId, &$done) { $importer->import($r, $userId); $done += in_array($r->status, ['imported', 'duplicate'], true) ? 1 : 0; });
        $audit->logTenant('integration.bulk_import', 'external_record_source', $this->sourceId ?: null, null, ['kind' => $this->kind, 'records' => $done]);
        $this->message = "{$done} records processed. Possible matches and conflicts still need a decision.";
    }

    private function runImport(StagedRecord $r, RecordImporter $importer, AuditService $audit, ?string $decision, ?int $patientId): void
    {
        $this->reset('message', 'error');
        $importer->import($r, Auth::guard('tenant')->id(), $decision, $patientId);
        $r->refresh();
        $audit->logTenant('integration.record_' . $r->status, 'staged_record', $r->id, null,
            ['type' => $r->resource_type, 'source_id' => $r->source_id, 'patient_id' => $r->matched_patient_id, 'decision' => $decision]);
        if ($r->status === 'failed') $this->error = $r->result ?? 'Import failed.';
        elseif ($r->status === 'pending') $this->error = $r->result ?? 'Still waiting.';
        else $this->message = $r->result ?? 'Done.';
    }

    public function render()
    {
        $sources = ExternalRecordSource::on('tenant')->where('kind', $this->kind)->orderBy('name')->get(['id', 'name']);
        $ids = ExternalRecordSource::withTrashed()->where('kind', $this->kind)->when($this->sourceId, fn ($q) => $q->whereKey($this->sourceId))->pluck('id');

        $records = StagedRecord::on('tenant')->whereIn('source_id', $ids)
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($this->type === 'patient', fn ($q) => $q->where('resource_type', 'patient'), fn ($q) => $q->where('resource_type', '!=', 'patient'))
            ->with(['source:id,name', 'patient:id,patient_number,first_name,last_name,date_of_birth,national_id,phone_primary'])
            ->orderByRaw("CASE match_status WHEN 'conflict' THEN 0 WHEN 'possible' THEN 1 ELSE 2 END")->orderBy('id')
            ->paginate(25);

        $counts = StagedRecord::on('tenant')->whereIn('source_id', $ids)->where('status', 'pending')
            ->selectRaw("CASE WHEN resource_type = 'patient' THEN 'patient' ELSE 'clinical' END as t, count(*) as n")
            ->groupBy('t')->pluck('n', 't');

        $candidates = $this->linkingId && strlen(trim($this->patientSearch)) >= 2
            ? Patient::on('tenant')->where(function ($q) {
                $term = trim($this->patientSearch);
                $q->where('patient_number', 'like', "%{$term}%")->orWhere('national_id', 'like', "%{$term}%")
                  ->orWhere(function ($q) use ($term) {
                      foreach (preg_split('/\s+/', $term) as $w) {
                          $q->where(fn ($q) => $q->where('first_name', 'like', "%{$w}%")->orWhere('last_name', 'like', "%{$w}%"));
                      }
                  });
            })->orderBy('last_name')->limit(10)->get(['id', 'patient_number', 'first_name', 'last_name', 'date_of_birth', 'national_id'])
            : collect();

        $kinds = $this->kinds();
        $moduleOn = in_array($this->kind, $kinds, true);
        return view('livewire.tenant.integrations.record-import-review', compact('sources', 'records', 'counts', 'candidates', 'kinds', 'moduleOn'));
    }
}
