<?php

namespace Tests\Feature\DataImport;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\MigrationService;
use App\Livewire\Tenant\DataImport\DataImportCentre;
use App\Livewire\Tenant\DataImport\DataMigrationShow;
use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataImportProfile;
use App\Models\Tenant\DataMigration;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DataMigrationTest extends TestCase
{
    private User $admin;
    private int $branch;
    private array $tmp = [];

    private const PATIENTS = "Chart No,Surname,First Name,DOB,Sex,National ID\n"
        . "C-1,Persad,Rohan,14/02/1979,M,19790214031\n"
        . "C-2,Khan,Zara,03/07/1985,F,19850703022\n"
        . "C-3,Ali,,01/01/1990,M,\n";

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->branch = DB::connection('tenant')->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = $this->user(['data.import', 'patients.create', 'patients.medical_history', 'inventory.manage', 'purchasing.create', 'services.manage', 'insurance.manage']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) @unlink($f);
        parent::tearDown();
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff ' . uniqid(), 'password' => 'x', 'is_active' => true, 'branch_id' => $this->branch]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function csv(string $content): string
    {
        $f = tempnam(sys_get_temp_dir(), 'mig') . '.csv';
        file_put_contents($f, $content);
        return $this->tmp[] = $f;
    }

    private function svc(): MigrationService
    {
        return app(MigrationService::class);
    }

    private function engine(): ImportEngine
    {
        return app(ImportEngine::class);
    }

    private function migration(array $types = ['allergies', 'patients', 'insurance_providers']): DataMigration
    {
        return $this->svc()->create($this->admin, '', 'Old Clinic System', $types);
    }

    /** Run a file all the way through inside the migration, accepting the suggested mapping (optionally adjusted). */
    private function runFile(DataMigration $m, string $type, string $content, array $mapping = []): DataImport
    {
        $imp = $this->engine()->start($this->admin, $type, $this->csv($content), "{$type}.csv", null, $m);
        $imp = $this->engine()->configure($imp, $this->admin, array_merge($imp->mapping, $mapping), ['source_name' => 'Someone Else']);
        while ($imp->status === 'checking') $imp = $this->engine()->step($imp, $this->admin);
        $imp = $this->engine()->beginImport($imp, $this->admin);
        while ($imp->status === 'importing') $imp = $this->engine()->step($imp, $this->admin);
        return $imp;
    }

    public function test_steps_are_kept_in_dependency_order_and_name_defaults(): void
    {
        $m = $this->migration();
        $this->assertSame(['insurance_providers', 'patients', 'allergies'], $m->stepTypes());
        $this->assertSame('Move from Old Clinic System', $m->name);
        $this->expectException(ImportException::class);
        $this->svc()->create($this->admin, 'x', 'Old', []);
    }

    public function test_files_belong_to_the_migration_and_its_source(): void
    {
        $m = $this->migration();
        $imp = $this->runFile($m, 'patients', self::PATIENTS);
        $this->assertSame($m->id, $imp->migration_id);
        $this->assertSame('Old Clinic System', $imp->source_name, 'the migration source wins over what was typed on the mapping screen');
        $this->assertSame(2, $imp->count('imported'));

        $this->expectException(ImportException::class);
        $this->engine()->start($this->admin, 'suppliers', $this->csv("name\nAcme\n"), 's.csv', null, $m);
    }

    public function test_confirmed_column_matches_are_reused_for_the_next_file_from_that_system(): void
    {
        $m = $this->migration();
        // "Patient Key" is not something automatic matching knows; the user picks it by hand once.
        $file = "Patient Key,Surname,First Name,DOB\nK-1,Persad,Rohan,14/02/1979\n";
        $first = $this->engine()->start($this->admin, 'patients', $this->csv($file), 'p1.csv', null, $m);
        $this->assertNotSame('Patient Key', $first->mapping['legacy_id'] ?? null);
        $this->assertFalse((bool) $first->option('profile_used'));
        $this->engine()->configure($first, $this->admin, $first->mapping + ['legacy_id' => 'Patient Key'], []);

        $this->assertSame('Patient Key', DataImportProfile::where('type', 'patients')->first()->mapping['legacy_id']);
        $second = $this->engine()->start($this->admin, 'patients', $this->csv("Patient Key,Surname,First Name,DOB\nK-2,Khan,Zara,03/07/1985\n"), 'p2.csv', null, $m);
        $this->assertSame('Patient Key', $second->mapping['legacy_id']);
        $this->assertTrue((bool) $second->option('profile_used'));
    }

    public function test_reconciliation_accounts_for_every_row_and_completion_rules(): void
    {
        $m = $this->migration();
        $this->runFile($m, 'patients', self::PATIENTS);
        $recon = $this->svc()->reconciliation($m->fresh());
        $p = $recon['patients'];
        $this->assertSame('done_with_problems', $p['status']);
        $this->assertSame(3, $p['rows']);
        $this->assertSame(2, $p['imported']);
        $this->assertSame(1, $p['errors']);
        $this->assertSame(0, $p['unaccounted']);
        $this->assertSame('not_started', $recon['allergies']['status']);
        $this->assertSame([], $recon['allergies']['waiting_for'], 'patients are finished, so allergies can go');
        $this->assertSame(['Insurance companies'], $recon['patients']['waiting_for'], 'the insurance step comes before patients and is not finished');
        $this->assertSame(2, $this->svc()->totals($m, $recon)['patients_linked']);

        // Not finished: two steps not started.
        try {
            $this->svc()->complete($m->fresh(), $this->admin);
            $this->fail('should refuse');
        } catch (ImportException $e) {
            $this->assertStringContainsString('Allergies', $e->getMessage());
        }

        // An open import blocks both skipping that step and completing.
        $open = $this->engine()->start($this->admin, 'allergies', $this->csv("patient_number,allergen\nPT-000001,Dust\n"), 'a.csv', null, $m);
        try {
            $this->svc()->setSkipped($m->fresh(), $this->admin, 'allergies', true);
            $this->fail('should refuse');
        } catch (ImportException) {}
        $this->engine()->cancel($open, $this->admin);

        $this->svc()->setSkipped($m->fresh(), $this->admin, 'allergies', true);
        $this->svc()->setSkipped($m->fresh(), $this->admin, 'insurance_providers', true);
        $this->svc()->complete($m->fresh(), $this->admin);
        $this->assertSame('completed', $m->fresh()->status);

        $this->expectException(ImportException::class);
        $this->engine()->start($this->admin, 'patients', $this->csv(self::PATIENTS), 'late.csv', null, $m->fresh());
    }

    public function test_abandon_cancels_open_imports_and_keeps_imported_data(): void
    {
        $m = $this->migration(['patients', 'allergies']);
        $this->runFile($m, 'patients', self::PATIENTS);
        $open = $this->engine()->start($this->admin, 'allergies', $this->csv("patient_number,allergen\nPT-000001,Dust\n"), 'a.csv', null, $m);
        $this->svc()->abandon($m, $this->admin);
        $this->assertSame('abandoned', $m->fresh()->status);
        $this->assertSame('cancelled', $open->fresh()->status);
        $this->assertSame(2, DB::connection('tenant')->table('patients')->count());
    }

    public function test_screens_permissions_and_report(): void
    {
        $nurse = $this->user(['patients.view']);
        Livewire::actingAs($this->admin, 'tenant')->test(DataImportCentre::class)
            ->call('openMigrationForm')->assertSee('What is coming across?')
            ->set('migrationSource', 'Old Clinic System')->set('migrationTypes', ['patients', 'allergies'])
            ->call('startMigration');
        $m = DataMigration::firstOrFail();
        $this->assertSame(['patients', 'allergies'], $m->stepTypes());

        Livewire::actingAs($this->admin, 'tenant')->test(DataMigrationShow::class, ['id' => $m->id])
            ->assertSee('0 of 2')->assertSee('Do Patients first')
            ->call('skip', 'allergies')->assertSee('Not needed')
            ->call('complete')->assertSee('Import or mark as not needed: Patients');

        Livewire::actingAs($nurse, 'tenant')->test(DataMigrationShow::class, ['id' => $m->id])->assertForbidden();
        // A manager without the patient-history permission cannot add a step for it.
        $clerk = $this->user(['data.import', 'patients.create']);
        Livewire::actingAs($clerk, 'tenant')->test(DataMigrationShow::class, ['id' => $m->id])->set('addType', 'conditions')->call('addStep');
        $this->assertNotContains('conditions', $m->fresh()->stepTypes());

        $csv = $this->svc()->reportCsv($m->fresh(), $this->admin);
        $this->assertStringContainsString('Rows in files', $csv);
        $this->assertStringContainsString('Patients', $csv);
        $this->expectException(ImportException::class);
        $this->svc()->reportCsv($m, $nurse);
    }
}
