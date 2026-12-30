<?php

namespace Tests\Feature\Email;

use App\Email\EmailException;
use App\Email\PatientMailer;
use App\Livewire\Tenant\EmailDocument;
use App\Models\Platform\Tenant;
use App\Models\Tenant\QueueEntry;
use App\Models\Tenant\User;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PatientEmailTest extends TestCase
{
    private User $clerk;
    private int $patient;
    private int $branch;
    private int $encounter;
    private int $invoice;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->root = sys_get_temp_dir() . '/ttmed-mail-' . uniqid();
        config(['tenancy.storage_root' => $this->root, 'mail.default' => 'array']);
        $t = new Tenant();
        $t->forceFill(['id' => 7, 'uuid' => 'uuid-shiva', 'code' => 'shiva', 'name' => 'Shiva Medical Centre', 'status' => 'active']);
        app(TenantContext::class)->set($t);
        $s = app(CentreSettingsService::class);
        $s->set('centre_name', 'Shiva Medical Centre');
        $s->set('centre_email', 'frontdesk@shiva.tt');

        $db = DB::connection('tenant');
        $db->statement('PRAGMA foreign_keys = OFF'); // doctors and visits are not what these tests are about
        $this->branch = $db->table('branches')->insertGetId(['name' => 'Shiva Main', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->clerk = $this->user(['billing.view', 'billing.create', 'prescriptions.view', 'encounters.view']);
        $this->patient = $db->table('patients')->insertGetId(['patient_number' => 'PT-000001', 'first_name' => 'Asha', 'last_name' => 'Persad',
            'email' => 'asha@example.com', 'branch_id' => $this->branch, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->encounter = $db->table('encounters')->insertGetId(['patient_id' => $this->patient, 'branch_id' => $this->branch,
            'status' => 'completed', 'created_at' => now(), 'updated_at' => now()] + $this->encounterExtras());
        $this->invoice = $db->table('invoices')->insertGetId(['invoice_number' => 'INV-0001', 'patient_id' => $this->patient, 'branch_id' => $this->branch,
            'encounter_id' => $this->encounter, 'status' => 'paid', 'subtotal' => 35000, 'tax_total' => 0, 'discount' => 0, 'total' => 35000,
            'amount_paid' => 35000, 'amount_due' => 0, 'finalized_at' => now(), 'created_by' => $this->clerk->id, 'created_at' => now(), 'updated_at' => now()]);
        $db->table('invoice_items')->insert(['invoice_id' => $this->invoice, 'description' => 'GP consultation', 'quantity' => 1,
            'unit_price' => 35000, 'line_total' => 35000, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    private function encounterExtras(): array
    {
        $cols = DB::connection('tenant')->getSchemaBuilder()->getColumnListing('encounters');
        $extra = [];
        if (in_array('doctor_id', $cols)) $extra['doctor_id'] = $this->clerk->id;
        if (in_array('encounter_number', $cols)) $extra['encounter_number'] = 'ENC-0001';
        if (in_array('encounter_date', $cols)) $extra['encounter_date'] = today();
        return $extra;
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff', 'password' => 'x', 'is_active' => true, 'branch_id' => $this->branch ?? null]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    private function sent(): \Symfony\Component\Mime\Email
    {
        return app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }

    private function sentCount(): int
    {
        return app('mailer')->getSymfonyTransport()->messages()->count();
    }

    public function test_an_invoice_is_emailed_as_a_pdf_in_the_centres_name_and_logged(): void
    {
        app(PatientMailer::class)->sendDocument($this->clerk, 'invoice', $this->invoice, 'Asha@Example.com', 'Thanks for coming in.');
        $m = $this->sent();
        $this->assertSame('asha@example.com', $m->getTo()[0]->getAddress());
        $this->assertSame(['noreply@ttmed.app', 'Shiva Medical Centre'], [$m->getFrom()[0]->getAddress(), $m->getFrom()[0]->getName()]);
        $this->assertSame('frontdesk@shiva.tt', $m->getReplyTo()[0]->getAddress());
        $this->assertSame('Invoice INV-0001 from Shiva Medical Centre', $m->getSubject());
        $this->assertStringContainsString('Thanks for coming in.', $m->getHtmlBody());
        $att = $m->getAttachments()[0];
        $this->assertSame('Invoice-INV-0001.pdf', $att->getFilename());
        $this->assertStringStartsWith('%PDF', $att->getBody());
        $log = DB::connection('tenant')->table('document_emails')->sole();
        $this->assertSame(['invoice', 'sent', 'asha@example.com', 'manual'], [$log->document_type, $log->status, $log->recipient, $log->trigger]);
    }

    public function test_staff_without_the_right_permission_cannot_email_and_drafts_cannot_be_sent(): void
    {
        $nurse = $this->user(['patients.view']);
        try {
            app(PatientMailer::class)->sendDocument($nurse, 'invoice', $this->invoice, 'asha@example.com');
            $this->fail('should refuse');
        } catch (EmailException $e) {
            $this->assertStringContainsString('can\'t email', $e->getMessage());
        }
        DB::connection('tenant')->table('invoices')->where('id', $this->invoice)->update(['status' => 'draft']);
        $this->expectException(EmailException::class);
        app(PatientMailer::class)->sendDocument($this->clerk, 'invoice', $this->invoice, 'asha@example.com');
    }

    public function test_a_prescription_is_sent_exactly_as_issued_and_only_from_the_centres_own_folder(): void
    {
        $dir = app(TenantContext::class)->storagePath('prescriptions');
        mkdir($dir, 0755, true);
        file_put_contents("{$dir}/RX-0001.pdf", '%PDF-1.4 signed prescription bytes');
        $rx = DB::connection('tenant')->table('prescriptions')->insertGetId(['prescription_number' => 'RX-0001', 'patient_id' => $this->patient,
            'encounter_id' => $this->encounter, 'doctor_id' => $this->clerk->id, 'branch_id' => $this->branch, 'status' => 'issued',
            'pdf_path' => "{$dir}/RX-0001.pdf", 'issued_at' => now(), 'issued_by' => $this->clerk->id, 'created_at' => now(), 'updated_at' => now()]);
        app(PatientMailer::class)->sendDocument($this->clerk, 'prescription', $rx, 'asha@example.com');
        $this->assertSame('%PDF-1.4 signed prescription bytes', $this->sent()->getAttachments()[0]->getBody(), 'never rebuilt');

        file_put_contents(sys_get_temp_dir() . '/elsewhere.pdf', 'x');
        DB::connection('tenant')->table('prescriptions')->where('id', $rx)->update(['pdf_path' => sys_get_temp_dir() . '/elsewhere.pdf']);
        $this->expectException(EmailException::class);
        app(PatientMailer::class)->sendDocument($this->clerk, 'prescription', $rx, 'asha@example.com');
    }

    private function checkoutEntry(): QueueEntry
    {
        $id = DB::connection('tenant')->table('queue_entries')->insertGetId(['patient_id' => $this->patient, 'branch_id' => $this->branch,
            'encounter_id' => $this->encounter, 'queue_number' => 1, 'status' => 'completed', 'queue_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
        return QueueEntry::on('tenant')->find($id);
    }

    public function test_checkout_sends_one_thank_you_with_the_next_appointment_instructions_and_invoice(): void
    {
        $db = DB::connection('tenant');
        $db->table('appointments')->insert(['appointment_number' => 'APT-1', 'patient_id' => $this->patient, 'doctor_id' => $this->clerk->id,
            'branch_id' => $this->branch, 'appointment_date' => today()->addDays(14), 'appointment_time' => '09:30:00', 'status' => 'scheduled',
            'created_at' => now(), 'updated_at' => now()]);
        $db->table('encounter_instructions')->insert(['encounter_id' => $this->encounter, 'patient_id' => $this->patient,
            'lines' => json_encode(['Drink plenty of water', 'Rest for two days']), 'created_at' => now(), 'updated_at' => now()]);
        $entry = $this->checkoutEntry();

        $this->assertSame('asha@example.com', app(PatientMailer::class)->afterCheckout($entry, $this->clerk->id));
        $m = $this->sent();
        $this->assertSame('Thank you for visiting Shiva Medical Centre', $m->getSubject());
        $html = $m->getHtmlBody();
        $this->assertStringContainsString(today()->addDays(14)->format('l, j F Y'), $html);
        $this->assertStringContainsString('9:30 AM', $html);
        $this->assertStringContainsString('Drink plenty of water', $html);
        $this->assertStringContainsString('TT$350.00', $html);
        $this->assertSame(['Invoice-INV-0001.pdf'], array_map(fn ($a) => $a->getFilename(), $m->getAttachments()));

        $this->assertNull(app(PatientMailer::class)->afterCheckout($entry, $this->clerk->id), 'only once per visit');
        $this->assertSame(1, $this->sentCount());
    }

    public function test_no_thank_you_without_an_email_or_when_switched_off(): void
    {
        $entry = $this->checkoutEntry();
        app(CentreSettingsService::class)->set('email.checkout_thanks', '0', 'boolean');
        $this->assertNull(app(PatientMailer::class)->afterCheckout($entry));
        app(CentreSettingsService::class)->set('email.checkout_thanks', '1', 'boolean');
        DB::connection('tenant')->table('patients')->where('id', $this->patient)->update(['email' => null]);
        $this->assertNull(app(PatientMailer::class)->afterCheckout($entry));
        $this->assertSame(0, $this->sentCount());
    }

    public function test_the_email_button_fills_in_the_patients_address_and_sends(): void
    {
        Livewire::actingAs($this->clerk, 'tenant')->test(EmailDocument::class, ['type' => 'invoice', 'docId' => $this->invoice])
            ->call('toggle')->assertSet('to', 'asha@example.com')
            ->set('to', 'not-an-email')->call('send')->assertHasErrors('to')
            ->set('to', 'asha@example.com')->call('send')->assertSet('result', 'Sent to asha@example.com.');
        $this->assertSame(1, $this->sentCount());
        Livewire::actingAs($this->user(['patients.view']), 'tenant')->test(EmailDocument::class, ['type' => 'invoice', 'docId' => $this->invoice])
            ->assertDontSee('Email')->call('send')->assertForbidden();
    }
}
