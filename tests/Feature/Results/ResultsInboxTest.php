<?php

namespace Tests\Feature\Results;

use App\Labs\LabException;
use App\Labs\LabWorkflow;
use App\Labs\LabResults;
use App\Results\ResultsInbox;
use App\Livewire\Tenant\Results\ResultsInboxPage;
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

class ResultsInboxTest extends TestCase
{
    private User $colleague;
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
        $this->doctor = $this->user(['lab.orders.create', 'lab.specimens.collect', 'encounters.edit', 'lab.results.acknowledge', 'lab.results.enter', 'patients.view', 'imaging.review', 'imaging.view']);
        $this->colleague = $this->user(['lab.orders.create', 'lab.specimens.collect', 'lab.results.acknowledge', 'imaging.review']);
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

    private function collectedFor(User $by, array $tests): LabOrder
    {
        $o = app(LabWorkflow::class)->order($by, $this->patient, array_map(fn ($c) => $this->test($c)->id, $tests), [], $this->visit);
        return app(LabWorkflow::class)->collect($this->nurse, $o);
    }

    private function resulted(User $by, array $values): LabOrder
    {
        $o = $this->collectedFor($by, array_keys($values));
        $rows = app(LabResults::class)->rows($o);
        $in = [];
        foreach ($values as $code => $v) $in[$rows->first(fn ($r) => $r['test']?->code === $code)['key']] = ['value' => $v];
        app(LabResults::class)->enter($this->nurse, $o, $in);
        return $o->fresh();
    }

    private function imaging(User $by, bool $critical): \App\Models\Tenant\ImagingOrder
    {
        $o = \App\Models\Tenant\ImagingOrder::on('tenant')->create(['order_number' => 'IMG-' . uniqid(), 'patient_id' => $this->patient->id, 'ordered_by' => $by->id,
            'branch_id' => $this->branch, 'modality' => 'CR', 'body_part' => 'Chest', 'status' => 'report_available', 'ordered_at' => now(), 'report_received_at' => now()]);
        \App\Models\Tenant\ImagingReport::on('tenant')->create(['imaging_order_id' => $o->id, 'patient_id' => $this->patient->id, 'impression' => $critical ? 'Large pneumothorax' : 'No acute findings',
            'is_critical' => $critical, 'critical_finding' => $critical ? 'Large right pneumothorax' : null, 'report_status' => 'final', 'source' => 'manual']);
        return $o;
    }

    public function test_the_inbox_lists_labs_and_imaging_with_critical_first_then_abnormal(): void
    {
        $normal = $this->resulted($this->doctor, ['TSH' => '2.0']);
        $high = $this->resulted($this->doctor, ['CHOL' => '6.4']);
        $crit = $this->resulted($this->doctor, ['FBS' => '1.9']);
        $xray = $this->imaging($this->doctor, false);
        $theirs = $this->resulted($this->colleague, ['TSH' => '2.1']);

        $inbox = app(ResultsInbox::class);
        $mine = $inbox->items($this->doctor);
        $this->assertSame(['lab-' . $crit->id, 'lab-' . $high->id], $mine->take(2)->pluck('key')->all());
        $this->assertEqualsCanonicalizing(['lab-' . $normal->id, 'img-' . $xray->id], $mine->slice(2)->pluck('key')->all());
        $this->assertCount(4, $mine, "a colleague's order isn't in mine");
        $this->assertCount(5, $inbox->items($this->doctor, true), "but is under everyone's");
        $this->assertSame(['count' => 4, 'critical' => 1], $inbox->counts($this->doctor));

        $this->imaging($this->doctor, true);
        $this->assertTrue($inbox->items($this->doctor)->take(2)->every(fn ($i) => $i['critical']), 'critical items, labs and imaging, come first');
        $this->assertSame(2, $inbox->counts($this->doctor)['critical']);
        $this->assertSame(['count' => 0, 'critical' => 0], $inbox->counts($this->nurse), 'nurses have no inbox');
    }

    public function test_only_normal_results_are_reviewed_from_the_inbox(): void
    {
        $normal = $this->resulted($this->doctor, ['TSH' => '2.0']);
        $normal2 = $this->resulted($this->doctor, ['HB' => '13.5']);
        $high = $this->resulted($this->doctor, ['CHOL' => '6.4']);
        $xray = $this->imaging($this->doctor, false);
        $bad = $this->imaging($this->doctor, true);

        $c = Livewire::actingAs($this->doctor, 'tenant')->test(ResultsInboxPage::class)
            ->assertSee('ALL NORMAL')->assertSee('1 ABNORMAL')->assertSee('CRITICAL')->assertSee('Mark all 2 normal lab results reviewed');
        $c->call('review', 'lab', $high->id)->assertSee('abnormal results');
        $this->assertSame('results_received', $high->fresh()->status);
        $c->call('review', 'imaging', $bad->id)->assertSee('critical finding');
        $c->call('review', 'imaging', $xray->id)->assertSee('Marked as reviewed');
        $this->assertSame(['report_reviewed', $this->doctor->id], [$xray->fresh()->status, $xray->fresh()->reviewed_by]);
        $c->call('reviewAllNormal')->assertSee('2 normal lab orders marked as reviewed');
        $this->assertSame(['results_reviewed', 'results_reviewed', 'results_received'], [$normal->fresh()->status, $normal2->fresh()->status, $high->fresh()->status]);
        $c->set('show', 'reviewed')->assertSee('Chest')->assertSee('TSH');

        Livewire::actingAs($this->nurse, 'tenant')->test(ResultsInboxPage::class)->assertForbidden();
    }

    public function test_partial_results_need_opening(): void
    {
        $o = app(LabWorkflow::class)->order($this->doctor, $this->patient, [$this->test('TSH')->id, $this->test('FT4')->id], [], $this->visit);
        app(LabWorkflow::class)->collect($this->nurse, $o);
        $rows = app(LabResults::class)->rows($o);
        app(LabResults::class)->enter($this->nurse, $o, [$rows->first(fn ($r) => $r['test']?->code === 'TSH')['key'] => ['value' => '2.0']]);
        $this->assertSame('partial_results', $o->fresh()->status);
        $this->assertSame(0, app(ResultsInbox::class)->reviewAllNormal($this->doctor));
        try {
            app(ResultsInbox::class)->quickReview($this->doctor, 'lab', $o->id);
            $this->fail('partial');
        } catch (LabException $e) {
            $this->assertStringContainsString('still to come', $e->getMessage());
        }
    }
}
