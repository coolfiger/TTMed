<?php

namespace App\Integrations\Records;

use App\Models\Tenant\Branch;
use App\Models\Tenant\ExternalHistoryEntry;
use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\Patient;
use App\Models\Tenant\StagedRecord;
use App\Services\PatientNumberService;
use Illuminate\Support\Facades\DB;

/**
 * Moves staged records into TTMed. Merge rules:
 *   • Patients: a new record creates a patient; a matched record only fills fields that are
 *     empty in TTMed. Existing TTMed values are never overwritten; differences stay on the
 *     staged record for staff to see.
 *   • Allergies, conditions, medications: added unless TTMed already has the same item.
 *   • Vitals: added with their original date; never attached to a TTMed encounter.
 *   • Visits, immunisations, results: stored as read-only external history.
 * TTMed consultation notes, prescriptions, invoices and other signed records are never touched.
 */
class RecordImporter
{
    public function __construct(private PatientNumberService $numbers) {}

    /**
     * @param  string|null  $decision  for patients: 'create' or 'link' (uses $patientId); null = automatic
     */
    public function import(StagedRecord $r, ?int $userId, ?string $decision = null, ?int $patientId = null): StagedRecord
    {
        if ($r->status !== 'pending' && $r->status !== 'failed') return $r;
        $source = $r->source;

        // Not importable yet: these stay pending rather than failing.
        if ($r->resource_type !== 'patient' && !($r->external_patient_id && $this->linkedPatient($source->id, $r->external_patient_id))) {
            $r->update(['status' => 'pending', 'match_status' => 'unresolved', 'result' => 'Waiting for the patient record']);
            return $r;
        }
        if ($r->resource_type === 'patient' && $decision === null && !in_array($r->match_status, ['linked', 'matched', 'new'], true)) {
            return $r;
        }

        try {
            DB::connection('tenant')->transaction(function () use ($r, $source, $userId, $decision, $patientId) {
                if ($r->resource_type === 'patient') {
                    $this->importPatient($r, $source, $userId, $decision, $patientId);
                } else {
                    $this->importClinical($r, $source);
                }
                $r->decided_by ??= $userId;
                $r->decided_at ??= $userId ? now() : null;
                $r->imported_at = now();
                $r->save();
            });
        } catch (RecordFormatException $e) {
            $r->update(['status' => 'failed', 'result' => mb_substr($e->getMessage(), 0, 255)]);
        }

        // A newly linked patient unblocks clinical records that arrived with it.
        if ($r->resource_type === 'patient' && $r->status === 'imported') {
            $this->resolveWaiting($source, $r->external_patient_id ?? $r->external_id, $userId);
        }
        return $r;
    }

    public function reject(StagedRecord $r, int $userId, string $why = 'Rejected by reviewer'): void
    {
        if ($r->status !== 'pending' && $r->status !== 'failed') return;
        $r->update(['status' => 'rejected', 'result' => mb_substr($why, 0, 255), 'decided_by' => $userId, 'decided_at' => now()]);
    }

    /** Clinical records waiting for their patient: re-check now that the link exists. */
    public function resolveWaiting(ExternalRecordSource $source, string $externalPatientId, ?int $userId): void
    {
        $patientId = $this->linkedPatient($source->id, $externalPatientId);
        if (!$patientId) return;
        StagedRecord::on('tenant')->where('source_id', $source->id)->where('external_patient_id', $externalPatientId)
            ->where('resource_type', '!=', 'patient')->where('status', 'pending')
            ->orderBy('id')->each(function (StagedRecord $c) use ($patientId, $userId) {
                $c->update(['match_status' => 'linked', 'matched_patient_id' => $patientId]);
                $this->import($c, $userId);
            });
    }

    private function importPatient(StagedRecord $r, ExternalRecordSource $source, ?int $userId, ?string $decision, ?int $patientId): void
    {
        $p = $r->payload ?? [];
        $decision ??= in_array($r->match_status, ['linked', 'matched'], true) ? 'link' : ($r->match_status === 'new' ? 'create' : null);
        $patientId ??= $r->matched_patient_id;
        if ($decision === null) throw new RecordFormatException('Needs review before import.');

        if ($decision === 'create') {
            if (empty($p['first_name']) || empty($p['last_name'])) throw new RecordFormatException('First and last name are required to create a patient.');
            $data = array_intersect_key($p, array_flip(PatientMatcher::DEMOGRAPHICS));
            $data['is_deceased'] = !empty($p['is_deceased']);
            foreach ([['national_id', $p['national_id'] ?? null], ['passport', $p['passport_number'] ?? null]] as [$type, $num]) {
                if ($num && ($owner = app(\App\Patients\PatientIdentity::class)->owner($type, $num))) {
                    throw new RecordFormatException("ID {$num} already belongs to {$owner->display_name} ({$owner->patient_number}). Link to that patient instead.");
                }
            }
            $pt = Patient::on('tenant')->create($data + [
                'patient_number' => $this->numbers->generate(),
                'branch_id'      => $source->setting('default_branch_id') ?: Branch::on('tenant')->orderByDesc('is_main')->value('id'),
                'registered_by'  => $userId,
                'is_active'      => true,
                'notes'          => 'Imported from ' . $source->name . ' (' . strtoupper($source->kind) . ').',
            ]);
            $method = 'created';
            $result = 'Created ' . $pt->patient_number;
        } else {
            $pt = Patient::on('tenant')->find($patientId) ?? throw new RecordFormatException('Target patient no longer exists.');
            $fill = [];
            foreach (PatientMatcher::DEMOGRAPHICS as $f) {
                if (!empty($p[$f]) && ($pt->{$f} === null || $pt->{$f} === '')) $fill[$f] = $p[$f];
            }
            if ($fill) $pt->update($fill);
            $r->differences = (new PatientMatcher())->differences($pt->fresh(), $p) ?: null;
            $method = $userId && $r->match_status !== 'linked' ? 'manual' : 'auto';
            $result = 'Linked to ' . $pt->patient_number . ($fill ? ' · filled ' . implode(', ', array_keys($fill)) : '');
        }

        ExternalPatientLink::on('tenant')->updateOrCreate(
            ['source_id' => $source->id, 'external_id' => $r->external_patient_id ?? $r->external_id],
            ['patient_id' => $pt->id, 'linked_by' => $userId, 'method' => $method],
        );

        $r->matched_patient_id = $pt->id;
        $r->status = 'imported';
        $r->result = mb_substr($result, 0, 255);
    }

    private function importClinical(StagedRecord $r, ExternalRecordSource $source): void
    {
        $patientId = $r->external_patient_id ? $this->linkedPatient($source->id, $r->external_patient_id) : null;
        if (!$patientId) throw new RecordFormatException('Waiting for the patient record to be imported.');
        $r->matched_patient_id = $patientId;
        $p = $r->payload ?? [];
        $db = DB::connection('tenant');
        $prov = ['external_source_id' => $source->id, 'external_ref' => mb_substr($r->external_id, 0, 191)];
        $now = now();

        [$table, $row, $dupCheck] = match ($r->resource_type) {
            'allergy' => ['patient_allergies', [
                'allergen' => $p['allergen'], 'reaction' => isset($p['reaction']) ? mb_substr($p['reaction'], 0, 200) : null,
                'severity' => $p['severity'] ?? null, 'is_active' => $p['is_active'] ?? true,
            ], fn ($q) => $q->whereRaw('LOWER(allergen) = ?', [mb_strtolower($p['allergen'])])],
            'condition' => ['patient_conditions', [
                'condition_name' => $p['condition_name'], 'diagnosed_date' => $p['diagnosed_date'] ?? null,
                'status' => $p['status'] ?? 'active', 'notes' => $p['notes'] ?? null,
            ], fn ($q) => $q->whereRaw('LOWER(condition_name) = ?', [mb_strtolower($p['condition_name'])])],
            'medication' => ['patient_medications', [
                'medication_name' => $p['medication_name'], 'dosage' => $p['dosage'] ?? null, 'frequency' => $p['frequency'] ?? null,
                'route' => isset($p['route']) ? mb_substr($p['route'], 0, 50) : null, 'start_date' => $p['start_date'] ?? null,
                'end_date' => $p['end_date'] ?? null, 'is_current' => $p['is_current'] ?? true,
                'prescribed_by' => isset($p['prescribed_by']) ? mb_substr($p['prescribed_by'], 0, 150) : null,
                'notes' => 'Imported from ' . $source->name,
            ], fn ($q) => $q->whereRaw('LOWER(medication_name) = ?', [mb_strtolower($p['medication_name'])])->where('is_current', $p['is_current'] ?? true)],
            'vital' => ['vital_signs', array_intersect_key($p, array_flip(array_values(VitalCodes::MAP))) + [
                'recorded_at' => $p['recorded_at'], 'notes' => 'Imported from ' . $source->name,
            ], null],
            default => [null, null, null],
        };

        if ($table === null) {
            ExternalHistoryEntry::on('tenant')->updateOrCreate(
                ['source_id' => $source->id, 'resource_type' => $r->resource_type, 'external_id' => mb_substr($r->external_id, 0, 191)],
                ['patient_id' => $patientId, 'occurred_at' => $p['occurred_at'] ?? null, 'title' => $p['title'] ?? ucfirst($r->resource_type),
                 'detail' => $p['detail'] ?? null, 'performer' => $p['performer'] ?? null, 'facility' => $p['facility'] ?? $source->name],
            );
            $r->status = 'imported';
            $r->result = 'Added to external history';
            return;
        }

        // Same external record imported before: update our imported copy only.
        $existing = $db->table($table)->where('patient_id', $patientId)->where('external_source_id', $source->id)
            ->where($r->resource_type === 'vital' ? 'recorded_at' : 'external_ref', $r->resource_type === 'vital' ? $p['recorded_at'] : $prov['external_ref'])
            ->first();
        if ($existing) {
            $update = $r->resource_type === 'vital'
                ? array_filter($row, fn ($v, $k) => $v !== null && $existing->{$k} === null, ARRAY_FILTER_USE_BOTH)
                : $row;
            if ($update) $db->table($table)->where('id', $existing->id)->update($update + ['updated_at' => $now]);
            $r->status = 'imported';
            $r->result = 'Updated imported ' . $r->resource_type;
            return;
        }

        if ($dupCheck && $dupCheck($db->table($table)->where('patient_id', $patientId))->exists()) {
            $r->status = 'duplicate';
            $r->result = 'Already on the TTMed record';
            return;
        }

        $db->table($table)->insert($row + $prov + ['patient_id' => $patientId, 'created_at' => $now, 'updated_at' => $now]);
        $r->status = 'imported';
        $r->result = 'Added ' . $r->resource_type;
    }

    private function linkedPatient(int $sourceId, string $externalId): ?int
    {
        $id = ExternalPatientLink::on('tenant')->where('source_id', $sourceId)->where('external_id', $externalId)->value('patient_id');
        return $id ? (int) $id : null;
    }
}
