<?php

namespace Tests\Feature\DataImport;

use App\DataImport\ImportEngine;
use App\DataImport\ImportException;
use App\DataImport\ImportTypes;
use App\DataImport\SpreadsheetReader;
use App\DataImport\TemplateBuilder;
use App\Livewire\Tenant\DataImport\DataImportCentre;
use App\Livewire\Tenant\DataImport\DataImportShow;
use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalHistoryEntry;
use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryStock;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    private User $admin;
    private int $branch;
    private Patient $existing;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $this->branch = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = $this->user(['data.import', 'patients.create', 'patients.medical_history', 'inventory.manage', 'purchasing.create', 'services.manage', 'insurance.manage']);
        $this->existing = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Ravi', 'last_name' => 'Singh',
            'date_of_birth' => '1970-05-01', 'id_type' => 'national_id', 'id_number' => '19700501011', 'phone_primary' => '868-555-0101', 'branch_id' => $this->branch, 'is_active' => true]);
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
        $f = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        file_put_contents($f, $content);
        return $this->tmp[] = $f;
    }

    private function engine(): ImportEngine
    {
        return app(ImportEngine::class);
    }

    /** Upload, accept the automatic column matching, and check every row. */
    private function checked(string $type, string $content, array $options = [], ?User $as = null): DataImport
    {
        $as ??= $this->admin;
        $imp = $this->engine()->start($as, $type, $this->csv($content), "{$type}.csv", 'OldSys');
        $imp = $this->engine()->configure($imp, $as, $imp->mapping, $options + ['source_name' => 'OldSys']);
        while ($imp->status === 'checking') $imp = $this->engine()->step($imp, $as);
        return $imp;
    }

    private function imported(DataImport $imp, ?User $as = null): DataImport
    {
        $as ??= $this->admin;
        $imp = $this->engine()->beginImport($imp, $as);
        while ($imp->status === 'importing') $imp = $this->engine()->step($imp, $as);
        return $imp;
    }

    private function row(DataImport $imp, int $line): DataImportRow
    {
        return DataImportRow::where('import_id', $imp->id)->where('line', $line)->firstOrFail();
    }

    private const PATIENTS = "Chart No,Surname,First Name,DOB,Sex,National ID,Mobile,Allergies\n"
        . "C-1,Persad,Rohan,14/02/1979,M,19790214031,868-777-1234,Penicillin; Latex\n"   // 2 new
        . "C-1b,Persad,Rohan,14/02/1979,M,19790214031,,\n"                                // 3 same ID as row 2
        . "C-3,Singh,Ravi,01/05/1970,M,19700501011,,\n"                                   // 4 ID already in TTMed
        . "C-4,Singh,Ravi,01/05/1970,M,,,\n"                                              // 5 looks like existing patient
        . "C-5,Ali,,01/01/1990,M,,,\n"                                                    // 6 no first name
        . "C-6,Khan,Zara,31/02/1990,F,,,\n";                                              // 7 impossible date

    public function test_patient_rows_are_checked_without_writing_anything(): void
    {
        $before = Patient::on('tenant')->count();
        $imp = $this->checked('patients', self::PATIENTS);

        $this->assertSame('review', $imp->status);
        $this->assertSame('legacy_id', array_search('Chart No', $imp->mapping), '"Chart No" matches the old-system ID');
        $this->assertSame('ready', $this->row($imp, 2)->status);
        $this->assertSame('duplicate', $this->row($imp, 3)->status);
        $this->assertStringContainsString('row 2', $this->row($imp, 3)->message);
        $this->assertSame('duplicate', $this->row($imp, 4)->status);
        $this->assertSame($this->existing->id, $this->row($imp, 4)->target_id);
        $this->assertSame('decide', $this->row($imp, 5)->status);
        $this->assertSame($this->existing->id, $this->row($imp, 5)->candidates[0]['id']);
        $this->assertSame('error', $this->row($imp, 6)->status);
        $this->assertStringContainsString('First name', $this->row($imp, 6)->message);
        $this->assertSame('error', $this->row($imp, 7)->status);
        $this->assertSame($before, Patient::on('tenant')->count(), 'checking writes nothing');
    }

    public function test_import_creates_new_patients_links_known_ones_and_never_changes_existing(): void
    {
        $original = $this->existing->fresh()->getAttributes();
        $imp = $this->checked('patients', self::PATIENTS);
        $this->engine()->decide($imp, $this->admin, [$this->row($imp, 5)->id], 'link', $this->existing->id);
        $imp = $this->imported($imp->fresh());

        $this->assertSame('completed', $imp->status);
        $rohan = Patient::on('tenant')->where('id_number', '19790214031')->sole();
        $this->assertSame('imported', $this->row($imp, 2)->status);
        $this->assertSame('+18687771234', $rohan->phone_primary, 'phones are stored ready for SMS and WhatsApp');
        $this->assertSame(['Latex', 'Penicillin'], DB::connection('tenant')->table('patient_allergies')->where('patient_id', $rohan->id)->orderBy('allergen')->pluck('allergen')->all());
        $this->assertSame('linked', $this->row($imp, 5)->status);
        $this->assertSame(2, Patient::on('tenant')->count(), 'only one patient created');
        $this->assertEquals($original, $this->existing->fresh()->getAttributes(), 'the existing patient is untouched');

        // Old-system IDs now point at the right TTMed patients, including the ones that were already here.
        $links = ExternalPatientLink::on('tenant')->pluck('patient_id', 'external_id')->all();
        $this->assertSame($rohan->id, (int) $links['C-1']);
        $this->assertSame($this->existing->id, (int) $links['C-3']);
        $this->assertSame($this->existing->id, (int) $links['C-4']);
    }

    public function test_unreadable_phone_numbers_are_row_errors(): void
    {
        $imp = $this->checked('patients', "Surname,First Name,DOB,Mobile,Country\nBaptiste,Andrea,12/03/1984,call after 5,\nCharles,Nadia,05/06/1992,555-1234,Barbados\n");
        $this->assertSame('error', $this->row($imp, 2)->status);
        $this->assertStringContainsString('not a phone number', $this->row($imp, 2)->message);
        $this->assertSame('ready', $this->row($imp, 3)->status);
        $this->imported($imp);
        $this->assertSame('+12465551234', Patient::on('tenant')->where('last_name', 'Charles')->value('phone_primary'));
    }

    public function test_loading_the_same_patient_file_twice_creates_nobody_new(): void
    {
        $this->imported($this->checked('patients', self::PATIENTS));
        $count = Patient::on('tenant')->count();
        $again = $this->checked('patients', self::PATIENTS);
        $this->assertSame(0, $again->count('ready'));
        $this->assertSame('duplicate', $this->row($again, 2)->status);
        $this->imported($again);
        $this->assertSame($count, Patient::on('tenant')->count());
    }

    public function test_undecided_possible_matches_are_skipped_not_created(): void
    {
        $imp = $this->imported($this->checked('patients', self::PATIENTS));
        $this->assertSame('skipped', $this->row($imp, 5)->status);
        $this->assertSame(1, Patient::on('tenant')->where('last_name', 'Singh')->count());
    }

    public function test_history_matches_patients_and_asks_before_adding_to_existing_history(): void
    {
        $this->imported($this->checked('patients', self::PATIENTS));
        $rohan = Patient::on('tenant')->where('id_number', '19790214031')->sole();
        DB::connection('tenant')->table('patient_conditions')->insert(['patient_id' => $this->existing->id, 'condition_name' => 'Hypertension', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $imp = $this->checked('conditions', "Client ID,Patient No,Condition,ICD10,Status\n"
            . "C-1,,Asthma,,active\n"                    // 2 Rohan has no conditions → ready
            . ",PT-000001,hypertension,,\n"             // 3 already on Ravi's record
            . ",PT-000001,Gout,,\n"                     // 4 Ravi has history → decide
            . "C-1,,Asthma,,\n"                         // 5 repeated
            . "C-404,,Eczema,,\n"                       // 6 unknown patient
            . ",PT-000001,,ZZZ99,\n");                  // 7 bad ICD code

        $this->assertSame('ready', $this->row($imp, 2)->status);
        $this->assertSame($rohan->id, $this->row($imp, 2)->patient_id);
        $this->assertSame('duplicate', $this->row($imp, 3)->status);
        $this->assertSame('decide', $this->row($imp, 4)->status);
        $this->assertSame('existing_history', $this->row($imp, 4)->decision_type);
        $this->assertNull($this->row($imp, 4)->decision);
        $this->assertSame('duplicate', $this->row($imp, 5)->status);
        $this->assertSame('error', $this->row($imp, 6)->status);
        $this->assertStringContainsString('C-404', $this->row($imp, 6)->message);
        $this->assertSame('error', $this->row($imp, 7)->status);

        $this->engine()->decideAll($imp, $this->admin, 'append', $this->existing->id);
        $imp = $this->imported($imp->fresh());
        $this->assertSame(['Gout', 'Hypertension'], DB::connection('tenant')->table('patient_conditions')->where('patient_id', $this->existing->id)->orderBy('condition_name')->pluck('condition_name')->all());
        $this->assertSame(1, DB::connection('tenant')->table('patient_conditions')->where('patient_id', $rohan->id)->count());
    }

    public function test_choosing_skip_for_a_patient_with_history_adds_nothing(): void
    {
        DB::connection('tenant')->table('patient_allergies')->insert(['patient_id' => $this->existing->id, 'allergen' => 'Dust', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $imp = $this->checked('allergies', "patient_number,allergen\nPT-000001,Peanuts\n");
        $this->engine()->decide($imp, $this->admin, [$this->row($imp, 2)->id], 'skip');
        $imp = $this->imported($imp->fresh());
        $this->assertSame('skipped', $this->row($imp, 2)->status);
        $this->assertSame(1, DB::connection('tenant')->table('patient_allergies')->where('patient_id', $this->existing->id)->count());
    }

    public function test_history_row_with_a_number_that_belongs_to_someone_else_is_an_error(): void
    {
        $imp = $this->checked('allergies', "patient_number,last_name,allergen\nPT-000001,Persad,Peanuts\n");
        $this->assertSame('error', $this->row($imp, 2)->status);
        $this->assertStringContainsString('Ravi Singh', $this->row($imp, 2)->message);
    }

    public function test_past_visits_go_to_read_only_external_history(): void
    {
        $imp = $this->imported($this->checked('visits', "patient_number,visit_date,reason,diagnosis,notes\nPT-000001,2023-02-10,BP review,Hypertension,Continue meds\n"));
        $this->assertSame('imported', $this->row($imp, 2)->status);
        $e = ExternalHistoryEntry::on('tenant')->sole();
        $this->assertSame($this->existing->id, (int) $e->patient_id);
        $this->assertStringContainsString('Diagnosis: Hypertension', $e->detail);
        $this->assertSame(0, DB::connection('tenant')->table('encounters')->count(), 'no TTMed consultation is created');
        $again = $this->checked('visits', "patient_number,visit_date,reason\nPT-000001,10/02/2023,BP review\n");
        $this->assertSame('duplicate', $this->row($again, 2)->status);
    }

    public function test_vitals_convert_fahrenheit_and_reject_impossible_readings(): void
    {
        $imp = $this->imported($this->checked('vitals', "patient_number,date,bp,temp,weight,height\nPT-000001,2024-03-01 10:15,130/85,98.6,80,175\nPT-000001,2024-03-02,85/120,,,\n"));
        $v = DB::connection('tenant')->table('vital_signs')->sole();
        $this->assertEquals(37.0, (float) $v->temperature);
        $this->assertEquals(26.1, (float) $v->bmi);
        $this->assertSame('error', $this->row($imp, 3)->status);
    }

    public function test_inventory_items_are_never_updated_and_opening_stock_is_not_doubled(): void
    {
        InventoryItem::on('tenant')->create(['code' => 'GLOVE-M', 'name' => 'Gloves medium', 'unit' => 'box', 'item_type' => 'consumable', 'unit_cost' => 5000, 'is_active' => true]);
        $loc = InventoryLocation::on('tenant')->create(['branch_id' => $this->branch, 'name' => 'Main store', 'type' => 'store', 'is_active' => true]);

        $items = $this->imported($this->checked('inventory_items', "code,name,type,unit_cost\nGLOVE-M,Gloves (changed),consumable,99\nPARA-500,Paracetamol 500mg,medicine,0.10\n"));
        $this->assertSame('duplicate', $this->row($items, 2)->status);
        $glove = InventoryItem::on('tenant')->where('code', 'GLOVE-M')->sole();
        $this->assertSame('Gloves medium', $glove->name);
        $this->assertSame(5000, (int) $glove->unit_cost);
        $this->assertTrue(InventoryItem::on('tenant')->where('code', 'PARA-500')->sole()->track_expiry);

        $stock = "code,quantity,lot,expiry\nPARA-500,1000,L1,12/2030\nPARA-500,50,,\n";
        $s1 = $this->imported($this->checked('opening_stock', $stock, ['location_id' => $loc->id]));
        $this->assertSame('imported', $this->row($s1, 2)->status);
        $this->assertSame('error', $this->row($s1, 3)->status, 'medicines need a lot and expiry');
        $s2 = $this->imported($this->checked('opening_stock', $stock, ['location_id' => $loc->id]));
        $this->assertSame('duplicate', $this->row($s2, 2)->status);
        $this->assertSame(1000, (int) InventoryStock::on('tenant')->sum('quantity'));
    }

    public function test_cancelling_writes_nothing(): void
    {
        $imp = $this->checked('patients', self::PATIENTS);
        $this->engine()->cancel($imp, $this->admin);
        $this->assertSame('cancelled', $imp->fresh()->status);
        $this->assertSame(1, Patient::on('tenant')->count());
        $this->expectException(ImportException::class);
        $this->engine()->beginImport($imp->fresh(), $this->admin);
    }

    public function test_permissions_are_enforced_per_import_type(): void
    {
        $clerk = $this->user(['data.import', 'patients.create']);
        $this->assertTrue(ImportTypes::allowed($clerk, ImportTypes::get('patients')));
        $this->assertFalse(ImportTypes::allowed($clerk, ImportTypes::get('allergies')));
        $this->assertFalse(ImportTypes::allowed($clerk, ImportTypes::get('inventory_items')));
        $this->expectException(ImportException::class);
        $this->engine()->start($clerk, 'allergies', $this->csv("patient_number,allergen\nPT-000001,Dust\n"), 'a.csv');
    }

    public function test_screens_require_the_data_import_permission(): void
    {
        $nurse = $this->user(['patients.view']);
        Livewire::actingAs($nurse, 'tenant')->test(DataImportCentre::class)->assertForbidden();
        $imp = $this->checked('patients', self::PATIENTS);
        Livewire::actingAs($nurse, 'tenant')->test(DataImportShow::class, ['id' => $imp->id])->assertForbidden();
        Livewire::actingAs($this->admin, 'tenant')->test(DataImportShow::class, ['id' => $imp->id])
            ->assertSee('Need a decision')->assertSee('Same person: link')
            ->set('filter', 'ready')->assertSee('Rohan Persad')
            ->set('filter', 'decide')
            ->call('decide', $this->row($imp, 5)->id, 'create')
            ->assertSee('Decision: Different person: import as new');
        $this->assertSame('create', $this->row($imp, 5)->decision);
    }

    public function test_link_decision_only_accepts_a_listed_candidate(): void
    {
        $other = Patient::on('tenant')->create(['patient_number' => 'PT-000050', 'first_name' => 'Other', 'last_name' => 'Person', 'branch_id' => $this->branch, 'is_active' => true]);
        $imp = $this->checked('patients', self::PATIENTS);
        $this->assertSame(0, $this->engine()->decide($imp, $this->admin, [$this->row($imp, 5)->id], 'link', $other->id));
        $this->assertNull($this->row($imp, 5)->decision);
    }

    public function test_excel_files_read_numbers_and_dates_correctly(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        $this->tmp[] = $f;
        $w = new Writer();
        $w->openToFile($f);
        $w->addRow(Row::fromValues(['First Name', 'Last Name', 'DOB', 'National ID', 'Phone']));
        $w->addRow(new Row([Cell::fromValue('Maya'), Cell::fromValue('Lewis'),
            Cell::fromValue(new \DateTimeImmutable('1988-09-23'), (new Style())->setFormat('dd/mm/yyyy')),
            Cell::fromValue(19880923044.0), Cell::fromValue(8685550199)]));
        $w->close();
        $sheet = (new SpreadsheetReader())->read($f, 'people.xlsx');
        $this->assertSame('1988-09-23', (new \App\DataImport\Values())->date('32409', 'DOB'), 'unformatted Excel date serials are understood too');
        $this->assertSame(['First Name' => 'Maya', 'Last Name' => 'Lewis', 'DOB' => '1988-09-23', 'National ID' => '19880923044', 'Phone' => '8685550199'], $sheet['rows'][2]);
    }

    public function test_templates_and_error_report(): void
    {
        $tb = new TemplateBuilder();
        $this->assertStringStartsWith("\xEF\xBB\xBFlegacy_id,title,first_name", $tb->csv(ImportTypes::get('patients')));
        $xlsx = $tb->xlsx(ImportTypes::get('allergies'));
        $this->tmp[] = $xlsx;
        try {
            (new SpreadsheetReader())->read($xlsx, 't.xlsx');
            $this->fail('A blank template has no data rows');
        } catch (ImportException $e) {
            $this->assertStringContainsString('no data rows', $e->getMessage());
        }

        $imp = $this->checked('patients', "first_name,last_name,notes\n=cmd,Smith,x\nAnn,,y\n");
        $report = $this->engine()->report($imp, $this->admin);
        $this->assertStringContainsString("'=cmd", $report, 'formula-looking values are neutralised');
        $problems = $this->engine()->report($imp, $this->admin, 'problems');
        $this->assertStringContainsString('Last name is required', $problems);
        $this->assertStringNotContainsString('Smith', $problems);
    }
}
