<?php

namespace Tests\Feature\Patients;

use App\Http\Controllers\Tenant\PatientIntakeController;
use App\Livewire\Tenant\Patients\PatientForm;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientIntakeToken;
use App\Models\Tenant\User;
use App\Services\PatientNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PatientCreationTest extends TestCase
{
    private User $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'Reception', 'slug' => 'tenant.receptionist', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['patients.view', 'patients.create', 'patients.edit'] as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'patients']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $this->receptionist = User::on('tenant')->forceCreate(['username' => 'rec', 'name' => 'Rec', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $this->receptionist->id, 'role_id' => $role]);
    }

    private function token(string $type = 'registration', ?int $patientId = null, ?string $pin = null): string
    {
        $t = Str::random(40);
        PatientIntakeToken::on('tenant')->create(['type' => $type, 'patient_id' => $patientId, 'pin' => $pin, 'token' => $t,
            'expires_at' => now()->addHour(), 'created_by' => $this->receptionist->id]);
        return $t;
    }

    public function test_reception_can_register_a_patient_from_the_form(): void
    {
        Livewire::actingAs($this->receptionist, 'tenant')->test(PatientForm::class)
            ->set('firstName', 'Asha')->set('lastName', 'Persad')->set('gender', 'F')->set('dateOfBirth', '1990-04-02')
            ->set('phonePrimary', '868-555-0101')->set('idNumber', '19900402001')
            ->set('familyHistories', [['id' => null, 'relationship' => 'mother', 'condition' => 'Diabetes', 'notes' => '']])
            ->call('checkDuplicates')
            ->assertHasNoErrors()
            ->assertRedirect();

        $p = Patient::on('tenant')->where('first_name', 'Asha')->firstOrFail();
        $this->assertSame('F', $p->gender);
        $this->assertSame($this->receptionist->id, (int) $p->registered_by);
        $this->assertSame(1, DB::connection('tenant')->table('patient_family_histories')->where('patient_id', $p->id)->count());
        $this->assertSame(1, DB::connection('tenant')->table('audit_logs')->where('action', 'patient.registered')->where('resource_id', $p->id)->count());
    }

    public function test_editing_a_patient_saves(): void
    {
        $p = Patient::on('tenant')->create(['patient_number' => 'PT-000099', 'first_name' => 'Old', 'last_name' => 'Name']);
        Livewire::actingAs($this->receptionist, 'tenant')->test(PatientForm::class, ['id' => $p->id])
            ->set('firstName', 'New')->set('idNumber', '19800101009')->call('checkDuplicates')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('New', $p->fresh()->first_name);
    }

    public function test_patient_self_registration_with_gender_and_emergency_contact(): void
    {
        $t = $this->token();
        $req = Request::create("/register/$t", 'POST', [
            'first_name' => 'Kiran', 'last_name' => 'Maharaj', 'gender' => 'M', 'date_of_birth' => '1985-01-01', 'id_type' => 'national_id', 'id_number' => '19850101001',
            'phone_primary' => '868-555-0199', 'emergency_name' => 'Devi Maharaj', 'emergency_phone' => '868-555-0100', 'emergency_relation' => 'Wife',
        ]);
        $res = app(PatientIntakeController::class)->submitRegistration($req, $t);
        $this->assertSame('patient-registration-done', $res->name());

        $p = Patient::on('tenant')->where('first_name', 'Kiran')->firstOrFail();
        $this->assertSame('M', $p->gender);
        $c = $p->contacts()->first();
        $this->assertSame('Devi Maharaj', $c->name);
        $this->assertTrue($c->is_emergency_contact);
        $this->assertSame($p->id, (int) PatientIntakeToken::on('tenant')->where('token', $t)->value('patient_id'));

        // The same link cannot create a second patient.
        $again = app(PatientIntakeController::class)->submitRegistration($req, $t);
        $this->assertSame('patient-registration-expired', $again->name());
        $this->assertSame(1, Patient::on('tenant')->count());
    }

    public function test_patient_intake_update_with_emergency_contact(): void
    {
        $p = Patient::on('tenant')->create(['patient_number' => 'PT-000050', 'first_name' => 'A', 'last_name' => 'B']);
        $t = $this->token('intake', $p->id, '1234');
        $req = Request::create("/intake/$t", 'POST', ['pin' => '1234', 'first_name' => 'Anil', 'last_name' => 'Bissoon', 'gender' => 'M',
            'emergency_name' => 'Sita', 'emergency_relation' => 'Sister']);
        $res = app(PatientIntakeController::class)->submit($req, $t);
        $this->assertSame('patient-intake-done', $res->name());
        $p = $p->fresh();
        $this->assertSame('Anil', $p->first_name);
        $this->assertSame('M', $p->gender);
        $this->assertSame('Sita', $p->contacts()->first()->name);
    }

    public function test_patient_numbers_skip_numbers_already_in_use(): void
    {
        DB::connection('tenant')->table('patient_number_sequences')->insert(['prefix' => 'PT', 'last_number' => 0, 'pad_length' => 6, 'created_at' => now(), 'updated_at' => now()]);
        Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Imported', 'last_name' => 'One']);
        Patient::on('tenant')->create(['patient_number' => 'PT-000002', 'first_name' => 'Imported', 'last_name' => 'Two']);
        $this->assertSame('PT-000003', app(PatientNumberService::class)->generate());
        $this->assertSame('PT-000004', app(PatientNumberService::class)->generate());
    }
}
