<?php

namespace Tests\Feature\Patients;

use App\Clinical\Icd10Catalogue;
use App\Http\Controllers\Tenant\Icd10SearchController;
use App\Livewire\Tenant\Patients\MedicalBackground;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientCondition;
use App\Models\Tenant\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Icd10SearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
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

    private function codes(array $results): array
    {
        return array_column($results, 'code');
    }

    public function test_full_list_loads_and_search_finds_codes_by_code_or_words(): void
    {
        $n = Icd10Catalogue::import();
        $this->assertGreaterThan(70000, $n);
        $this->assertSame(1, DB::connection('tenant')->table('icd10_codes')->where('code', 'E11.9')->where('is_common', true)->count());
        $this->assertSame($n, Icd10Catalogue::import() ? $n : 0, 'import can run again');

        $this->assertSame('E11.9', Icd10Catalogue::search('E119')[0]['code']);       // no dot
        $this->assertSame('E11.9', Icd10Catalogue::search('e11')[0]['code']);        // common codes first
        $this->assertSame('I10', Icd10Catalogue::search('i10')[0]['code']);
        $this->assertSame('I10', Icd10Catalogue::search('htn')[0]['code']);          // abbreviation
        $this->assertSame('J45.909', Icd10Catalogue::search('asthma')[0]['code']);
        $this->assertContains('E11.9', $this->codes(Icd10Catalogue::search('type 2 diab')));
        $this->assertContains('A90', $this->codes(Icd10Catalogue::search('dengue')));
        $this->assertStringStartsWith('E', Icd10Catalogue::search('e')[0]['code']);   // one letter is enough
        $this->assertSame([], Icd10Catalogue::search('xyzzy'));
        $this->assertSame([], Icd10Catalogue::search('%'));                            // wildcards are literal
        $this->assertSame('Type 2 diabetes mellitus without complications', Icd10Catalogue::find('e11.9')->description);
        $this->assertNull(Icd10Catalogue::find('Q999X'));
    }

    public function test_endpoint_needs_patient_access(): void
    {
        DB::connection('tenant')->table('icd10_codes')->insert(['code' => 'I10', 'code_compact' => 'I10', 'description' => 'Essential (primary) hypertension', 'is_active' => true, 'is_common' => true]);
        $this->actingAs($this->user(['patients.view']), 'tenant');
        $res = app(Icd10SearchController::class)(Request::create('/icd10/search', 'GET', ['q' => 'I1']));
        $this->assertSame('I10', $res->getData(true)['results'][0]['code']);
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));

        $this->actingAs($this->user(['queue.view']), 'tenant');
        try { app(Icd10SearchController::class)(Request::create('/icd10/search', 'GET', ['q' => 'I1'])); $this->fail('Searched without access'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
    }

    public function test_conditions_only_accept_real_codes_and_store_them_tidied(): void
    {
        DB::connection('tenant')->table('icd10_codes')->insert(['code' => 'M10.9', 'code_compact' => 'M109', 'description' => 'Gout, unspecified', 'is_active' => true]);
        $pat = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'A', 'last_name' => 'B']);
        $c = Livewire::actingAs($this->user(['patients.view', 'patients.medical_history']), 'tenant')
            ->test(MedicalBackground::class, ['patientId' => $pat->id])->call('startAdding', 'condition');
        $c->set('condition.name', 'Gout')->set('condition.icd10', 'Q999X')->call('saveCondition')
            ->assertHasErrors('condition.icd10')->assertSee('is not an ICD-10 code');
        $this->assertSame(0, PatientCondition::count());
        $c->set('condition.icd10', 'm109')->call('saveCondition')->assertHasNoErrors()
            ->assertSee('ICD-10 M10.9: Gout, unspecified');
        $this->assertSame('M10.9', PatientCondition::first()->icd10_code);
    }
}
