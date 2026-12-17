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
            ->assertHasErrors(['idNumber'])->assertSee('no spaces, dashes or other symbols')
            ->set('idNumber', '19900402001')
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
        $c = $this->form()->set('firstName', 'asha')->set('lastName', 'PERSAD')->set('idNumber', '19911111001')->call('checkDuplicates')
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
            ['first_name' => 'Asha', 'last_name' => 'Persad', 'phone_primary' => '8685550101', 'id_type' => 'national_id', 'id_number' => '19911111001']), $t);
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

    public function test_photo_can_be_taken_while_registering(): void
    {
        Storage::fake('local');
        $this->form()->set('firstName', 'Maya')->set('lastName', 'Joseph')->set('idNumber', '19920303003')
            ->set('photoUpload', UploadedFile::fake()->image('webcam.jpg', 1280, 720))
            ->call('checkDuplicates')->assertHasNoErrors()->assertRedirect();
        $p = Patient::on('tenant')->where('last_name', 'Joseph')->first();
        $this->assertNotNull($p->photo_path);
        Storage::disk('local')->assertExists($p->photo_path);

        // Not a photo: refused before anything is saved.
        $this->form()->set('firstName', 'Bad')->set('lastName', 'File')->set('idNumber', '19920303004')
            ->set('photoUpload', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
            ->call('checkDuplicates')->assertHasErrors('photoUpload');
        $this->assertNull(Patient::on('tenant')->where('last_name', 'File')->first());
    }

    public function test_edit_page_shows_changes_and_removes_the_photo(): void
    {
        Storage::fake('local');
        $edit = fn () => Livewire::actingAs($this->rec, 'tenant')->test(PatientForm::class, ['id' => $this->asha->id]);
        $edit()->set('photoUpload', UploadedFile::fake()->image('a.jpg', 600, 600))->call('checkDuplicates')->assertHasNoErrors();
        $first = $this->asha->fresh()->photo_path;
        $this->assertNotNull($first);

        $edit()->assertSee('alt="Current photo"', false)
            ->set('photoUpload', UploadedFile::fake()->image('b.jpg', 600, 600))->call('checkDuplicates')->assertHasNoErrors();
        $second = $this->asha->fresh()->photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        $edit()->call('removePhotoUpload')->assertSee('The photo will be removed when you save')->call('checkDuplicates')->assertHasNoErrors();
        $this->assertNull($this->asha->fresh()->photo_path);
        Storage::disk('local')->assertMissing($second);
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

    public function test_drivers_permit_with_or_without_its_letter_is_the_same_permit(): void
    {
        $this->assertSame('DP:733149', PatientIdentity::key('drivers_permit', '733149F'));
        $this->assertSame('DP:733149', PatientIdentity::key('drivers_permit', '733149'));
        $this->assertSame('FDP:733149F', PatientIdentity::key('drivers_permit', '733149F', true)); // foreign permits kept as typed

        $this->form()->set('firstName', 'Kevin')->set('lastName', 'Ali')->set('idType', 'drivers_permit')->set('idNumber', '733149F')
            ->call('checkDuplicates')->assertHasNoErrors()->assertRedirect();
        $kevin = Patient::on('tenant')->where('last_name', 'Ali')->first();
        $this->assertSame('733149F', $kevin->id_number);                        // stored as entered

        $this->form()->set('idType', 'drivers_permit')->set('idNumber', '733149')
            ->assertHasErrors('idNumber')->assertSee('already exists for Kevin Ali');
        // The owner can still add the missing letter to their own file.
        $kevin->update(['id_number' => '733149']);
        $this->assertSame('DP:733149', $kevin->fresh()->id_key);
    }

    public function test_migration_rekeys_permits_and_flags_ones_that_now_match(): void
    {
        $db = DB::connection('tenant');
        foreach ([['PT-000020', '555123F', 'DP:555123F'], ['PT-000021', '555123', 'DP:555123'], ['PT-000022', '777000K', 'DP:777000K']] as [$n, $dp, $key]) {
            $db->table('patients')->insert(['patient_number' => $n, 'first_name' => 'B', 'last_name' => $n, 'id_type' => 'drivers_permit',
                'id_number' => $dp, 'id_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
        }
        (require base_path('database/migrations/tenant/2026_12_18_000001_rekey_drivers_permits.php'))->up();

        $keys = $db->table('patients')->whereIn('patient_number', ['PT-000020', 'PT-000021', 'PT-000022'])->orderBy('patient_number')->pluck('id_key')->all();
        $this->assertSame(['DP:555123', null, 'DP:777000'], $keys);           // older file keeps it; the newer one is flagged
        $this->assertSame('555123', $db->table('patients')->where('patient_number', 'PT-000021')->value('id_number')); // nothing deleted
        $logs = $db->table('audit_logs')->where('action', 'patient.duplicate_ids_found')->pluck('description')->implode(' ');
        $this->assertSame(1, substr_count($logs, 'PT-000021'));
    }

    private function err(?string $type, ?string $n, bool $foreign = false, ?string $dob = null): ?string
    {
        return PatientIdentity::formatError($type, $n, $foreign, $dob);
    }

    public function test_id_format_rules_by_type(): void
    {
        $this->assertNull($this->err('national_id', '19850101001'));
        $this->assertStringContainsString('11 digits (this one has 10)', $this->err('national_id', '1985010100'));
        $this->assertStringContainsString('digits only', $this->err('national_id', '1985010100A'));
        $this->assertStringContainsString('no spaces', $this->err('national_id', '19850101 001'));
        $this->assertStringContainsString('no spaces', $this->err('passport', 'TA-123456'));
        $this->assertNull($this->err('drivers_permit', '733149F'));
        $this->assertNull($this->err('drivers_permit', '733149f'));
        $this->assertNull($this->err('drivers_permit', '733149'));
        $this->assertStringContainsString('6 digits, sometimes with a letter at the end (this one has 5)', $this->err('drivers_permit', '73314F'));
        $this->assertNotNull($this->err('drivers_permit', '7331490'));
        $this->assertStringContainsString('at most one letter at the end', $this->err('drivers_permit', 'F733149'));
        $this->assertNotNull($this->err('drivers_permit', '733149FF'));
        $this->assertNull($this->err('passport', 'TA123456'));
        $this->assertNull($this->err('passport', 'T1234567'));
        $this->assertNotNull($this->err('passport', 'TA12345678'));
        $this->assertStringContainsString('tick Foreign resident', $this->err('passport', 'X1234567890'));
    }

    public function test_foreign_resident_overrides_length_and_has_its_own_number_space(): void
    {
        $this->assertNull($this->err('passport', 'X1234567890', true));          // 11 chars: too long for T&T, fine as foreign
        $this->assertNull($this->err('national_id', 'AB12', true));
        $this->assertNotNull($this->err('national_id', 'AB1', true));            // still has a minimum
        $this->assertStringContainsString('no spaces', $this->err('passport', 'X 123', true)); // never symbols

        $this->form()->set('firstName', 'Lena')->set('lastName', 'Fischer')->set('idType', 'passport')->set('idForeign', true)
            ->set('idNumber', 'C01X00T478')->call('checkDuplicates')->assertHasNoErrors()->assertRedirect();
        $p = Patient::on('tenant')->where('last_name', 'Fischer')->first();
        $this->assertTrue($p->id_foreign);
        $this->assertSame('FPP:C01X00T478', $p->id_key);
        $this->assertSame('Foreign passport', $p->id_label);
        $this->assertNull($p->national_id);

        // A T&T passport with the same characters is a different document, not a clash (but is flagged as a possible match).
        $this->assertNull(app(PatientIdentity::class)->owner('passport', 'C01X00T478'));
        $reasons = app(PatientIdentity::class)->possibleMatches(['first_name' => 'Q', 'last_name' => 'Z', 'id_type' => 'passport', 'id_number' => 'C01X00T478'])
            ->flatMap(fn ($h) => $h['reasons'])->all();
        $this->assertContains('Same ID number under another document type', $reasons);
    }

    public function test_id_is_required_for_adults_and_optional_for_children(): void
    {
        $this->assertStringContainsString('Enter an ID number', $this->err('national_id', ''));
        $this->assertStringContainsString('Enter an ID number', $this->err('national_id', '', false, now()->subYears(30)->toDateString()));
        $this->assertNull($this->err('national_id', '', false, now()->subYears(6)->toDateString()));

        $this->form()->set('firstName', 'Baby')->set('lastName', 'Ramdial')->set('dateOfBirth', now()->subYears(2)->toDateString())
            ->call('checkDuplicates')->assertHasNoErrors()->assertRedirect();
        $this->form()->set('firstName', 'Grown')->set('lastName', 'Up')->set('dateOfBirth', '1980-01-01')
            ->call('checkDuplicates')->assertHasErrors('idNumber')->assertNoRedirect();
    }

    public function test_settings_change_the_rules(): void
    {
        $settings = app(\App\Services\CentreSettingsService::class);
        $settings->set('patient_id.drivers_permit.min', '9', 'integer');
        $settings->set('patient_id.drivers_permit.max', '9', 'integer');
        $settings->set('patient_id.drivers_permit.chars', 'digits', 'string');
        $this->assertStringContainsString('9 digits', $this->err('drivers_permit', '1234567'));
        $this->assertStringContainsString('digits only', $this->err('drivers_permit', '12345678F'));
        $settings->set('patient_id.required', '0', 'boolean');
        $this->assertNull($this->err('national_id', ''));
        $settings->set('patient_id.required', '1', 'boolean');
        $settings->set('patient_id.optional_under', '0', 'integer');
        $this->assertNotNull($this->err('national_id', '', false, now()->subYears(3)->toDateString()));
    }

    public function test_settings_page_saves_and_rejects_impossible_ranges(): void
    {
        $admin = $this->user(['settings.manage']);
        Livewire::actingAs($admin, 'tenant')->test(\App\Livewire\Tenant\Settings\PatientIdSettings::class)
            ->set('rules.drivers_permit.min', 7)->set('rules.drivers_permit.max', 7)->set('rules.drivers_permit.chars', 'digits')->call('save')->assertHasNoErrors()
            ->set('rules.passport.chars', 'emoji')->call('save')->assertHasErrors('rules.passport.chars')->set('rules.passport.chars', 'any')
            ->set('rules.passport.min', 9)->set('rules.passport.max', 6)->call('save')->assertHasErrors('rules.passport.max');
        $this->assertSame(['min' => 7, 'max' => 7, 'chars' => 'digits'], PatientIdentity::rule('drivers_permit'));
        Livewire::actingAs($this->rec, 'tenant')->test(\App\Livewire\Tenant\Settings\PatientIdSettings::class)->assertForbidden();
    }

    public function test_patient_number_format_is_set_on_the_settings_page_and_only_affects_new_patients(): void
    {
        $admin = $this->user(['settings.manage']);
        $numbers = app(\App\Services\PatientNumberService::class);
        $this->assertSame('PT-000002', $numbers->generate(), 'default format, skipping the number Asha already has');

        Livewire::actingAs($admin, 'tenant')->test(\App\Livewire\Tenant\Settings\PatientIdSettings::class)
            ->assertSet('numberPrefix', 'PT')->assertSet('numberLength', 6)
            ->set('numberPrefix', 'sh-v')->call('saveNumbers')->assertHasErrors('numberPrefix')
            ->set('numberPrefix', 'shv')->set('numberLength', 3)->call('saveNumbers')->assertHasErrors('numberLength')
            ->set('numberLength', 5)->assertSee('SHV-00003')
            ->call('saveNumbers')->assertHasNoErrors()->assertSee('The next new patient gets SHV-00003');

        $this->assertSame('SHV-00003', $numbers->generate());
        $this->assertSame('PT-000001', $this->asha->fresh()->patient_number, 'existing patients keep their numbers');
        $this->assertSame('SHV', app(\App\Services\CentreSettingsService::class)->get('patient_number.prefix'));
        Livewire::actingAs($this->rec, 'tenant')->test(\App\Livewire\Tenant\Settings\PatientIdSettings::class)->assertForbidden();
    }

    public function test_self_registration_applies_the_same_rules(): void
    {
        $t = Str::random(40);
        PatientIntakeToken::on('tenant')->create(['type' => 'registration', 'token' => $t, 'expires_at' => now()->addHour(), 'created_by' => $this->rec->id]);
        app(PatientIntakeController::class)->submitRegistration(Request::create("/register/$t", 'POST',
            ['first_name' => 'Short', 'last_name' => 'Id', 'id_type' => 'national_id', 'id_number' => '123']), $t);
        $this->assertStringContainsString('11 digits', session('errors')->first('id_number'));
        app(PatientIntakeController::class)->submitRegistration(Request::create("/register/$t", 'POST',
            ['first_name' => 'Visiting', 'last_name' => 'Guest', 'id_type' => 'passport', 'id_number' => 'X1234567890', 'id_foreign' => '1']), $t);
        $this->assertTrue(Patient::on('tenant')->where('last_name', 'Guest')->first()->id_foreign);
    }
}
