<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientAllergy;
use App\Models\Tenant\PatientCondition;
use App\Models\Tenant\PatientMedication;
use App\Models\Tenant\PatientSurgery;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A patient's medical background: allergies, conditions, current medications, past surgeries
 * and history notes. One component used on the patient file, in the nurse's assessment and in
 * the doctor's consultation, so all three edit the same records the same way.
 *
 * Editing needs patients.medical_history (doctors, nurses) or patients.edit; every change is audited.
 * Nothing is hard-deleted: allergies are deactivated, medications stopped, surgeries soft-deleted.
 */
class MedicalBackground extends Component
{
    public const SECTIONS = ['allergies', 'conditions', 'medications', 'surgeries', 'history'];
    public const SEVERITIES = ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe', 'life_threatening' => 'Life-threatening'];
    public const STATUSES = ['active' => 'Active', 'chronic' => 'Chronic', 'in_remission' => 'In remission', 'resolved' => 'Resolved'];
    public const HISTORY_FIELDS = [
        'family_history'       => 'Family history',
        'social_history'       => 'Social history (smoking, alcohol, work)',
        'obstetric_history'    => 'Obstetric history',
        'immunisation_history' => 'Immunisation history',
        'surgical_history'     => 'Other surgical notes',
        'other_notes'          => 'Other notes',
    ];

    #[Locked] public int $patientId;
    #[Locked] public ?int $encounterId = null;
    #[Locked] public bool $compact = false;
    #[Locked] public array $sections = self::SECTIONS;

    public string $adding = '';
    public array $allergy = [];
    public array $condition = [];
    public array $medication = [];
    public array $surgery = [];
    public array $history = [];
    public bool $editingHistory = false;
    public string $message = '';

    public function mount(int $patientId, ?int $encounterId = null, bool $compact = false, ?array $sections = null): void
    {
        abort_unless($this->user()?->hasPermission('patients.view') || $this->canEdit(), 403);
        Patient::findOrFail($patientId); // tenant connection: another centre's patient is never found
        $this->patientId = $patientId;
        $this->encounterId = $encounterId;
        $this->compact = $compact;
        $this->sections = array_values(array_intersect(self::SECTIONS, $sections ?? self::SECTIONS));
        $this->resetForms();
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function canEdit(): bool
    {
        $u = $this->user();
        return (bool) ($u && ($u->hasPermission('patients.medical_history') || $u->hasPermission('patients.edit')));
    }

    private function authorizeEdit(): Patient
    {
        abort_unless($this->canEdit(), 403);
        return Patient::findOrFail($this->patientId);
    }

    private function resetForms(): void
    {
        $this->allergy = ['allergen' => '', 'reaction' => '', 'severity' => ''];
        $this->condition = ['name' => '', 'icd10' => '', 'date' => '', 'status' => 'active', 'notes' => ''];
        $this->medication = ['name' => '', 'dosage' => '', 'frequency' => '', 'route' => '', 'start' => ''];
        $this->surgery = ['name' => '', 'year' => '', 'hospital' => '', 'notes' => ''];
        $this->resetValidation();
    }

    public function startAdding(string $what): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetForms();
        $this->message = '';
        $this->adding = in_array($what, ['allergy', 'condition', 'medication', 'surgery'], true) ? $what : '';
    }

    public function cancel(): void
    {
        $this->adding = '';
        $this->editingHistory = false;
        $this->resetForms();
    }

    private function changed(string $action, string $desc, array $new = [], ?array $old = null): void
    {
        app(AuditService::class)->logTenant($action, 'Patient', $this->patientId, $old,
            $new + ($this->encounterId ? ['encounter_id' => $this->encounterId] : []), $desc);
        $this->adding = '';
        $this->resetForms();
        $this->message = $desc;
        $this->dispatch('medical-background-updated', patientId: $this->patientId);
    }

    // ── Allergies ───────────────────────────────────────────────────────

    public function saveAllergy(): void
    {
        $p = $this->authorizeEdit();
        $this->validate([
            'allergy.allergen' => 'required|string|max:150',
            'allergy.reaction' => 'nullable|string|max:200',
            'allergy.severity' => 'nullable|in:' . implode(',', array_keys(self::SEVERITIES)),
        ], [], ['allergy.allergen' => 'allergen']);
        $name = trim($this->allergy['allergen']);
        if (PatientAllergy::where('patient_id', $p->id)->where('is_active', true)->whereRaw('LOWER(allergen) = ?', [mb_strtolower($name)])->exists()) {
            $this->addError('allergy.allergen', "$name is already on the allergy list.");
            return;
        }
        $a = PatientAllergy::create([
            'patient_id' => $p->id, 'allergen' => $name, 'reaction' => trim($this->allergy['reaction']) ?: null,
            'severity' => $this->allergy['severity'] ?: null, 'is_active' => true, 'recorded_by' => $this->user()->id,
        ]);
        $this->changed('patient.allergy_added', "Allergy added: $name", $a->only(['id', 'allergen', 'reaction', 'severity']));
    }

    public function removeAllergy(int $id): void
    {
        $p = $this->authorizeEdit();
        $a = PatientAllergy::where('patient_id', $p->id)->where('is_active', true)->findOrFail($id);
        $a->update(['is_active' => false]);
        $this->changed('patient.allergy_removed', "Allergy removed: {$a->allergen}", [], $a->only(['id', 'allergen', 'reaction', 'severity']));
    }

    // ── Conditions ──────────────────────────────────────────────────────

    public function saveCondition(): void
    {
        $p = $this->authorizeEdit();
        $this->validate([
            'condition.name'   => 'required|string|max:200',
            'condition.icd10'  => 'nullable|string|max:10',
            'condition.date'   => 'nullable|date|before_or_equal:today',
            'condition.status' => 'required|in:' . implode(',', array_keys(self::STATUSES)),
            'condition.notes'  => 'nullable|string|max:1000',
        ], [], ['condition.name' => 'condition', 'condition.date' => 'date diagnosed']);
        $icd = null;
        if (trim($this->condition['icd10']) !== '') {
            $icd = \App\Clinical\Icd10Catalogue::find($this->condition['icd10']);
            if (!$icd) {
                $this->addError('condition.icd10', '"' . trim($this->condition['icd10']) . '" is not an ICD-10 code. Pick one from the list, or leave it blank.');
                return;
            }
        }
        $name = trim($this->condition['name']);
        if (PatientCondition::where('patient_id', $p->id)->where('status', '!=', 'resolved')->whereRaw('LOWER(condition_name) = ?', [mb_strtolower($name)])->exists()) {
            $this->addError('condition.name', "$name is already on the condition list. Change its status there instead.");
            return;
        }
        $c = PatientCondition::create([
            'patient_id' => $p->id, 'condition_name' => $name, 'icd10_code' => $icd?->code,
            'diagnosed_date' => $this->condition['date'] ?: null, 'status' => $this->condition['status'],
            'notes' => trim($this->condition['notes']) ?: null, 'recorded_by' => $this->user()->id,
        ]);
        $this->changed('patient.condition_added', "Condition added: $name", $c->only(['id', 'condition_name', 'icd10_code', 'status']));
    }

    public function setConditionStatus(int $id, string $status): void
    {
        $p = $this->authorizeEdit();
        abort_unless(isset(self::STATUSES[$status]), 422);
        $c = PatientCondition::where('patient_id', $p->id)->findOrFail($id);
        if ($c->status === $status) return;
        $old = $c->status;
        $c->update(['status' => $status]);
        $this->changed('patient.condition_updated', "{$c->condition_name}: " . self::STATUSES[$old] . ' → ' . self::STATUSES[$status],
            ['id' => $c->id, 'status' => $status], ['status' => $old]);
    }

    // ── Medications ─────────────────────────────────────────────────────

    public function saveMedication(): void
    {
        $p = $this->authorizeEdit();
        $this->validate([
            'medication.name'      => 'required|string|max:150',
            'medication.dosage'    => 'nullable|string|max:100',
            'medication.frequency' => 'nullable|string|max:100',
            'medication.route'     => 'nullable|string|max:50',
            'medication.start'     => 'nullable|date|before_or_equal:today',
        ], [], ['medication.name' => 'medication', 'medication.start' => 'start date']);
        $name = trim($this->medication['name']);
        if (PatientMedication::where('patient_id', $p->id)->where('is_current', true)->whereRaw('LOWER(medication_name) = ?', [mb_strtolower($name)])->exists()) {
            $this->addError('medication.name', "$name is already a current medication. Stop it first to record a new dose.");
            return;
        }
        $m = PatientMedication::create([
            'patient_id' => $p->id, 'medication_name' => $name,
            'dosage' => trim($this->medication['dosage']) ?: null, 'frequency' => trim($this->medication['frequency']) ?: null,
            'route' => trim($this->medication['route']) ?: null, 'start_date' => $this->medication['start'] ?: null,
            'is_current' => true, 'recorded_by' => $this->user()->id,
        ]);
        $this->changed('patient.medication_added', "Medication added: $name", $m->only(['id', 'medication_name', 'dosage', 'frequency', 'route']));
    }

    public function stopMedication(int $id): void
    {
        $p = $this->authorizeEdit();
        $m = PatientMedication::where('patient_id', $p->id)->where('is_current', true)->findOrFail($id);
        $m->update(['is_current' => false, 'end_date' => now()->toDateString()]);
        $this->changed('patient.medication_stopped', "Medication stopped: {$m->medication_name}", ['id' => $m->id, 'end_date' => $m->end_date?->toDateString() ?? now()->toDateString()]);
    }

    // ── Surgeries ───────────────────────────────────────────────────────

    public function saveSurgery(): void
    {
        $p = $this->authorizeEdit();
        $this->validate([
            'surgery.name'     => 'required|string|max:200',
            'surgery.year'     => 'nullable|integer|min:1900|max:' . now()->year,
            'surgery.hospital' => 'nullable|string|max:150',
            'surgery.notes'    => 'nullable|string|max:1000',
        ], [], ['surgery.name' => 'surgery', 'surgery.year' => 'year']);
        $s = PatientSurgery::create([
            'patient_id' => $p->id, 'procedure_name' => trim($this->surgery['name']),
            'surgery_year' => $this->surgery['year'] !== '' ? (int) $this->surgery['year'] : null,
            'hospital' => trim($this->surgery['hospital']) ?: null, 'notes' => trim($this->surgery['notes']) ?: null,
            'encounter_id' => $this->encounterId, 'recorded_by' => $this->user()->id,
        ]);
        $this->changed('patient.surgery_added', "Past surgery added: {$s->procedure_name}", $s->only(['id', 'procedure_name', 'surgery_year', 'hospital']));
    }

    public function removeSurgery(int $id): void
    {
        $p = $this->authorizeEdit();
        $s = PatientSurgery::where('patient_id', $p->id)->findOrFail($id);
        $s->update(['removed_by' => $this->user()->id]);
        $s->delete();
        $this->changed('patient.surgery_removed', "Past surgery removed: {$s->procedure_name}", [], $s->only(['id', 'procedure_name', 'surgery_year', 'hospital']));
    }

    // ── History notes ───────────────────────────────────────────────────

    public function editHistory(): void
    {
        abort_unless($this->canEdit(), 403);
        $h = Patient::findOrFail($this->patientId)->medicalHistory;
        $this->history = collect(self::HISTORY_FIELDS)->map(fn ($_, $k) => (string) ($h?->$k ?? ''))->all();
        $this->editingHistory = true;
        $this->message = '';
    }

    public function saveHistory(): void
    {
        $p = $this->authorizeEdit();
        $rules = [];
        foreach (array_keys(self::HISTORY_FIELDS) as $k) $rules["history.$k"] = 'nullable|string|max:5000';
        $this->validate($rules);
        $h = $p->medicalHistory;
        $old = $h ? $h->only(array_keys(self::HISTORY_FIELDS)) : [];
        $new = collect(self::HISTORY_FIELDS)->map(fn ($_, $k) => trim((string) ($this->history[$k] ?? '')) ?: null)->all();
        $diff = array_filter($new, fn ($v, $k) => ($old[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        $this->editingHistory = false;
        if (!$diff) { $this->message = 'No changes to the history notes.'; return; }
        $p->medicalHistory()->updateOrCreate(['patient_id' => $p->id], $new + ['updated_by' => $this->user()->id]);
        $this->changed('patient.history_updated', 'History notes updated: ' . implode(', ', array_map(fn ($k) => mb_strtolower(self::HISTORY_FIELDS[$k]), array_keys($diff))),
            $diff, array_intersect_key($old, $diff));
    }

    #[On('medical-background-updated')]
    public function refreshFromElsewhere(): void
    {
        // Re-render when another panel on the page changed this patient.
    }

    public function render()
    {
        $p = Patient::with(['allergies', 'conditions', 'medications', 'surgeries', 'medicalHistory'])->findOrFail($this->patientId);
        $codes = $p->conditions->pluck('icd10_code')->filter()->unique()->values()->all();
        return view('livewire.tenant.patients.medical-background', [
            'p' => $p,
            'icdNames' => $codes ? \App\Models\Tenant\Icd10Code::whereIn('code', $codes)->pluck('description', 'code')->all() : [],
            'canEdit' => $this->canEdit(),
        ]);
    }
}
