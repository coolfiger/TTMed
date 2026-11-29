<?php

namespace Tests\Feature\Specialties;

use App\Models\Tenant\Patient;
use App\Models\Tenant\SpecialtyRecord;
use App\Models\Tenant\User;
use App\Services\SpecialtyRecordService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Enforcement rules for specialty records: module access, encounter ownership,
 * signing immutability, amendments and audit.
 */
class SpecialtyRecordServiceTest extends TestCase
{
    private User $doctor;
    private User $otherDoctor;
    private User $nonDoctor;
    private Patient $patient;
    private Patient $otherPatient;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection('tenant');
        $db->statement('CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT, branch_id INTEGER, username TEXT, email TEXT, name TEXT, password TEXT, is_active INTEGER DEFAULT 1, must_change_password INTEGER DEFAULT 0, mfa_enabled INTEGER DEFAULT 0, vaccine_module_enabled INTEGER DEFAULT 0, pediatric_module_enabled INTEGER DEFAULT 0, specialty_modules TEXT, remember_token TEXT, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $db->statement('CREATE TABLE IF NOT EXISTS staff_profiles (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, first_name TEXT, last_name TEXT, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $db->statement('CREATE TABLE IF NOT EXISTS doctors (id INTEGER PRIMARY KEY AUTOINCREMENT, staff_profile_id INTEGER, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $db->statement('CREATE TABLE IF NOT EXISTS patients (id INTEGER PRIMARY KEY AUTOINCREMENT, first_name TEXT, last_name TEXT, created_at DATETIME, updated_at DATETIME, deleted_at DATETIME)');
        $db->statement('CREATE TABLE IF NOT EXISTS encounters (id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id INTEGER, created_at DATETIME, updated_at DATETIME)');
        $db->statement('CREATE TABLE IF NOT EXISTS audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, action TEXT, resource_type TEXT, resource_id INTEGER, old_values TEXT, new_values TEXT, description TEXT, ip_address TEXT, user_agent TEXT, created_at DATETIME)');
        // Same columns as database/migrations/tenant/2026_11_30_000001_create_specialty_records_table.php
        $db->statement('CREATE TABLE specialty_records (id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id INTEGER, encounter_id INTEGER, module_key TEXT, form_key TEXT, form_version INTEGER DEFAULT 1, data TEXT, computed TEXT, summary TEXT, status TEXT DEFAULT "draft", attending_doctor_id INTEGER, recorded_by INTEGER, recorded_at DATETIME, signed_by INTEGER, signed_at DATETIME, content_hash TEXT, amends_record_id INTEGER, superseded_by_id INTEGER, amendment_reason TEXT, created_at DATETIME, updated_at DATETIME)');

        $this->doctor      = $this->makeUser('doc', true, ['obgyn']);
        $this->otherDoctor = $this->makeUser('doc2', true, []);
        $this->nonDoctor   = $this->makeUser('nurse', false, ['obgyn']);
        $this->patient      = Patient::on('tenant')->create(['first_name' => 'A', 'last_name' => 'B']);
        $this->otherPatient = Patient::on('tenant')->create(['first_name' => 'C', 'last_name' => 'D']);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($this->doctor->id)->byDefault();
    }

    protected function tearDown(): void
    {
        foreach (['specialty_records', 'audit_logs', 'encounters', 'patients', 'doctors', 'staff_profiles', 'users'] as $t) {
            DB::connection('tenant')->statement("DROP TABLE IF EXISTS $t");
        }
        parent::tearDown();
    }

    private function makeUser(string $name, bool $doctor, array $modules): User
    {
        $u = User::on('tenant')->forceCreate(['username' => $name, 'name' => "Dr $name", 'password' => 'x', 'is_active' => true, 'specialty_modules' => $modules]);
        $sp = DB::connection('tenant')->table('staff_profiles')->insertGetId(['user_id' => $u->id, 'first_name' => $name, 'last_name' => 'x']);
        if ($doctor) DB::connection('tenant')->table('doctors')->insert(['staff_profile_id' => $sp]);
        return $u->fresh();
    }

    private function service(): SpecialtyRecordService
    {
        return app(SpecialtyRecordService::class);
    }

    private function gynData(): array
    {
        return ['scan_date' => now()->toDateString(), 'approach' => 'transvaginal', 'endometrium_mm' => 5, 'impression' => 'Normal'];
    }

    public function test_doctor_with_module_can_record_and_sign(): void
    {
        $r = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), null, null, true);
        $this->assertSame('signed', $r->status);
        $this->assertSame($this->doctor->id, $r->attending_doctor_id);
        $this->assertSame(SpecialtyRecord::hashData($r->data), $r->content_hash);
        $this->assertFalse($r->isTampered());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'specialty_record.signed')->exists());
    }

    public function test_doctor_without_module_is_refused(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service()->save($this->otherDoctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData());
    }

    public function test_non_doctor_is_refused_even_with_module_key(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service()->save($this->nonDoctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData());
    }

    public function test_encounter_of_another_patient_is_refused(): void
    {
        $enc = DB::connection('tenant')->table('encounters')->insertGetId(['patient_id' => $this->otherPatient->id]);
        $this->expectException(AuthorizationException::class);
        $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), $enc);
    }

    public function test_signed_record_cannot_be_edited_as_draft(): void
    {
        $r = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), null, null, true);
        $this->expectException(AuthorizationException::class);
        $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', ['impression' => 'changed'] + $this->gynData(), null, $r);
    }

    public function test_amendment_keeps_original_unchanged(): void
    {
        $orig = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), null, null, true);
        $hash = $orig->content_hash;
        $new = $this->service()->amend($orig, $this->doctor, ['impression' => 'Corrected'] + $this->gynData(), 'Typo in impression');
        $orig->refresh();
        $this->assertSame('amended', $orig->status);
        $this->assertSame($new->id, $orig->superseded_by_id);
        $this->assertSame('Normal', $orig->data['impression']);
        $this->assertSame($hash, $orig->content_hash);
        $this->assertFalse($orig->isTampered());
        $this->assertSame('Corrected', $new->data['impression']);
        $this->assertSame($orig->id, $new->amends_record_id);
        $this->assertTrue($new->isSigned());
        $this->expectException(\LogicException::class);
        $this->service()->amend($orig->fresh(), $this->doctor, $this->gynData(), 'Second amendment of old version');
    }

    public function test_amendment_requires_reason(): void
    {
        $orig = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), null, null, true);
        $this->expectException(\InvalidArgumentException::class);
        $this->service()->amend($orig, $this->doctor, $this->gynData(), ' ');
    }

    public function test_draft_only_signable_by_attending_doctor(): void
    {
        $r = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData());
        $this->assertSame('draft', $r->status);
        $intruder = $this->makeUser('doc3', true, ['obgyn']);
        $this->expectException(AuthorizationException::class);
        $this->service()->sign($r, $intruder);
    }

    public function test_tampering_is_detected(): void
    {
        $r = $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', $this->gynData(), null, null, true);
        DB::connection('tenant')->table('specialty_records')->where('id', $r->id)->update(['data' => json_encode(['impression' => 'silently changed'] + $this->gynData())]);
        $this->assertTrue($r->fresh()->isTampered());
    }

    public function test_future_record_date_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service()->save($this->doctor, $this->patient, 'obgyn', 'gyn_us', ['scan_date' => now()->addDays(3)->toDateString()] + $this->gynData());
    }
}
