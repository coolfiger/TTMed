<?php

namespace Tests\Feature\Labs;

use App\Labs\LabException;
use App\Livewire\Tenant\Labs\OrderLabs;
use App\Labs\LabWorkflow;
use App\Labs\LabResults;
use App\Labs\LabFeed;
use App\Labs\LabPrint;
use App\Labs\StandingOrders;
use App\Models\Tenant\LabPartner;
use App\Models\Tenant\LabStandingOrder;
use App\Http\Controllers\Tenant\LabPartnerFeedController;
use Illuminate\Http\Request;
use App\Livewire\Tenant\Labs\LabOrderShow;
use App\Livewire\Tenant\Labs\PatientLabResults;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\Platform\Tenant;
use App\Models\Tenant\LabOrder;
use App\Models\Tenant\LabPanel;
use App\Models\Tenant\LabTest;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LabStage3Test extends TestCase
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

    private function partner(string $name = 'Partner Lab'): LabPartner
    {
        return LabPartner::on('tenant')->create(['name' => $name, 'is_active' => true, 'feed_enabled' => true, 'feed_format' => 'hl7_v2', 'feed_secret' => 'sekret-' . $name]);
    }

    private function sent(LabPartner $p): LabOrder
    {
        $o = $this->collected();
        return $this->labs()->send($this->nurse, $o, $p->id);
    }

    private function hl7(string $orderNumber, array $obx): string
    {
        $m = "MSH|^~\\&|LIS|LAB|TTMED|TTMED|20261231120000||ORU^R01|MSG1|P|2.5\rPID|1||X\rOBR|1|{$orderNumber}|LIS-1|LIPID^Lipid^L\r";
        foreach ($obx as $i => [$code, $value, $unit, $flag]) $m .= 'OBX|' . ($i + 1) . "|NM|{$code}^{$code}^L||{$value}|{$unit}||{$flag}|||F\r";
        return $m;
    }

    private function deliver(LabPartner $p, string $body, ?string $sig = null)
    {
        $req = Request::create('/api/lab/partners/' . $p->id . '/results', 'POST', [], [], [], [], $body);
        $req->headers->set('X-TTMed-Signature', $sig ?? hash_hmac('sha256', $body, $p->feed_secret));
        return app(LabPartnerFeedController::class)($req, $p->id, app(LabFeed::class));
    }

    public function test_a_labs_signed_feed_fills_in_results_and_flags_them(): void
    {
        $p = $this->partner();
        $o = $this->sent($p);
        $body = $this->hl7($o->order_number, [['CHOL', '6.4', 'mmol/L', ''], ['FBS', '1.9', 'mmol/L', ''], ['HDL', '1.3', 'mmol/L', 'N']]);

        $this->assertSame(401, $this->deliver($p, $body, 'bad')->getStatusCode(), 'a wrong signature is refused');
        $res = $this->deliver($p, $body);
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame(3, $res->getData(true)['results']);
        $o->refresh();
        $this->assertSame('partial_results', $o->status, 'LDL and triglycerides are still to come');
        $this->assertSame('high', $o->results()->where('test_code', 'CHOL')->value('flag'), 'our range flags it when the lab did not');
        $fbs = $o->results()->where('test_code', 'FBS')->sole();
        $this->assertSame(['critical_low', true, 'Partner Lab', 'hl7_v2'], [$fbs->flag, $fbs->is_critical, $fbs->performing_lab, $fbs->source]);
        $this->assertSame(1, LabResults::awaitingReview($this->doctor)['critical']);
        $this->assertNotNull($p->fresh()->last_received_at);

        $this->deliver($p, $this->hl7($o->order_number, [['LDL', '3.0', 'mmol/L', 'H'], ['TRIG', '1.2', 'mmol/L', '']]));
        $this->assertSame('results_received', $o->fresh()->status);

        $this->results()->review($this->doctor, $o->fresh());
        $this->deliver($p, $this->hl7($o->order_number, [['CHOL', '5.9', 'mmol/L', 'H']]));
        $chol = $o->results()->where('test_code', 'CHOL')->sole();
        $this->assertSame(['5.9', '6.4 mmol/L'], [$chol->value, $chol->previous_value], 'a corrected result after review keeps the earlier value');
        $this->assertStringContainsString('Partner Lab', $chol->amend_reason);
    }

    public function test_a_lab_cannot_post_into_another_labs_order_and_unmatched_messages_wait_for_staff(): void
    {
        $a = $this->partner('Lab A');
        $b = $this->partner('Lab B');
        $o = $this->sent($a);
        $res = $this->deliver($b, $this->hl7($o->order_number, [['CHOL', '6.4', 'mmol/L', '']]));
        $this->assertSame(422, $res->getStatusCode());
        $this->assertSame(0, $o->results()->count());

        $this->assertSame(401, $this->deliver($b, 'x', hash_hmac('sha256', 'x', $a->feed_secret))->getStatusCode(), "Lab A's secret doesn't work for Lab B");
        $b->update(['feed_enabled' => false]);
        $this->assertSame(401, $this->deliver($b->fresh(), 'x', hash_hmac('sha256', 'x', 'sekret-Lab B'))->getStatusCode(), 'a switched-off feed is refused');

        $res = $this->deliver($a, $this->hl7('THEIR-REF-77', [['CHOL', '6.4', 'mmol/L', '']]));
        $this->assertSame(202, $res->getStatusCode());
        $msg = DB::connection('tenant')->table('lab_inbound_messages')->where('status', 'unmatched')->sole();
        Livewire::actingAs($this->admin, 'tenant')->test(\App\Livewire\Tenant\Labs\LabCatalogueSettings::class)->set('tab', 'partners')
            ->assertSee('THEIR-REF-77')->set("matchOrder.{$msg->id}", $o->order_number)->call('matchMessage', $msg->id)->assertSee('1 results added');
        $this->assertSame('6.4', $o->results()->where('test_code', 'CHOL')->value('value'));
    }

    public function test_feed_secret_is_shown_once_and_stored_encrypted(): void
    {
        $p = LabPartner::on('tenant')->create(['name' => 'New Lab', 'is_active' => true]);
        $c = Livewire::actingAs($this->admin, 'tenant')->test(\App\Livewire\Tenant\Labs\LabCatalogueSettings::class)->set('tab', 'partners')
            ->call('setFeed', $p->id, true, 'fhir_r4');
        $secret = $c->get('newSecret');
        $this->assertSame(48, strlen($secret));
        $this->assertSame($secret, $p->fresh()->feed_secret);
        $this->assertNotSame($secret, DB::connection('tenant')->table('lab_partners')->where('id', $p->id)->value('feed_secret'));
        $this->assertSame('fhir_r4', $p->fresh()->feed_format);
        $this->assertArrayNotHasKey('feed_secret', $p->fresh()->toArray());
    }

    public function test_request_form_and_labels_print_with_a_barcode_per_container(): void
    {
        $o = $this->collected();
        $c = LabPrint::containers($o);
        $this->assertSame(['Plain / SST (red/gold)', 'Fluoride (grey)'], $c->pluck('container')->all());
        $this->assertSame(['CHOL', 'HDL', 'LDL', 'TRIG'], $c->first()['codes']);
        $this->assertStringContainsString('data:image/svg+xml;base64,', LabPrint::barcode($o->order_number));

        $this->actingAs($this->nurse, 'tenant');
        $ctrl = app(\App\Http\Controllers\Tenant\LabPrintController::class);
        $form = $ctrl->form($o->id, app(\App\Services\AuditService::class));
        $this->assertStringStartsWith('%PDF', $form->getContent());
        $labels = $ctrl->labels($o->id, app(\App\Services\AuditService::class), app(\App\Services\CentreSettingsService::class));
        $this->assertStringStartsWith('%PDF', $labels->getContent());
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $labels->getContent()), 'one label per container');

        $this->actingAs($this->user(['queue.view']), 'tenant');
        try {
            $ctrl->form($o->id, app(\App\Services\AuditService::class));
            $this->fail('no lab permission, no form');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_standing_orders_create_the_next_order_ahead_of_time_and_stop_when_done(): void
    {
        $hba1c = $this->test('HBA1C')->id;
        $s = app(StandingOrders::class)->create($this->doctor, $this->patient, [$hba1c], [], 3, 'month', today()->addDays(10), 2, 'Diabetes review');
        $this->assertSame(1, app(StandingOrders::class)->generate());
        $this->assertSame(0, app(StandingOrders::class)->generate(), 'no second order while one is waiting');
        $first = LabOrder::on('tenant')->where('standing_order_id', $s->id)->sole();
        $this->assertSame(['pending', today()->addDays(10)->toDateString(), $this->doctor->id], [$first->status, $first->scheduled_for->toDateString(), $first->ordered_by]);
        $s->refresh();
        $this->assertSame([today()->addDays(10)->addMonthsNoOverflow(3)->toDateString(), 1, 'active'], [$s->next_due->toDateString(), $s->remaining, $s->status]);
        $this->assertSame(0, DB::connection('tenant')->table('encounter_charges')->count(), 'nothing charged until the specimen is taken');

        // Too far ahead: nothing yet. Bring it due, collect the first one, and the last repeat is made.
        $this->labs()->collect($this->nurse, $first->fresh());
        $this->assertSame(0, app(StandingOrders::class)->generate());
        $s->update(['next_due' => today()->addDay()]);
        $this->assertSame(1, app(StandingOrders::class)->generate());
        $this->assertSame('ended', $s->fresh()->status);
        $s->update(['next_due' => today()]);
        $this->assertSame(0, app(StandingOrders::class)->generate());

        try {
            app(StandingOrders::class)->create($this->doctor, $this->patient, [$hba1c], [], 0, 'month', today());
            $this->fail('every 0 months');
        } catch (LabException) {}
    }

    public function test_repeat_from_the_order_panel_and_pause_from_the_patient_page(): void
    {
        $hba1c = $this->test('HBA1C')->id;
        Livewire::actingAs($this->doctor, 'tenant')->test(OrderLabs::class, ['patientId' => $this->patient->id, 'encounterId' => $this->visit])
            ->call('toggleTest', $hba1c)->set('repeat', true)->set('repeatEvery', 3)->set('repeatUnit', 'month')->call('place')
            ->assertSee('Repeats every 3 months');
        $s = LabStandingOrder::on('tenant')->sole();
        $this->assertSame(today()->addMonthsNoOverflow(3)->toDateString(), $s->next_due->toDateString());
        $this->assertSame($s->id, LabOrder::on('tenant')->sole()->standing_order_id);

        Livewire::actingAs($this->doctor, 'tenant')->test(PatientLabResults::class, ['id' => $this->patient->id])
            ->assertSee('HbA1c every 3 months')->call('setStanding', $s->id, 'paused')->assertSee('Paused');
        $this->assertSame('paused', $s->fresh()->status);
    }
}
