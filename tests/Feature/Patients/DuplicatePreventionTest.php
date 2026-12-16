<?php

namespace Tests\Feature\Patients;

use App\Http\Controllers\Tenant\PatientIntakeController;
use App\Http\Controllers\Tenant\PatientPhotoController;
use App\Livewire\Tenant\Patients\PatientForm;
use App\Livewire\Tenant\Patients\PatientProfile;
use App\Livewire\Tenant\Reception\ReceptionDashboard;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientIntakeToken;
use App\Models\Tenant\User;
use App\Patients\PatientIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DuplicatePreventionTest extends TestCase
{
    private User $rec;
    private Patient $asha;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->rec = $this->user(['patients.view', 'patients.create', 'patients.edit', 'queue.view', 'queue.checkin']);
        $this->asha = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Asha', 'last_name' => 'Persad',
            'date_of_birth' => '1990-04-02', 'phone_primary' => '868-555-0101', 'email' => 'asha@example.tt',
            'id_type' => 'national_id', 'id_number' => '19900402001']);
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

    private function form() { return Livewire::actingAs($this->rec, 'tenant')->test(PatientForm::class); }

    public function test_id_key_is_normalised_and_legacy_columns_kept_in_step(): void
    {
        $this->assertSame('NID:19900402001', $this->asha->id_key);
        $this->assertSame('19900402001', $this->asha->national_id);
        $this->assertSame('NID:19900402001', PatientIdentity::key('national_id', ' 1990-0402 001 '));
        $this->assertNull(PatientIdentity::key('national_id', ' - '));

        // Older code paths (the importer) only fill national_id: the ID is still recorded and protected.
        $p = Patient::on('tenant')->create(['patient_number' => 'PT-000009', 'first_name' => 'Imp', 'last_name' => 'Orted', 'passport_number' => 'TA123']);
        $this->assertSame(['passport', 'TA123', 'PP:TA123'], [$p->id_type, $p->id_number, $p->id_key]);

        // Switching the document type clears the old column.
        $p->update(['id_type' => 'drivers_permit', 'id_number' => 'DP555']);
        $this->assertNull($p->fresh()->passport_number);
    }

    public function test_duplicate_id_is_blocked_with_the_owners_name_even_when_typed_differently(): void
    {
        $this->form()->set('idNumber', '1990 0402-001')
            ->assertHasErrors('idNumber')
            ->assertSee('already exists for Asha Persad (PT-000001)')
            ->set('firstName', 'Someone')->set('lastName', 'Else')->call('checkDuplicates')
            ->assertHasErrors('idNumber')->assertNoRedirect();
        $this->assertSame(1, Patient::on('tenant')->count());
    }

    public function test_database_rejects_a_duplicate_id_even_if_the_screen_is_bypassed(): void
    {
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        Patient::on('tenant')->create(['patient_number' => 'PT-000002', 'first_name' => 'X', 'last_name' => 'Y', 'id_type' => 'national_id', 'id_number' => '19900402-001']);
    }

    public function test_same_name_prompts_with_existing_id_and_phone_then_can_proceed(): void
    {
        $c = $this->form()->set('firstName', 'asha')->set('lastName', 'PERSAD')->call('checkDuplicates')
            ->assertSet('showDuplicateWarning', true)
            ->assertSee('already exists')->assertSee('19900402001')->assertSee('868-555-0101')->assertSee('Same name')
            ->assertNoRedirect();
        $this->assertSame(1, Patient::on('tenant')->count());
        $c->call('confirmAndSave')->assertRedirect();
        $this->assertSame(2, Patient::on('tenant')->count());
    }

    public function test_other_signals_are_caught(): void
    {
        $id = app(PatientIdentity::class);
        $reasons = fn (array $in) => $id->possibleMatches($in)->flatMap(fn ($h) => $h['reasons'])->all();

        $this->assertContains('Same phone number', $reasons(['first_name' => 'Zed', 'last_name' => 'Ali', 'phone_primary' => '(868) 5550101']));
        $this->assertContains('Same email', $reasons(['first_name' => 'Zed', 'last_name' => 'Ali', 'email' => 'ASHA@example.tt']));
        $this->assertContains('Same surname and date of birth', $reasons(['first_name' => 'A', 'last_name' => 'Persad', 'date_of_birth' => '1990-04-02']));
        $this->assertContains('Similar name', $reasons(['first_name' => 'Ashanti', 'last_name' => 'Persad']));
        $this->assertContains('Same ID number under another document type', $reasons(['first_name' => 'Q', 'last_name' => 'R', 'id_type' => 'passport', 'id_number' => '19900402001']));
        $this->assertSame([], $reasons(['first_name' => 'Ashanti', 'last_name' => 'Persad', 'date_of_birth' => '2001-01-01']));
        $this->assertSame([], $reasons(['first_name' => 'Brand', 'last_name' => 'New', 'phone_primary' => '868-555-9999']));
    }

    public function test_editing_cannot_take_another_patients_id(): void
    {
        $kiran = Patient::on('tenant')->create(['patient_number' => 'PT-000003', 'first_name' => 'Kiran', 'last_name' => 'M']);
        Livewire::actingAs($this->rec, 'tenant')->test(PatientForm::class, ['id' => $kiran->id])
            ->set('idNumber', '19900402001')->call('checkDuplicates')->assertHasErrors('idNumber');
        Livewire::actingAs($this->rec, 'tenant')->test(PatientProfile::class, ['id' => $kiran->id])
            ->set('editIdNumber', '19900402001')->call('saveDemographics')->assertHasErrors('editIdNumber');
        $this->assertNull($kiran->fresh()->id_number);

        // Keeping your own ID, and changing gender from the profile, both save.
        Livewire::actingAs($this->rec, 'tenant')->test(PatientProfile::class, ['id' => $this->asha->id])
            ->set('editGender', 'F')->call('saveDemographics')->assertHasNoErrors();
        $this->assertSame('F', $this->asha->fresh()->gender);
    }

    public function test_self_registration_blocks_a_taken_id_without_revealing_who_has_it(): void
    {
        $t = Str::random(40);
        PatientIntakeToken::on('tenant')->create(['type' => 'registration', 'token' => $t, 'expires_at' => now()->addHour(), 'created_by' => $this->rec->id]);
        $res = app(PatientIntakeController::class)->submitRegistration(Request::create("/register/$t", 'POST',
            ['first_name' => 'Fake', 'last_name' => 'Person', 'id_type' => 'national_id', 'id_number' => '19900402001']), $t);
        $msg = session('errors')?->first('id_number') ?? '';
        $this->assertStringContainsString('already registered', $msg);
        $this->assertStringNotContainsString('Asha', $msg);
        $this->assertSame(302, $res->getStatusCode());
        $this->assertSame(1, Patient::on('tenant')->count());
    }

    public function test_reception_is_warned_when_a_self_registered_patient_may_already_exist(): void
    {
        $t = Str::random(40);
        PatientIntakeToken::on('tenant')->create(['type' => 'registration', 'token' => $t, 'expires_at' => now()->addHour(), 'created_by' => $this->rec->id]);
        app(PatientIntakeController::class)->submitRegistration(Request::create("/register/$t", 'POST',
            ['first_name' => 'Asha', 'last_name' => 'Persad', 'phone_primary' => '8685550101']), $t);
        $this->assertSame(2, Patient::on('tenant')->count());

        Livewire::actingAs($this->rec, 'tenant')->test(ReceptionDashboard::class)
            ->set('showRegisterPanel', true)->set('regToken', $t)->call('checkRegComplete')
            ->assertSet('regStatus', 'complete')
            ->assertSee('this may be an existing patient')->assertSee('PT-000001');
    }

    public function test_photo_is_stored_privately_served_to_staff_only_and_removable(): void
    {
        Storage::fake('local');
        Livewire::actingAs($this->rec, 'tenant')->test(PatientProfile::class, ['id' => $this->asha->id])
            ->set('photoUpload', UploadedFile::fake()->image('face.png', 900, 600))
            ->call('savePhoto')->assertHasNoErrors();

        $p = $this->asha->fresh();
        $this->assertNotNull($p->photo_path);
        $this->assertStringNotContainsString('public/', $p->photo_path);
        Storage::disk('local')->assertExists($p->photo_path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($p->photo_path));
        $this->assertSame([512, 512], [$w, $h]);
        $this->assertSame(1, DB::connection('tenant')->table('audit_logs')->where('action', 'patient.photo_added')->count());

        $this->actingAs($this->rec, 'tenant');
        $res = app(PatientPhotoController::class)($p->id);
        $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));

        $noAccess = $this->user(['queue.view']);
        $this->actingAs($noAccess, 'tenant');
        try { app(PatientPhotoController::class)($p->id); $this->fail('Served without patients.view'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }

        Livewire::actingAs($this->rec, 'tenant')->test(PatientProfile::class, ['id' => $p->id])->call('removePhoto');
        Storage::disk('local')->assertMissing($p->photo_path);
        $this->assertNull($p->fresh()->photo_path);
    }

    public function test_photo_needs_edit_permission(): void
    {
        Storage::fake('local');
        $viewer = $this->user(['patients.view']);
        Livewire::actingAs($viewer, 'tenant')->test(PatientProfile::class, ['id' => $this->asha->id])
            ->set('photoUpload', UploadedFile::fake()->image('face.png'))
            ->call('savePhoto')->assertForbidden();
        $this->assertNull($this->asha->fresh()->photo_path);
    }

    public function test_migration_handles_centres_that_already_have_shared_ids(): void
    {
        $db = DB::connection('tenant');
        foreach ([['PT-000010', '1985-0101-001'], ['PT-000011', '19850101001'], ['PT-000012', null]] as [$n, $nid]) {
            $db->table('patients')->insert(['patient_number' => $n, 'first_name' => 'A', 'last_name' => $n, 'national_id' => $nid,
                'passport_number' => $nid ? null : 'X99', 'created_at' => now(), 'updated_at' => now()]);
        }
        (require base_path('database/migrations/tenant/2026_12_16_000001_merge_patient_id_and_add_photo.php'))->up();

        $rows = $db->table('patients')->whereIn('patient_number', ['PT-000010', 'PT-000011', 'PT-000012'])->orderBy('patient_number')->get();
        $this->assertSame('NID:19850101001', $rows[0]->id_key);       // oldest keeps the ID
        $this->assertNull($rows[1]->id_key);                          // the clash stays on file, flagged for review
        $this->assertSame('19850101001', $rows[1]->id_number);
        $this->assertSame(['passport', 'PP:X99'], [$rows[2]->id_type, $rows[2]->id_key]);
        $this->assertSame('NID:19900402001', $db->table('patients')->where('patient_number', 'PT-000001')->value('id_key'));
        $this->assertStringContainsString('PT-000011 shares ID', $db->table('audit_logs')->where('action', 'patient.duplicate_ids_found')->value('description'));

        // The flagged patient must fix the clash before their file can take that ID.
        $this->form()->set('idNumber', '19850101001')->assertHasErrors('idNumber');

        // Other details on the flagged patient still save.
        $flagged = Patient::on('tenant')->where('patient_number', 'PT-000011')->first();
        $flagged->update(['phone_primary' => '868-555-4444']);
        $this->assertNull($flagged->fresh()->id_key);
        Livewire::actingAs($this->rec, 'tenant')->test(PatientProfile::class, ['id' => $flagged->id])
            ->set('editPhone', '868-555-3333')->call('saveContact')->assertHasNoErrors();
    }
}
