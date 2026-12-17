<?php

namespace Tests\Feature\Billing;

use App\Billing\ChargeException;
use App\Billing\ChargeService;
use App\Billing\StarterPriceList;
use App\Livewire\Tenant\Billing\InvoiceForm;
use App\Livewire\Tenant\Billing\VisitCharges;
use App\Livewire\Tenant\Services\ServiceForm;
use App\Livewire\Tenant\Settings\BillingChargeSettings;
use App\Models\Tenant\EncounterCharge;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\InvoiceItem;
use App\Models\Tenant\Patient;
use App\Models\Tenant\Service;
use App\Models\Tenant\ServiceAddon;
use App\Models\Tenant\User;
use App\Services\BillingService;
use App\Services\NursingService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class VisitChargesTest extends TestCase
{
    private User $doctor;
    private User $nurse;
    private User $cashier;
    private int $branch;
    private int $enc;
    private Patient $pat;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $this->branch = $db->table('branches')->insertGetId(['name' => 'Main', 'created_at' => now(), 'updated_at' => now()]);
        $this->doctor = $this->user(['encounters.view', 'encounters.edit', 'patients.view']);
        $this->nurse = $this->user(['nursing.assess', 'nursing.procedures', 'patients.view']);
        $this->cashier = $this->user(['billing.view', 'billing.create', 'billing.finalize']);
        $this->pat = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Singh']);
        $this->enc = $db->table('encounters')->insertGetId(['patient_id' => $this->pat->id, 'branch_id' => $this->branch, 'encounter_date' => today(), 'status' => 'with_doctor', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['CONS-GP', 'General Consultation', 'consultation', 30000], ['PROC-INJ', 'Intramuscular Injection', 'procedure', 8000],
                  ['PROC-PICO', 'Nebulisation', 'procedure', 15000], ['PROC-DRESS', 'Wound Dressing', 'procedure', 10000],
                  ['PROC-ECG', 'ECG', 'procedure', 20000], ['PROC-SUTURE', 'Suture', 'procedure', 25000]] as [$c, $n, $k, $p]) {
            Service::create(['code' => $c, 'name' => $n, 'kind' => $k, 'price' => $p, 'is_active' => true, 'taxable' => false, 'tax_rate' => 0]);
        }
        StarterPriceList::install();
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff ' . uniqid(), 'password' => 'x', 'is_active' => true, 'branch_id' => $this->branch ?? null]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function svc(string $code): int
    {
        return Service::where('code', $code)->value('id');
    }

    private function charges(): ChargeService
    {
        return app(ChargeService::class);
    }

    public function test_iv_with_vitamins_and_pain_relief_bills_every_item_with_auto_consumables(): void
    {
        $this->actingAs($this->doctor, 'tenant');
        $iv = $this->charges()->add($this->doctor, $this->enc, $this->svc('IV-THERAPY'), 1, 'doctor',
            [$this->svc('IV-NS1L') => 2, $this->svc('IV-VITB') => 1, $this->svc('IV-KETO') => 1, $this->svc('SUP-CANN') => 1, $this->svc('SUP-GSET') => 1]);
        $this->assertCount(5, $iv->addons);
        // Nurse later adds anti-nausea to the same drip.
        $this->charges()->add($this->nurse, $this->enc, $this->svc('IV-ONDA'), 1, 'nurse', null, $iv->id);

        // 150 + 2×60 + 50 + 75 + 25 + 20 + 80 = 520
        $bills = $this->charges()->billVisit($this->cashier, $this->enc, $this->svc('CONS-GP'));
        $this->assertCount(1, $bills);
        $inv = $bills->first();
        $this->assertSame('finalized', $inv->status);
        $this->assertSame(52000, $inv->total);
        $this->assertSame(7, InvoiceItem::where('invoice_id', $inv->id)->whereNotNull('encounter_charge_id')->count());
        $this->assertSame(0, EncounterCharge::where('status', 'pending')->count());
        // No consultation added automatically: the visit already had charges.
        $this->assertFalse(InvoiceItem::where('invoice_id', $inv->id)->where('service_id', $this->svc('CONS-GP'))->exists());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'charge.added')->exists());
    }

    public function test_usually_included_addons_are_added_by_default_but_can_be_unticked(): void
    {
        $this->actingAs($this->doctor, 'tenant');
        $a = $this->charges()->add($this->doctor, $this->enc, $this->svc('IV-THERAPY'));
        $this->assertEqualsCanonicalizing(['IV Cannula', 'IV Giving Set'], $a->addons->pluck('description')->all());
        $b = $this->charges()->add($this->doctor, $this->enc, $this->svc('IV-THERAPY'), 1, 'doctor', [$this->svc('IV-NS1L') => 1]);
        $this->assertSame(['Normal Saline 0.9% 1L'], $b->addons->pluck('description')->all());
    }

    public function test_recorded_procedure_charges_itself_when_mapped(): void
    {
        $this->actingAs($this->nurse, 'tenant');
        app(NursingService::class)->addProcedure($this->enc, 'nebulizer', 'Nebulisation', $this->nurse->id);
        $c = EncounterCharge::whereNull('parent_id')->first();
        $this->assertSame('PROC-PICO', $c->service->code);
        $this->assertSame('procedure', $c->source);
        $this->assertSame(['Salbutamol nebule 2.5mg'], $c->addons->pluck('description')->all());

        // Unmapped procedure types charge nothing.
        app(NursingService::class)->addProcedure($this->enc, 'enema', 'Enema', $this->nurse->id);
        $this->assertSame(1, EncounterCharge::whereNull('parent_id')->count());
    }

    public function test_charge_after_finalized_bill_goes_on_follow_up_bill_without_touching_the_first(): void
    {
        $this->actingAs($this->cashier, 'tenant');
        $first = $this->charges()->billVisit($this->cashier, $this->enc, $this->svc('CONS-GP'))->first();
        $this->assertSame(30000, $first->total);

        $this->actingAs($this->nurse, 'tenant');
        $late = $this->charges()->add($this->nurse, $this->enc, $this->svc('INJ-DICLO'), 1, 'nurse');
        $this->assertSame('pending', $late->status);
        $this->assertSame(30000, $first->fresh()->total);

        $this->actingAs($this->cashier, 'tenant');
        $bills = $this->charges()->billVisit($this->cashier, $this->enc, $this->svc('CONS-GP'));
        $this->assertCount(2, $bills);
        $this->assertSame(30000, $bills[0]->total);
        $this->assertSame(4500, $bills[1]->total);
        $this->assertSame('finalized', $bills[1]->status);
    }

    public function test_charges_flow_onto_draft_immediately_and_quantity_and_removal_follow(): void
    {
        $this->actingAs($this->doctor, 'tenant');
        $draft = app(BillingService::class)->createInvoice($this->pat->id, $this->branch, $this->doctor->id, $this->enc);
        $c = $this->charges()->add($this->doctor, $this->enc, $this->svc('OBS-HOUR'), 1, 'doctor');
        $this->assertSame(10000, $draft->fresh()->total);
        $this->charges()->setQuantity($this->doctor, $c->id, 3);
        $this->assertSame(30000, $draft->fresh()->total);
        $this->charges()->void($this->doctor, $c->id, 'Discharged early');
        $this->assertSame(0, $draft->fresh()->total);
        $this->assertSame('void', $c->fresh()->status);
    }

    public function test_finalized_charges_cannot_be_changed_and_only_owner_or_billing_can_remove(): void
    {
        $this->actingAs($this->doctor, 'tenant');
        $mine = $this->charges()->add($this->doctor, $this->enc, $this->svc('INJ-DEXA'), 1, 'doctor');

        $this->actingAs($this->nurse, 'tenant');
        try {
            $this->charges()->void($this->nurse, $mine->id, 'oops');
            $this->fail('Nurse removed a doctor\'s charge');
        } catch (ChargeException) {}

        $this->actingAs($this->cashier, 'tenant');
        $this->charges()->billVisit($this->cashier, $this->enc);
        foreach ([fn () => $this->charges()->setQuantity($this->cashier, $mine->id, 2), fn () => $this->charges()->void($this->cashier, $mine->id, 'x')] as $op) {
            try { $op(); $this->fail('Changed a finalized charge'); } catch (ChargeException $e) { $this->assertStringContainsString('finalized', $e->getMessage()); }
        }
    }

    public function test_visit_charges_component_add_with_addons_and_add_to_existing(): void
    {
        $iv = $this->svc('IV-THERAPY');
        $lw = Livewire::actingAs($this->doctor, 'tenant')->test(VisitCharges::class, ['encounterId' => $this->enc, 'source' => 'doctor'])
            ->set('search', 'IV Th')->assertSee('IV Therapy')
            ->call('pick', $iv)->assertSet('addonQty', [$this->svc('SUP-CANN') => 1, $this->svc('SUP-GSET') => 1])
            ->call('toggleAddon', $this->svc('IV-VITC'))->call('toggleAddon', $this->svc('SUP-GSET'))
            ->call('save')->assertSet('error', '')->assertSee('Vitamin C 500mg');
        $parent = EncounterCharge::whereNull('parent_id')->first();
        $this->assertEqualsCanonicalizing(['IV Cannula', 'Vitamin C 500mg (added to IV)'], $parent->addons->pluck('description')->all());

        $lw->call('addTo', $parent->id)->call('pick', $this->svc('IV-PARA'))->set('quantity', 2)->call('save')->assertSet('error', '');
        $this->assertSame(2, EncounterCharge::where('parent_id', $parent->id)->where('service_id', $this->svc('IV-PARA'))->value('quantity'));
    }

    public function test_component_refuses_charges_from_another_visit_and_people_without_access(): void
    {
        $db = DB::connection('tenant');
        $otherEnc = $db->table('encounters')->insertGetId(['patient_id' => $this->pat->id, 'branch_id' => $this->branch, 'encounter_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->doctor, 'tenant');
        $foreign = $this->charges()->add($this->doctor, $otherEnc, $this->svc('INJ-DEXA'));

        Livewire::actingAs($this->doctor, 'tenant')->test(VisitCharges::class, ['encounterId' => $this->enc])
            ->call('startVoid', $foreign->id)->assertNotFound();

        $nobody = $this->user(['patients.view']);
        Livewire::actingAs($nobody, 'tenant')->test(VisitCharges::class, ['encounterId' => $this->enc])->assertForbidden();
    }

    public function test_invoice_screen_offers_follow_up_bill_and_removing_linked_line_voids_charge(): void
    {
        $this->actingAs($this->cashier, 'tenant');
        $first = $this->charges()->billVisit($this->cashier, $this->enc, $this->svc('CONS-GP'))->first();
        $this->charges()->add($this->doctor, $this->enc, $this->svc('INJ-CEFTRI'), 1, 'doctor');

        Livewire::actingAs($this->cashier, 'tenant')
            ->test(InvoiceForm::class, ['patientId' => $this->pat->id, 'invoiceId' => $first->id])
            ->assertSee('Create follow-up bill')->call('billPendingCharges')->assertRedirect();
        $follow = Invoice::where('encounter_id', $this->enc)->where('status', 'draft')->first();
        $this->assertSame(9000, $follow->total);

        $item = InvoiceItem::where('invoice_id', $follow->id)->first();
        Livewire::actingAs($this->cashier, 'tenant')
            ->test(InvoiceForm::class, ['patientId' => $this->pat->id, 'invoiceId' => $follow->id])
            ->call('removeItem', $item->id);
        $this->assertSame('void', EncounterCharge::find($item->encounter_charge_id)->status);
        $this->assertSame(0, $follow->fresh()->total);
    }

    public function test_service_form_edits_existing_item_with_addons_and_settings_map_saves(): void
    {
        $admin = $this->user(['services.manage', 'settings.manage']);
        $inj = $this->svc('PROC-INJ');
        Livewire::actingAs($admin, 'tenant')->test(ServiceForm::class, ['service' => $inj])
            ->assertSet('name', 'Intramuscular Injection')->assertSet('kind', 'procedure')
            ->set('addonPick', (string) $this->svc('NEB-SALB'))->call('addAddon')
            ->set('unitLabel', 'injection')->call('save')->assertHasNoErrors();
        $this->assertSame(4, ServiceAddon::where('service_id', $inj)->count());
        $this->assertSame('injection', Service::find($inj)->unit_label);

        Livewire::actingAs($admin, 'tenant')->test(BillingChargeSettings::class)
            ->assertSet('map.dressing', (string) $this->svc('PROC-DRESS'))
            ->set('map.dressing', '')->set('map.enema', (string) $this->svc('OBS-HOUR'))->call('save')->assertSet('saved', 'Saved.');
        $this->assertSame(0, (int) app(\App\Services\CentreSettingsService::class)->get('billing.procedure_charge.dressing', 0));

        $n = Service::count();
        Livewire::actingAs($admin, 'tenant')->test(BillingChargeSettings::class)->call('loadExamples')->assertSee('already on your price list');
        $this->assertSame($n, Service::count());
    }
}
