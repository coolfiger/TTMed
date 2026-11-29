<?php

namespace App\Services;

use App\Models\Tenant\Encounter;
use App\Models\Tenant\Patient;
use App\Models\Tenant\SpecialtyRecord;
use App\Models\Tenant\User;
use App\Specialties\SpecialtyRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * All writes to specialty records go through here so the rules hold everywhere:
 *  - only doctors with the module enabled can record
 *  - the encounter (if any) must belong to the same patient
 *  - drafts are editable only by their author; signed records are never edited
 *  - corrections to signed records are amendments with a reason, linked to the original
 *  - every write is audited (without clinical content in the audit row)
 */
class SpecialtyRecordService
{
    public function __construct(private AuditService $audit) {}

    public function save(
        User $user,
        Patient $patient,
        string $moduleKey,
        string $formKey,
        array $data,
        ?int $encounterId = null,
        ?SpecialtyRecord $draft = null,
        bool $sign = false,
    ): SpecialtyRecord {
        $module = SpecialtyRegistry::find($moduleKey);
        if (!$module || !$module->form($formKey)) {
            throw new \InvalidArgumentException('Unknown specialty form.');
        }
        if (!SpecialtyRegistry::userHasModule($user, $moduleKey)) {
            throw new AuthorizationException('This module is not enabled for your account.');
        }
        $this->assertEncounter($patient, $encounterId);

        $clean    = $module->sanitize($formKey, $data);
        if (!$clean) {
            throw new \InvalidArgumentException('The form is empty.');
        }
        $computed = $module->compute($formKey, $clean);
        $summary  = $module->summarize($formKey, $clean, $computed);
        $recordedAt = $this->recordedAt($module->form($formKey), $clean);

        return DB::connection('tenant')->transaction(function () use ($user, $patient, $moduleKey, $formKey, $clean, $computed, $summary, $recordedAt, $encounterId, $draft, $sign) {
            if ($draft) {
                $draft = SpecialtyRecord::on('tenant')->lockForUpdate()->findOrFail($draft->id);
                if ($draft->patient_id !== $patient->id || $draft->module_key !== $moduleKey || $draft->form_key !== $formKey) {
                    throw new AuthorizationException('Record does not match this patient/form.');
                }
                if (!$draft->isEditable() || $draft->recorded_by !== $user->id) {
                    throw new AuthorizationException('Only the author can edit an unsigned draft.');
                }
                $draft->update(['data' => $clean, 'computed' => $computed, 'summary' => $summary, 'recorded_at' => $recordedAt, 'encounter_id' => $encounterId ?? $draft->encounter_id]);
                $record = $draft;
                $this->audit->logTenant('specialty_record.updated', 'specialty_record', $record->id, null, ['module' => $moduleKey, 'form' => $formKey], "Draft updated for patient #{$patient->id}");
            } else {
                $record = SpecialtyRecord::on('tenant')->create([
                    'patient_id'          => $patient->id,
                    'encounter_id'        => $encounterId,
                    'module_key'          => $moduleKey,
                    'form_key'            => $formKey,
                    'data'                => $clean,
                    'computed'            => $computed,
                    'summary'             => $summary,
                    'status'              => 'draft',
                    'attending_doctor_id' => $user->id,
                    'recorded_by'         => $user->id,
                    'recorded_at'         => $recordedAt,
                ]);
                $this->audit->logTenant('specialty_record.created', 'specialty_record', $record->id, null, ['module' => $moduleKey, 'form' => $formKey], "Created for patient #{$patient->id}");
            }

            if ($sign) {
                $this->signRecord($record, $user);
            }
            return $record->fresh();
        });
    }

    public function sign(SpecialtyRecord $record, User $user): SpecialtyRecord
    {
        return DB::connection('tenant')->transaction(function () use ($record, $user) {
            $record = SpecialtyRecord::on('tenant')->lockForUpdate()->findOrFail($record->id);
            if (!$record->isEditable()) {
                throw new \LogicException('Record is already signed.');
            }
            if ($record->attending_doctor_id !== $user->id || !SpecialtyRegistry::userHasModule($user, $record->module_key)) {
                throw new AuthorizationException('Only the attending doctor can sign this record.');
            }
            $this->signRecord($record, $user);
            return $record->fresh();
        });
    }

    /**
     * Correct a signed record. The original is kept unchanged (its data and hash stay intact);
     * a new signed record carries the corrected data and the reason.
     */
    public function amend(SpecialtyRecord $original, User $user, array $data, string $reason): SpecialtyRecord
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new \InvalidArgumentException('An amendment reason is required.');
        }
        if (!SpecialtyRegistry::userHasModule($user, $original->module_key)) {
            throw new AuthorizationException('This module is not enabled for your account.');
        }

        return DB::connection('tenant')->transaction(function () use ($original, $user, $data, $reason) {
            $original = SpecialtyRecord::on('tenant')->lockForUpdate()->findOrFail($original->id);
            if (!$original->isSigned() || $original->superseded_by_id) {
                throw new \LogicException('Only the current signed version can be amended.');
            }
            $module   = $original->module();
            $clean    = $module->sanitize($original->form_key, $data);
            $computed = $module->compute($original->form_key, $clean);

            $new = SpecialtyRecord::on('tenant')->create([
                'patient_id'          => $original->patient_id,
                'encounter_id'        => $original->encounter_id,
                'module_key'          => $original->module_key,
                'form_key'            => $original->form_key,
                'form_version'        => $original->form_version,
                'data'                => $clean,
                'computed'            => $computed,
                'summary'             => $module->summarize($original->form_key, $clean, $computed),
                'status'              => 'draft',
                'attending_doctor_id' => $user->id,
                'recorded_by'         => $user->id,
                'recorded_at'         => $original->recorded_at,
                'amends_record_id'    => $original->id,
                'amendment_reason'    => mb_substr($reason, 0, 500),
            ]);
            $this->signRecord($new, $user);

            // Only status/link columns change on the original; its clinical data and hash are untouched.
            $original->update(['status' => 'amended', 'superseded_by_id' => $new->id]);

            $this->audit->logTenant('specialty_record.amended', 'specialty_record', $original->id, null,
                ['module' => $original->module_key, 'form' => $original->form_key, 'new_record_id' => $new->id],
                'Amended: ' . mb_substr($reason, 0, 200));

            return $new->fresh();
        });
    }

    /** Draft records may be discarded by their author; signed records never. */
    public function discardDraft(SpecialtyRecord $record, User $user): void
    {
        if (!$record->isEditable() || $record->recorded_by !== $user->id) {
            throw new AuthorizationException('Only the author can discard an unsigned draft.');
        }
        $this->audit->logTenant('specialty_record.discarded', 'specialty_record', $record->id, null,
            ['module' => $record->module_key, 'form' => $record->form_key], "Draft discarded for patient #{$record->patient_id}");
        $record->delete();
    }

    private function signRecord(SpecialtyRecord $record, User $user): void
    {
        $record->update([
            'status'       => 'signed',
            'signed_by'    => $user->id,
            'signed_at'    => now(),
            'content_hash' => SpecialtyRecord::hashData($record->data ?? []),
        ]);
        $this->audit->logTenant('specialty_record.signed', 'specialty_record', $record->id, null,
            ['module' => $record->module_key, 'form' => $record->form_key], "Signed for patient #{$record->patient_id}");
    }

    /** Clinical date of the record: the form's date field (e.g. scan date) when given, else now. */
    private function recordedAt(array $form, array $data): \Carbon\Carbon
    {
        $key = $form['date_field'] ?? null;
        if ($key && !empty($data[$key])) {
            $date = \Carbon\Carbon::parse($data[$key]);
            if ($date->isFuture()) {
                throw new \InvalidArgumentException('The record date cannot be in the future.');
            }
            return $date->isToday() ? now() : $date->setTime(12, 0);
        }
        return now();
    }

    private function assertEncounter(Patient $patient, ?int $encounterId): void
    {
        if ($encounterId && !Encounter::on('tenant')->where('id', $encounterId)->where('patient_id', $patient->id)->exists()) {
            throw new AuthorizationException('Encounter does not belong to this patient.');
        }
    }
}
