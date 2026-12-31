<?php

namespace Tests\Feature\Labs;

use App\Labs\LabException;
use App\Labs\LabWorkflow;
use App\Livewire\Tenant\Labs\LabCatalogueSettings;
use App\Livewire\Tenant\Labs\LabCentre;
use App\Livewire\Tenant\Labs\OrderLabs;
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

class LabWorkflowTest extends TestCase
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
        $this->doctor = $this->user(['lab.orders.create', 'lab.specimens.collect', 'encounters.edit', 'lab.results.acknowledge']);
        $this->nurse = $this->user(['lab.orders.create', 'lab.specimens.collect', 'nursing.assess']);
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

    public function test_the_trinidad_test_list_is_loaded_with_a_price_list_item_for_each_and_no_prices(): void
    {
        $this->assertGreaterThanOrEqual(100, LabTest::on('tenant')->count());
        $this->assertSame(15, LabPanel::on('tenant')->count());
        $this->assertSame(0, LabTest::on('tenant')->whereNull('service_id')->count());
        $this->assertSame(0, (int) DB::connection('tenant')->table('services')->where('kind', 'lab')->sum('price'), 'no prices to start with');
        $this->assertEqualsCanonicalizing(['CBG', 'UDIP', 'UPREG'], LabTest::on('tenant')->where('performed_by', 'in_house')->pluck('code')->all());
        $this->assertSame(['CHOL', 'HDL', 'LDL', 'TRIG'], LabPanel::on('tenant')->where('code', 'P-LIPID')->sole()->tests->pluck('code')->all());
        foreach (['DENGNS1', 'LEPTO', 'HBA1C', 'SICKLE', 'PSA'] as $c) $this->assertTrue(LabTest::on('tenant')->where('code', $c)->exists(), $c);

        \App\Labs\LabCatalogueInstaller::install(); // running again adds nothing
        $this->assertSame(15, LabPanel::on('tenant')->count());
    }

    public function test_ordering_charges_nothing_and_collecting_charges_the_visit_at_the_set_price(): void
    {
        $this->test('FBC')->service->update(['price' => 15000]);
        $lipid = LabPanel::on('tenant')->where('code', 'P-LIPID')->sole();
        $order = $this->labs()->order($this->doctor, $this->patient, [$this->test('FBC')->id], [$lipid->id], $this->visit, null, 'routine', 'Annual check');

        $this->assertTrue($order->fasting, 'lipid panel needs fasting');
        $this->assertSame('to_collect', LabWorkflow::stage($order));
        $this->assertSame(0, DB::connection('tenant')->table('encounter_charges')->count(), 'nothing charged at ordering');

        $order = $this->labs()->collect($this->nurse, $order);
        $charges = DB::connection('tenant')->table('encounter_charges')->where('encounter_id', $this->visit)->orderBy('id')->get();
        $this->assertSame(['Lipid profile', 'Full blood count (CBC)'], $charges->pluck('notes')->all());
        $this->assertSame([0, 15000], $charges->pluck('unit_price')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(['lab', 'lab'], $charges->pluck('source')->all());
        $this->assertSame(2, $order->items()->whereNotNull('charge_id')->count());
        $this->assertSame('to_send', LabWorkflow::stage($order->fresh('items')));

        $this->expectException(LabException::class);
        $this->labs()->collect($this->nurse, $order->fresh());
    }

    public function test_in_house_tests_stay_in_house_and_outside_lab_tests_are_sent(): void
    {
        $inHouse = $this->labs()->order($this->nurse, $this->patient, [$this->test('CBG')->id], [], $this->visit);
        $this->labs()->collect($this->nurse, $inHouse);
        $this->assertSame('in_house', LabWorkflow::stage($inHouse->fresh('items')));
        try {
            $this->labs()->send($this->nurse, $inHouse->fresh('items'), null);
            $this->fail('in-house only order should not be sent');
        } catch (LabException) {}

        $lab = LabPartner::on('tenant')->create(['name' => 'Partner Lab', 'is_active' => true]);
        $out = $this->labs()->order($this->doctor, $this->patient, [$this->test('DENGNS1')->id], [], $this->visit);
        $this->labs()->collect($this->nurse, $out);
        $sent = $this->labs()->send($this->nurse, $out->fresh('items'), $lab->id);
        $this->assertSame(['at_lab', $lab->id], [LabWorkflow::stage($sent->load('items')), $sent->partner_id]);
    }

    public function test_scheduled_orders_wait_and_without_a_visit_go_on_a_lab_bill(): void
    {
        DB::connection('tenant')->table('encounters')->where('id', $this->visit)->update(['status' => 'completed', 'encounter_date' => today()->subDay()]);
        $order = $this->labs()->order($this->doctor, $this->patient, [$this->test('FBS')->id], [], null, today()->addDay()->toDateString(), 'routine', null, 'Fast from 10 pm');
        $this->assertSame('scheduled', LabWorkflow::stage($order));
        $this->assertTrue($order->fasting);
        try {
            $this->labs()->order($this->doctor, $this->patient, [$this->test('FBS')->id], [], null, today()->subDay()->toDateString());
            $this->fail('past date');
        } catch (LabException $e) {
            $this->assertStringContainsString('past', $e->getMessage());
        }

        $this->travel(1)->days();
        $order = $this->labs()->collect($this->nurse, $order->fresh());
        $this->assertNotNull($order->invoice_id, 'no visit today: a lab bill for reception');
        $inv = \App\Models\Tenant\Invoice::on('tenant')->with('items')->find($order->invoice_id);
        $this->assertSame(['draft', ['Fasting blood glucose']], [$inv->status, $inv->items->pluck('description')->all()]);
    }

    public function test_cancel_only_before_collection_and_permissions(): void
    {
        $order = $this->labs()->order($this->doctor, $this->patient, [$this->test('TSH')->id], [], $this->visit);
        try {
            $this->labs()->cancel($this->doctor, $order, '');
            $this->fail('reason required');
        } catch (LabException) {}
        $this->assertSame('cancelled', $this->labs()->cancel($this->doctor, $order, 'Done elsewhere')->status);

        $other = $this->labs()->order($this->doctor, $this->patient, [$this->test('TSH')->id], [], $this->visit);
        $this->labs()->collect($this->doctor, $other);
        try {
            $this->labs()->cancel($this->doctor, $other->fresh(), 'Changed mind');
            $this->fail('cannot cancel after collection');
        } catch (LabException $e) {
            $this->assertStringContainsString('checkout', $e->getMessage());
        }

        $reception = $this->user(['queue.view', 'billing.create']);
        $this->expectException(LabException::class);
        $this->labs()->order($reception, $this->patient, [$this->test('TSH')->id]);
    }

    public function test_the_screens_order_collect_and_set_prices(): void
    {
        Livewire::actingAs($this->nurse, 'tenant')->test(OrderLabs::class, ['patientId' => $this->patient->id, 'encounterId' => $this->visit])
            ->set('search', 'dengue')->assertSee('Dengue NS1 antigen')->assertSee('price not set')
            ->call('toggleTest', $this->test('DENGNS1')->id)->call('togglePanel', LabPanel::on('tenant')->where('code', 'P-FEVER')->value('id'))
            ->call('place')->assertSet('error', '')->assertSee('Specimen taken now')
            ->call('collectNow')->assertSee('specimen collected and charged to the visit');
        $this->assertSame('specimen_collected', LabOrder::on('tenant')->sole()->status);

        Livewire::actingAs($this->nurse, 'tenant')->test(LabCentre::class)->call('$set', 'stage', 'to_send')
            ->assertSee('Ravi Singh')->assertSee('Send to lab');

        Livewire::actingAs($this->admin, 'tenant')->test(LabCatalogueSettings::class)
            ->set('prices.test-' . $this->test('HBA1C')->id, '180')->call('savePrice', 'test', $this->test('HBA1C')->id)->assertSee('TT$180.00')
            ->call('setField', 'test', $this->test('HBA1C')->id, 'performed_by', 'in_house');
        $this->assertSame([18000, 'in_house'], [(int) $this->test('HBA1C')->service->price, $this->test('HBA1C')->performed_by]);

        Livewire::actingAs($this->nurse, 'tenant')->test(LabCatalogueSettings::class)->assertForbidden();
        Livewire::actingAs($this->user(['queue.view']), 'tenant')->test(LabCentre::class)->assertForbidden();
    }
}
