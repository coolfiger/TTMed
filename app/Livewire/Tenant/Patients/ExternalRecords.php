<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\ExternalHistoryEntry;
use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\Patient;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Patient file → External Records: what came in from outside EMR/EHR systems, and from where. */
class ExternalRecords extends Component
{
    #[Locked] public int $patientId;
    public string $filter = 'all';

    public function mount(int $patientId, AuditService $audit): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('patients.medical_history'), 403);
        abort_unless(Patient::on('tenant')->whereKey($patientId)->exists(), 404);
        $this->patientId = $patientId;
        $audit->logTenant('patient.external_records_viewed', 'patient', $patientId);
    }

    public static function hasAny(int $patientId): bool
    {
        return ExternalPatientLink::on('tenant')->where('patient_id', $patientId)->exists()
            || ExternalHistoryEntry::on('tenant')->where('patient_id', $patientId)->exists();
    }

    public function render()
    {
        $sources = ExternalRecordSource::withTrashed()->get(['id', 'name', 'kind'])->keyBy('id');
        $links = ExternalPatientLink::on('tenant')->where('patient_id', $this->patientId)->orderBy('created_at')->get();
        $history = ExternalHistoryEntry::on('tenant')->where('patient_id', $this->patientId)
            ->when($this->filter !== 'all', fn ($q) => $q->where('resource_type', $this->filter))
            ->orderByDesc('occurred_at')->limit(300)->get();

        $db = DB::connection('tenant');
        $merged = [];
        foreach (['patient_allergies' => ['Allergy', 'allergen'], 'patient_conditions' => ['Condition', 'condition_name'],
                  'patient_medications' => ['Medication', 'medication_name']] as $table => [$label, $col]) {
            foreach ($db->table($table)->where('patient_id', $this->patientId)->whereNotNull('external_source_id')->get([$col, 'external_source_id', 'created_at']) as $row) {
                $merged[] = ['type' => $label, 'name' => $row->{$col}, 'source' => $sources[$row->external_source_id]->name ?? 'Unknown', 'at' => $row->created_at];
            }
        }
        $vitals = $db->table('vital_signs')->where('patient_id', $this->patientId)->whereNotNull('external_source_id')->count();

        return view('livewire.tenant.patients.external-records', compact('sources', 'links', 'history', 'merged', 'vitals'));
    }
}
