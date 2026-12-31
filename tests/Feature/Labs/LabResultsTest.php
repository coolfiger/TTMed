<?php

namespace Tests\Feature\Labs;

use App\Labs\LabException;
use App\Labs\LabWorkflow;
use App\Labs\LabResults;
use App\Livewire\Tenant\Labs\LabOrderShow;
use App\Livewire\Tenant\Labs\PatientLabResults;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\Platform\Tenant;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabPanel;
use App\Models\Tenant\LabPartner;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LabResultsTest extends TestCase
{
    private User $doctor;
    private User $nurse;
    private User $admin;
    private Patient $patient;
    private int $branch;
    private int $visit;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $t = new Tenant();
        $t->forceFill(['id' => 5, 'uuid' => 'uuid-lab', 'code' => 'shiva', 'name' => 'Shiva', 'status' => 'active']);
        app(TenantContext::class)->set($t);
        $db = DB::connection('tenant');
        $db->statement('PRAGMA foreign_keys = OFF');
        $this->branch = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->doctor = $this->user(['lab.orders.create', 'lab.specimens.collect', 'encounters.edit', 'lab.results.acknowledge', 'lab.results.enter', 'patients.view']);
        $this->nurse = $this->user(['lab.orders.create', 'lab.specimens.collect', 'nursing.assess', 'lab.results.enter']);
        $this->admin = $this->user(['lab.catalogue.manage', 'settings.manage']);
        $this->patient = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Singh', 'branch_id' => $this->branch, 'is_active' => true]);
        $this->visit = $db->table('encounters')->insertGetId(['patient_id' => $this->patient->id, 'branch_id' => $this->branch, 'status' => 'with_doctor',
            'encounter_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff ' . count($perms), 'password' => 'x', 'is_active' => true, 'branch_id' => $this->branch ?? null]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function test(string $code): LabTest
    {
        return LabTest::on('tenant')->where('code', $code)->sole();
    }

    private function labs(): LabWorkflow
    {
        return app(LabWorkflow::class);
    }

    private function results(): LabResults
    {
        return app(LabResults::class);
    }

    /** A collected order for FBS and a lipid profile. */
    private function collected(): LabOrder
    {
        $o = $this->labs()->order($this->doctor, $this->patient, [$this->test('FBS')->id], [LabPanel::on('tenant')->where('code', 'P-LIPID')->value('id')], $this->visit);
        return $this->labs()->collect($this->nurse, $o);
    }

    private function key(LabOrder $o, string $code): string
    {
        return $this->results()->rows($o)->first(fn ($r) => $r['test']?->code === $code)['key'];
    }

    public function test_values_are_flagged_against_ranges_and_critical_limits(): void
    {
        $this->assertSame('normal', LabResults::flag($this->test('FBS'), '5.0'));
        $this->assertSame('high', LabResults::flag($this->test('FBS'), '6.4'));
        $this->assertSame('critical_low', LabResults::flag($this->test('FBS'), '2.1'));
        $this->assertSame('critical_high', LabResults::flag($this->test('FBS'), '25'));
        $this->assertSame('low', LabResults::flag($this->test('HB'), '10.2'));
        $this->assertSame('abnormal', LabResults::flag($this->test('HIV'), 'Reactive'));
        $this->assertSame('normal', LabResults::flag($this->test('HIV'), 'Non-reactive'));
        $this->assertSame('abnormal', LabResults::flag($this->test('DENGNS1'), 'Positive'));
        $this->assertSame('normal', LabResults::flag($this->test('UCS'), 'No growth'));
    }

    public function test_panels_are_entered_as_their_tests_and_the_order_moves_to_review(): void
    {
        $o = $this->collected();
        $this->assertSame(5, $this->results()->rows($o)->count(), 'FBS plus four lipid tests');

        $this->results()->enter($this->nurse, $o, [$this->key($o, 'FBS') => ['value' => '2.1'], $this->key($o, 'CHOL') => ['value' => '6.1']], 'Partner Lab');
        $o->refresh();
        $this->assertSame('partial_results', $o->status);
        $fbs = $o->results()->where('test_code', 'FBS')->sole();
        $this->assertSame(['critical_low', true, 'mmol/L', '3.9–5.5', 'Partner Lab'], [$fbs->flag, $fbs->is_critical, $fbs->value_unit, $fbs->reference_range, $fbs->performing_lab]);
        $this->assertSame('high', $o->results()->where('test_code', 'CHOL')->value('flag'));
        $this->assertSame(['count' => 1, 'critical' => 1], LabResults::awaitingReview($this->doctor));

        $this->results()->enter($this->nurse, $o->fresh(), [$this->key($o, 'HDL') => ['value' => '1.2'], $this->key($o, 'LDL') => ['value' => '3.9'], $this->key($o, 'TRIG') => ['value' => '1.5']]);
        $this->assertSame('results_received', $o->fresh()->status);
    }

    public function test_corrections_before_review_and_amendments_with_a_reason_after(): void
    {
        $o = $this->collected();
        $k = $this->key($o, 'FBS');
        $this->results()->enter($this->nurse, $o, [$k => ['value' => '7.1']]);
        $this->results()->enter($this->nurse, $o->fresh(), [$k => ['value' => '7.4']]);
        $r = $o->results()->where('test_code', 'FBS')->sole();
        $this->assertSame(['7.4', null], [$r->value, $r->previous_value], 'a correction before review just updates');

        $this->results()->review($this->doctor, $o->fresh(), 'Repeat in 3 months');
        $this->assertSame('results_reviewed', $o->fresh()->status);
        try {
            $this->results()->enter($this->nurse, $o->fresh(), [$k => ['value' => '7.9']]);
            $this->fail('amendment needs a reason');
        } catch (LabException $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }
        $this->results()->enter($this->nurse, $o->fresh(), [$k => ['value' => '7.9']], null, 'Lab issued a corrected report');
        $r = $r->fresh();
        $this->assertSame(['7.9', '7.4 mmol/L', 'Lab issued a corrected report'], [$r->value, $r->previous_value, $r->amend_reason]);
        $this->assertSame('results_reviewed', $o->fresh()->status);
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'lab.result_amended')->exists());
    }

    public function test_only_doctors_review_and_results_wait_for_the_specimen(): void
    {
        $o = $this->labs()->order($this->doctor, $this->patient, [$this->test('TSH')->id], [], $this->visit);
        try {
            $this->results()->enter($this->nurse, $o, [$this->key($o, 'TSH') => ['value' => '2.0']]);
            $this->fail('no results before collection');
        } catch (LabException) {}
        $this->labs()->collect($this->nurse, $o);
        $this->results()->enter($this->nurse, $o->fresh(), [$this->key($o, 'TSH') => ['value' => '2.0']]);
        try {
            $this->results()->review($this->nurse, $o->fresh());
            $this->fail('nurse cannot review');
        } catch (LabException $e) {
            $this->assertStringContainsString('doctor', $e->getMessage());
        }
        $this->results()->review($this->doctor, $o->fresh());
        $this->assertSame($this->doctor->id, $o->fresh()->reviewed_by);
    }

    public function test_the_labs_report_can_be_attached_and_overdue_orders_are_spotted(): void
    {
        Storage::fake('local');
        $o = $this->collected();
        $a = $this->results()->attach($this->nurse, $o, UploadedFile::fake()->create('report.pdf', 120, 'application/pdf'));
        Storage::disk('local')->assertExists($a->storage_path);
        $this->assertStringStartsWith('tenants/shiva/lab-reports/', $a->storage_path);
        $this->assertSame('partial_results', $o->fresh()->status);
        $this->results()->markComplete($this->nurse, $o->fresh());
        $this->assertSame('results_received', $o->fresh()->status);
        try {
            $this->results()->attach($this->nurse, $o->fresh(), UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'));
            $this->fail('only pdf or images');
        } catch (LabException) {}

        $late = $this->collected();
        $late->update(['collected_at' => now()->subDays(4)]);
        $this->assertTrue(LabResults::isOverdue($late->fresh(['items.test', 'items.panel'])));
        $this->assertFalse(LabResults::isOverdue($o->fresh(['items.test', 'items.panel'])));
    }

    public function test_the_order_page_saves_results_and_the_patient_page_shows_trends(): void
    {
        $o = $this->collected();
        Livewire::actingAs($this->nurse, 'tenant')->test(LabOrderShow::class, ['id' => $o->id])
            ->set('values.' . $this->key($o, 'FBS') . '.value', '24')->call('saveResults')
            ->assertSee('Results saved.')->assertSee('Critical result')->assertDontSee('Mark as reviewed');
        Livewire::actingAs($this->doctor, 'tenant')->test(LabOrderShow::class, ['id' => $o->id])
            ->assertSee('Mark as reviewed')->set('reviewNote', 'Called patient')->call('review')->assertSee('Reviewed by');

        $earlier = $this->collected();
        $this->results()->enter($this->nurse, $earlier, [$this->key($earlier, 'FBS') => ['value' => '9.0']]);
        Livewire::actingAs($this->doctor, 'tenant')->test(PatientLabResults::class, ['id' => $this->patient->id])
            ->assertSee('Fasting blood glucose')->assertSee('2 results')->assertSee('<polyline', false);

        Livewire::actingAs($this->user(['queue.view']), 'tenant')->test(LabOrderShow::class, ['id' => $o->id])->assertForbidden();
    }
}
