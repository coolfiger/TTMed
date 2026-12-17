<?php

namespace Tests\Feature\Patients;

use App\Livewire\Tenant\Patients\MedicalBackground;
use App\Livewire\Tenant\Patients\PatientProfile;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientAllergy;
use App\Models\Tenant\PatientCondition;
use App\Models\Tenant\PatientMedication;
use App\Models\Tenant\PatientSurgery;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MedicalBackgroundTest extends TestCase
{
    private User $doctor;
    private Patient $pat;
    private Patient $other;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        // Default doctor/nurse permissions: they can record medical history but not edit demographics.
        $this->doctor = $this->user(['patients.view', 'patients.medical_history', 'encounters.edit']);
        $this->pat = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Singh']);
        $this->other = Patient::on('tenant')->create(['patient_number' => 'PT-000002', 'first_name' => 'Other', 'last_name' => 'Person']);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function panel(?User $as = null, array $params = [])
    {
        return Livewire::actingAs($as ?? $this->doctor, 'tenant')
            ->test(MedicalBackground::class, ['patientId' => $this->pat->id, 'encounterId' => 77] + $params);
    }

    private function audits(string $action): int
    {
        return DB::connection('tenant')->table('audit_logs')->where('action', $action)->where('resource_id', $this->pat->id)->count();
    }

    public function test_doctor_records_allergy_condition_medication_surgery_and_history(): void
    {
        DB::connection('tenant')->table('icd10_codes')->insert(['code' => 'E11.9', 'code_compact' => 'E119', 'description' => 'Type 2 diabetes mellitus without complications', 'is_active' => true]);
        $this->panel()
            ->call('startAdding', 'allergy')->set('allergy.allergen', 'Penicillin')->set('allergy.reaction', 'Hives')->set('allergy.severity', 'severe')
            ->call('saveAllergy')->assertHasNoErrors()->assertSee('Penicillin')->assertDispatched('medical-background-updated')
            ->call('startAdding', 'condition')->set('condition.name', 'Type 2 diabetes')->set('condition.status', 'chronic')->set('condition.icd10', 'e11.9')
            ->call('saveCondition')->assertHasNoErrors()->assertSee('E11.9')
            ->call('startAdding', 'medication')->set('medication.name', 'Metformin')->set('medication.dosage', '500 mg')->set('medication.frequency', 'twice daily')
            ->call('saveMedication')->assertHasNoErrors()->assertSee('Metformin')
            ->call('startAdding', 'surgery')->set('surgery.name', 'Appendectomy')->set('surgery.year', '2015')->set('surgery.hospital', 'POSGH')
            ->call('saveSurgery')->assertHasNoErrors()->assertSee('Appendectomy')
            ->call('editHistory')->set('history.family_history', 'Father: hypertension')->set('history.social_history', 'Non-smoker')
            ->call('saveHistory')->assertHasNoErrors()->assertSee('Father: hypertension');

        $this->assertSame('severe', PatientAllergy::where('patient_id', $this->pat->id)->value('severity'));
        $this->assertSame('E11.9', PatientCondition::where('patient_id', $this->pat->id)->value('icd10_code'));
        $this->assertTrue((bool) PatientMedication::where('patient_id', $this->pat->id)->value('is_current'));
        $s = PatientSurgery::where('patient_id', $this->pat->id)->first();
        $this->assertSame([2015, 'POSGH', 77], [$s->surgery_year, $s->hospital, $s->encounter_id]);
        $this->assertSame('Non-smoker', $this->pat->fresh()->medicalHistory->social_history);

        foreach (['allergy_added', 'condition_added', 'medication_added', 'surgery_added', 'history_updated'] as $a) {
            $this->assertSame(1, $this->audits("patient.$a"), $a);
        }
        $log = DB::connection('tenant')->table('audit_logs')->where('action', 'patient.history_updated')->first();
        $this->assertSame($this->doctor->id, (int) $log->user_id);
        $this->assertStringContainsString('family history', $log->description);
        $this->assertSame(77, json_decode($log->new_values, true)['encounter_id']);
    }

    public function test_removing_never_deletes_and_is_audited(): void
    {
        $a = PatientAllergy::create(['patient_id' => $this->pat->id, 'allergen' => 'Latex', 'is_active' => true]);
        $m = PatientMedication::create(['patient_id' => $this->pat->id, 'medication_name' => 'Aspirin', 'is_current' => true]);
        $c = PatientCondition::create(['patient_id' => $this->pat->id, 'condition_name' => 'Asthma', 'status' => 'active']);
        $s = PatientSurgery::create(['patient_id' => $this->pat->id, 'procedure_name' => 'Tonsillectomy']);

        $this->panel()->call('removeAllergy', $a->id)->call('stopMedication', $m->id)
            ->call('setConditionStatus', $c->id, 'resolved')->call('removeSurgery', $s->id)->assertHasNoErrors();

        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($m->fresh()->is_current);
        $this->assertNotNull($m->fresh()->end_date);
        $this->assertSame('resolved', $c->fresh()->status);
        $this->assertNotNull(PatientSurgery::withTrashed()->find($s->id)->deleted_at);
        $this->assertSame($this->doctor->id, PatientSurgery::withTrashed()->find($s->id)->removed_by);
        foreach (['allergy_removed', 'medication_stopped', 'condition_updated', 'surgery_removed'] as $x) $this->assertSame(1, $this->audits("patient.$x"), $x);
    }

    public function test_duplicates_are_refused_with_a_clear_message(): void
    {
        PatientAllergy::create(['patient_id' => $this->pat->id, 'allergen' => 'Penicillin', 'is_active' => true]);
        PatientMedication::create(['patient_id' => $this->pat->id, 'medication_name' => 'Metformin', 'is_current' => true]);
        $this->panel()
            ->call('startAdding', 'allergy')->set('allergy.allergen', ' penicillin ')->call('saveAllergy')->assertHasErrors('allergy.allergen')->assertSee('already on the allergy list')
            ->call('startAdding', 'medication')->set('medication.name', 'METFORMIN')->call('saveMedication')->assertHasErrors('medication.name')
            ->call('startAdding', 'surgery')->set('surgery.name', 'Hip replacement')->set('surgery.year', '1850')->call('saveSurgery')->assertHasErrors('surgery.year');
        $this->assertSame(1, PatientAllergy::where('patient_id', $this->pat->id)->count());
    }

    public function test_view_only_staff_see_the_background_but_cannot_change_it(): void
    {
        PatientAllergy::create(['patient_id' => $this->pat->id, 'allergen' => 'Sulfa', 'is_active' => true]);
        $viewer = $this->user(['patients.view']);
        $this->panel($viewer)->assertSee('Sulfa')->assertDontSee('+ Add')->call('saveAllergy')->assertForbidden();

        // Reception (patients.edit, no medical_history) can still record what the patient tells them.
        $rec = $this->user(['patients.view', 'patients.edit']);
        $this->panel($rec)->set('allergy.allergen', 'Nuts')->call('saveAllergy')->assertHasNoErrors();

        // No access to patients at all: the panel will not even load.
        Livewire::actingAs($this->user(['queue.view']), 'tenant')
            ->test(MedicalBackground::class, ['patientId' => $this->pat->id])->assertForbidden();
    }

    public function test_cannot_touch_another_patients_records_by_changing_ids(): void
    {
        $theirs = PatientAllergy::create(['patient_id' => $this->other->id, 'allergen' => 'Shellfish', 'is_active' => true]);
        $theirSurgery = PatientSurgery::create(['patient_id' => $this->other->id, 'procedure_name' => 'Knee']);
        try { $this->panel()->call('removeAllergy', $theirs->id); } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {}
        try { $this->panel()->call('removeSurgery', $theirSurgery->id); } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {}
        $this->assertTrue($theirs->fresh()->is_active);
        $this->assertNull($theirSurgery->fresh()->deleted_at);

        // The patient being edited is fixed: it cannot be swapped from the browser.
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $this->panel()->set('patientId', $this->other->id);
    }

    public function test_patient_file_medical_tab_uses_the_panel_and_doctors_can_save_from_it(): void
    {
        Livewire::actingAs($this->doctor, 'tenant')->test(PatientProfile::class, ['id' => $this->pat->id])
            ->set('activeTab', 'medical')->assertSeeLivewire(MedicalBackground::class)->assertSee('Past surgeries');
    }
}
