<?php

namespace Tests\Feature\ClaimForms;

use App\ClaimForms\CentreClaimForms;
use App\ClaimForms\ClaimFields;
use App\ClaimForms\ClaimFormException;
use App\ClaimForms\ClaimFormFiller;
use App\ClaimForms\ClaimFormLibrary;
use App\Livewire\Platform\ClaimForms\ClaimFormMapper;
use App\Livewire\Tenant\Billing\ClaimFormFill;
use App\Models\Platform\ClaimForm;
use App\Models\Platform\ClaimFormRevision;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\Tenant;
use App\Models\Tenant\ClaimFormPrint;
use App\Models\Tenant\Invoice;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ClaimFormLibraryTest extends TestCase
{
    private PlatformUser $admin;
    private ClaimFormLibrary $lib;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Artisan::call('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true]);
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->admin = PlatformUser::forceCreate(['uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => 'owner@ttmed.app', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        $this->lib = app(ClaimFormLibrary::class);
    }

    /** A blank two-page "insurer form" PDF. */
    private function pdf(string $title = 'HEALTH CLAIM FORM', string $name = 'form.pdf'): UploadedFile
    {
        $f = new \FPDF('P', 'pt', 'Letter');
        foreach ([1, 2] as $page) {
            $f->AddPage();
            $f->SetFont('Helvetica', 'B', 14);
            $f->Text(200, 60, "{$title} page {$page}");
            $f->SetFont('Helvetica', '', 10);
            $f->Text(40, 110, 'Surname: ____________________');
        }
        $path = tempnam(sys_get_temp_dir(), 'cf') . '.pdf';
        file_put_contents($path, $f->Output('S'));
        $this->tmp[] = $file = new UploadedFile($path, $name, 'application/pdf', null, true);
        return $file;
    }

    private function form(): ClaimForm
    {
        return $this->lib->createForm(['insurer' => 'Beacon Insurance', 'title' => 'Health Insurance Claim Form', 'kind' => 'health'], $this->admin->id);
    }

    private const BOXES = [
        ['id' => 'a', 'page' => 0, 'type' => 'text', 'key' => 'patient.surname', 'x' => 0.15, 'y' => 0.12, 'w' => 0.3, 'h' => 0.02, 'case' => 'upper'],
        ['id' => 'b', 'page' => 0, 'type' => 'text', 'key' => 'patient.dob', 'x' => 0.6, 'y' => 0.12, 'w' => 0.2, 'h' => 0.02, 'date' => 'd/m/Y'],
        ['id' => 'c', 'page' => 1, 'type' => 'list', 'key' => 'services.amount', 'x' => 0.7, 'y' => 0.3, 'w' => 0.1, 'h' => 0.02, 'rows' => 2, 'gap' => 0.025, 'money' => 'dollar'],
        ['id' => 'd', 'page' => 0, 'type' => 'check', 'key' => 'patient.sex', 'equals' => 'F', 'x' => 0.5, 'y' => 0.2, 'w' => 0.02, 'h' => 0.015, 'label' => 'Female'],
        ['id' => 'e', 'page' => 1, 'type' => 'manual', 'label' => 'Date of first symptoms', 'x' => 0.1, 'y' => 0.5, 'w' => 0.3, 'h' => 0.02],
    ];

    /** Text drawn in a PDF, from its (usually compressed) content streams. */
    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);
        return implode("\n", array_map(fn ($s) => @gzuncompress($s) ?: $s, $m[1]));
    }

    public function test_versions_are_kept_with_their_dates_and_only_one_is_live(): void
    {
        $form = $this->form();
        $r1 = $this->lib->addRevision($form, $this->pdf('V1'), null, 'Rev. 2021', '2021-10-01', 'First upload', false, $this->admin->id)['revision'];
        $this->assertSame([ClaimFormRevision::DRAFT, 2, '2021-10-01', 'Rev. 2021'], [$r1->status, count($r1->pages), $r1->revision_date->toDateString(), $r1->revision_label]);
        Storage::disk('local')->assertExists([$r1->original_path, $r1->fill_path]);

        try {
            $this->lib->publish($r1, $this->admin->id);
            $this->fail('no boxes, no publish');
        } catch (ClaimFormException) {}
        $this->lib->saveLayout($r1, self::BOXES);
        $this->lib->publish($r1->fresh(), $this->admin->id);
        $this->assertSame($r1->id, $form->fresh()->current->id);
        $this->assertNotNull($r1->fresh()->published_at);

        // The insurer releases a new version: it goes in as a draft with the old boxes, the old one stays live.
        $up = $this->lib->addRevision($form->fresh(), $this->pdf('V2'), null, 'Rev. 2024', '2024-03-01', 'Policy box moved', true, $this->admin->id);
        $r2 = $up['revision'];
        $this->assertNull($up['warning']);
        $this->assertCount(5, $r2->fields, 'layout copied from the live version');
        $this->assertSame($r1->id, $form->fresh()->current->id, 'still the old one until the new one is made live');
        $this->lib->publish($r2, $this->admin->id);
        $this->assertSame([ClaimFormRevision::SUPERSEDED, true], [$r1->fresh()->status, $r1->fresh()->superseded_at !== null]);
        $this->assertSame($r2->id, $form->fresh()->current->id);
        $this->assertSame(1, ClaimFormRevision::where('claim_form_id', $form->id)->where('status', 'published')->count());

        try {
            $this->lib->saveLayout($r1->fresh(), []);
            $this->fail('replaced versions are fixed');
        } catch (ClaimFormException) {}
        try {
            $this->lib->deleteDraft($r2->fresh());
            $this->fail('live versions are never deleted');
        } catch (ClaimFormException) {}

        // Going back: an older version can be made live again.
        $this->lib->publish($r1->fresh(), $this->admin->id);
        $this->assertSame([$r1->id, 'superseded'], [$form->fresh()->current->id, $r2->fresh()->status]);

        // Copy as draft, then delete the draft and its files.
        $copy = $this->lib->copyAsDraft($r1->fresh(), $this->admin->id);
        $this->assertSame(['draft', 5], [$copy->status, count($copy->fields)]);
        $this->lib->deleteDraft($copy);
        Storage::disk('local')->assertMissing($copy->original_path);
        $this->assertSame(3, DB::connection('platform')->table('platform_audit_logs')->where('action', 'claim_form.published')->count());
    }

    public function test_uploads_are_checked(): void
    {
        $form = $this->form();
        $first = $this->pdf('SAME');
        $this->lib->addRevision($form, $first, null, 'A', null, null, false, $this->admin->id);
        $again = $this->lib->addRevision($form->fresh(), new UploadedFile($first->getRealPath(), 'again.pdf', 'application/pdf', null, true), null, 'B', null, null, true, $this->admin->id);
        $this->assertStringContainsString('identical', $again['warning']);

        $fail = function (callable $fn, string $needle) {
            try {
                $fn();
                $this->fail("expected: {$needle}");
            } catch (ClaimFormException $e) {
                $this->assertStringContainsString($needle, $e->getMessage());
            }
        };
        $fail(fn () => $this->lib->addRevision($form, $this->pdf(), null, 'C', today()->addDay()->toDateString(), null, false, null), 'future');
        $fail(fn () => $this->lib->addRevision($form, $this->pdf(), null, '  ', null, null, false, null), 'name');
        $txt = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($txt, 'hello');
        $fail(fn () => $this->lib->addRevision($form, new UploadedFile($txt, 'x.pdf', 'application/pdf', null, true), null, 'D', null, null, false, null), 'not a PDF');
        $bad = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($bad, "%PDF-1.7\n garbage");
        $fail(fn () => $this->lib->addRevision($form, new UploadedFile($bad, 'x.pdf', 'application/pdf', null, true), null, 'E', null, null, false, null), "can't be read");
    }

    public function test_layouts_are_cleaned_and_values_written_the_way_each_box_asks(): void
    {
        $clean = ClaimFields::sanitise(array_merge(self::BOXES, [
            ['id' => 'z', 'page' => 9, 'type' => 'text', 'key' => 'patient.secret_notes', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1],
            ['id' => 'y', 'page' => 7, 'type' => 'evil', 'x' => 0, 'y' => 0],
            ['id' => 'x', 'page' => 5, 'type' => 'manual', 'label' => str_repeat('L', 200), 'x' => -3, 'y' => 4, 'w' => 9, 'h' => 0.02, 'size' => 99],
        ]), 2);
        $this->assertCount(6, $clean, 'unknown keys and types dropped');
        $last = end($clean);
        $this->assertSame([1, 0.0, 1.0, 1.0, 20.0, 80], [$last['page'], $last['x'], $last['y'], $last['w'], $last['size'], mb_strlen($last['label'])]);

        $v = ClaimFormFiller::prepare(self::BOXES, ['patient.surname' => 'Baptiste', 'patient.dob' => '1984-03-12', 'services.amount' => [35000, 1500, 999], 'patient.sex' => 'F']);
        $this->assertSame(['BAPTISTE', '12/03/1984', ['$350.00', '$15.00'], true, ''], [$v['a'], $v['b'], $v['c'], $v['d'], $v['e']]);
        $this->assertFalse(ClaimFormFiller::prepare(self::BOXES, ['patient.sex' => 'M'])['d']);
    }

    public function test_the_mapper_saves_drafts_only_and_the_test_print_fills_every_box(): void
    {
        $form = $this->form();
        $rev = $this->lib->addRevision($form, $this->pdf(), null, 'Rev 1', null, null, false, $this->admin->id)['revision'];
        $this->actingAs($this->admin, 'platform');
        Livewire::test(ClaimFormMapper::class, ['id' => $rev->id])->call('save', self::BOXES);
        $this->assertCount(5, $rev->fresh()->fields);
        $text = $this->pdfText($this->lib->testPrint($rev->fresh()));
        $this->assertStringContainsString('(BAPTISTE)', $text);
        $this->assertStringContainsString('(12/03/1984)', $text);
        $this->assertStringContainsString('($350.00)', $text);
        $this->assertStringContainsString('(Date of first symptoms)', $text);

        $this->lib->publish($rev->fresh(), $this->admin->id);
        Livewire::test(ClaimFormMapper::class, ['id' => $rev->id])->call('save', []);
        $this->assertCount(5, $rev->fresh()->fields, 'a live version can\'t be changed from the editor');
    }

    public function test_platform_pages_need_a_platform_login(): void
    {
        $form = $this->form();
        $this->post('http://platform.ttmed.app/platform/claim-forms/' . $form->id . '/versions')->assertRedirect();
        $this->get('http://platform.ttmed.app/platform/claim-forms')->assertRedirect();
        $this->actingAs($this->admin, 'platform');
        $this->get('http://platform.ttmed.app/platform/claim-forms')->assertOk()->assertSee('Beacon Insurance');
        $res = $this->post('http://platform.ttmed.app/platform/claim-forms/' . $form->id . '/versions', [
            'file' => $this->pdf(), 'revision_label' => 'Rev 7', 'revision_date' => '2025-01-15', 'change_note' => 'New layout'], ['Accept' => 'application/json']);
        $res->assertOk()->assertJsonStructure(['revision_id', 'map_url']);
        $rev = ClaimFormRevision::findOrFail($res->json('revision_id'));
        $this->get('http://platform.ttmed.app/platform/claim-forms/versions/' . $rev->id . '/file')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('http://platform.ttmed.app/platform/claim-forms/' . $form->id)->assertOk()->assertSee('Rev 7')->assertSee('15 Jan 2025')->assertSee('New layout');
    }

    // ---- The centre side ----

    private function centre(): array
    {
        $t = new Tenant();
        $t->forceFill(['id' => 5, 'uuid' => 'uuid-cf', 'code' => 'shiva', 'name' => 'Shiva Medical', 'status' => 'active']);
        app(TenantContext::class)->set($t);
        $db = DB::connection('tenant');
        $db->statement('PRAGMA foreign_keys = OFF');
        $branch = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'address' => "5 Eastern Main Road\nTunapuna", 'created_at' => now(), 'updated_at' => now()]);
        $role = $db->table('roles')->insertGetId(['name' => 'Cashier', 'slug' => 'cashier', 'created_at' => now(), 'updated_at' => now()]);
        $pid = $db->table('permissions')->where('slug', 'billing.view')->value('id') ?? $db->table('permissions')->insertGetId(['slug' => 'billing.view', 'name' => 'b', 'module' => 'x']);
        $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        $user = User::on('tenant')->forceCreate(['username' => 'cash', 'name' => 'Cashier', 'password' => 'x', 'is_active' => true, 'branch_id' => $branch]);
        $db->table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $role]);
        $provider = $db->table('insurance_providers')->insertGetId(['name' => 'Beacon Insurance Co.', 'code' => 'BEACON', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $patient = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Andrea', 'last_name' => 'Baptiste', 'date_of_birth' => '1984-03-12', 'gender' => 'F',
            'branch_id' => $branch, 'is_active' => true, 'insurance_provider_id' => $provider, 'insurance_policy_number' => 'BHP-204871']);
        $enc = $db->table('encounters')->insertGetId(['patient_id' => $patient->id, 'branch_id' => $branch, 'status' => 'completed', 'encounter_date' => '2026-12-30', 'created_at' => now(), 'updated_at' => now()]);
        $db->table('diagnoses')->insert(['encounter_id' => $enc, 'patient_id' => $patient->id, 'icd10_code' => 'J06.9', 'diagnosis_text' => 'Acute URTI', 'diagnosis_type' => 'primary', 'created_at' => now(), 'updated_at' => now()]);
        $inv = $db->table('invoices')->insertGetId(['invoice_number' => 'INV-1', 'patient_id' => $patient->id, 'branch_id' => $branch, 'encounter_id' => $enc, 'insurance_provider_id' => $provider,
            'status' => 'finalized', 'subtotal' => 36500, 'total' => 36500, 'amount_due' => 36500, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['Consultation', 35000], ['Dressing', 1500]] as [$d, $c]) {
            $db->table('invoice_items')->insert(['invoice_id' => $inv, 'description' => $d, 'quantity' => 1, 'unit_price' => $c, 'line_total' => $c, 'created_at' => now(), 'updated_at' => now()]);
        }
        return [$user, Invoice::on('tenant')->findOrFail($inv), $provider];
    }

    private function liveForm(): array
    {
        $form = $this->form();
        $rev = $this->lib->addRevision($form, $this->pdf(), null, 'Rev. 2021', '2021-10-01', null, false, $this->admin->id)['revision'];
        $this->lib->saveLayout($rev, self::BOXES);
        $this->lib->publish($rev->fresh(), $this->admin->id);
        return [$form->fresh(), $rev->fresh()];
    }

    public function test_a_centre_fills_checks_and_prints_the_form_and_a_copy_is_kept(): void
    {
        [$form, $rev] = $this->liveForm();
        [$user, $invoice, $provider] = $this->centre();
        $this->assertSame($form->id, CentreClaimForms::suggest('Beacon Insurance Co.', CentreClaimForms::libraryForms())?->id);
        Livewire::actingAs($user, 'tenant')->test(\App\Livewire\Tenant\Insurance\InsuranceForm::class)->set('name', 'Beacon Insurance Co.')->assertSee('Looks like');
        DB::connection('tenant')->table('insurance_providers')->where('id', $provider)->update(['claim_form_id' => $form->id]);

        $c = Livewire::actingAs($user, 'tenant')->test(ClaimFormFill::class, ['invoiceId' => $invoice->id])
            ->assertSee('Rev. 2021')->assertSee('Date of first symptoms')
            ->assertSet('values.a', 'BAPTISTE')->assertSet('values.d', true)->assertSet('values.c', "$350.00\n$15.00")
            ->set('values.e', '28/12/2026')->call('print')->assertSee('Printed and saved');
        $p = ClaimFormPrint::on('tenant')->sole();
        $this->assertSame(['28/12/2026', ['$350.00', '$15.00'], 'Rev. 2021', $rev->id, $user->id], [$p->values['e'], $p->values['c'], $p->revision_label, $p->revision_id, $p->printed_by]);
        $this->assertStringStartsWith('tenants/shiva/claim-forms/' . $invoice->id . '/', $p->file_path);
        $pdf = Storage::disk('local')->get($p->file_path);
        $this->assertSame($p->file_hash, hash('sha256', $pdf));
        $this->assertStringContainsString('(28/12/2026)', $this->pdfText($pdf));
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'insurance.claim_form_printed')->exists());
        $this->assertSame(0, DB::connection('platform')->table('claim_form_revisions')->where('fields', 'like', '%Baptiste%')->count(), 'no patient data in the library');

        // A new version goes live while someone has the old one open: they're told to reload.
        $c2 = Livewire::actingAs($user, 'tenant')->test(ClaimFormFill::class, ['invoiceId' => $invoice->id]);
        $new = $this->lib->addRevision($form, $this->pdf('V2'), null, 'Rev. 2025', null, null, true, $this->admin->id)['revision'];
        $this->lib->publish($new, $this->admin->id);
        $c2->call('print')->assertSee('newer version');
        $this->assertSame(1, ClaimFormPrint::on('tenant')->count());
        $c2->call('refill')->call('print')->assertSee('Printed and saved');
        $this->assertSame('Rev. 2025', ClaimFormPrint::on('tenant')->latest('id')->first()->revision_label);
    }

    public function test_without_a_linked_form_staff_choose_one_or_print_the_summary(): void
    {
        [$form] = $this->liveForm();
        [$user, $invoice] = $this->centre();
        Livewire::actingAs($user, 'tenant')->test(ClaimFormFill::class, ['invoiceId' => $invoice->id])
            ->assertSee("isn't linked to a claim form yet")->call('choose', $form->id)->assertSet('values.a', 'BAPTISTE');

        $this->actingAs($user, 'tenant');
        $res = app(\App\Http\Controllers\Tenant\ClaimFormPrintController::class)->summary($invoice->id, app(\App\ClaimForms\ClaimFormData::class), app(\App\Services\AuditService::class));
        $this->assertStringStartsWith('%PDF', $res->getContent());

        $form->update(['is_active' => false]);
        $this->assertTrue(CentreClaimForms::libraryForms()->isEmpty(), 'hidden forms are not offered');
    }
}
