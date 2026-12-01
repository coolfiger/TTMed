<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Records\FhirClient;
use App\Integrations\Records\Hl7v2Mapper;
use App\Integrations\Records\RecordFormatException;
use App\Integrations\Records\RecordImporter;
use App\Integrations\Records\RecordSyncService;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\StagedRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class RecordImportTest extends IntegrationTestCase
{
    private function source(array $attrs = []): ExternalRecordSource
    {
        $s = new ExternalRecordSource($attrs + ['kind' => 'ehr', 'name' => 'NWRHA', 'format' => 'fhir_r4', 'transport' => 'upload', 'is_active' => true, 'auto_import' => true]);
        $s->setConnection('tenant');
        $s->save();
        return $s;
    }

    private function bundle(): string
    {
        $p = fn ($id, $given, $family, $dob, $nid, $gender = 'female') => ['resourceType' => 'Patient', 'id' => $id,
            'identifier' => [['type' => ['coding' => [['code' => 'NI']]], 'value' => $nid]],
            'name' => [['use' => 'official', 'given' => [$given], 'family' => $family]], 'gender' => $gender, 'birthDate' => $dob,
            'telecom' => [['system' => 'phone', 'value' => '868-555-1234', 'use' => 'mobile']]];
        $entries = [
            // Same person as the TTMed patient (national ID + DOB), different phone, plus an email TTMed lacks.
            array_merge($p('p1', 'Anita', 'Ramdial', '1985-04-12', '19850412001'),
                ['telecom' => [['system' => 'phone', 'value' => '868-777-0000'], ['system' => 'email', 'value' => 'anita@example.com']]]),
            // New person.
            $p('p2', 'Marcus', 'Joseph', '1990-01-01', '19900101999', 'male'),
            // National ID matches TTMed's Ravi but DOB differs → conflict.
            $p('p3', 'Ravi', 'Persad', '1971-02-02', '19700303555', 'male'),
            ['resourceType' => 'AllergyIntolerance', 'id' => 'a1', 'patient' => ['reference' => 'Patient/p1'], 'code' => ['text' => 'Penicillin'],
             'criticality' => 'high', 'reaction' => [['manifestation' => [['text' => 'Hives']]]]],
            ['resourceType' => 'AllergyIntolerance', 'id' => 'a2', 'patient' => ['reference' => 'Patient/p1'], 'code' => ['text' => 'peanuts']],
            ['resourceType' => 'Condition', 'id' => 'c1', 'subject' => ['reference' => 'Patient/p2'], 'code' => ['coding' => [['display' => 'Type 2 diabetes mellitus']]],
             'clinicalStatus' => ['coding' => [['code' => 'active']]], 'onsetDateTime' => '2019-06-01'],
            ['resourceType' => 'Observation', 'id' => 'o1', 'subject' => ['reference' => 'Patient/p1'], 'effectiveDateTime' => '2026-10-01T09:00:00Z',
             'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => '85354-9']]],
             'component' => [['code' => ['coding' => [['code' => '8480-6']]], 'valueQuantity' => ['value' => 132, 'unit' => 'mmHg']],
                             ['code' => ['coding' => [['code' => '8462-4']]], 'valueQuantity' => ['value' => 84, 'unit' => 'mmHg']]]],
            ['resourceType' => 'Observation', 'id' => 'o2', 'subject' => ['reference' => 'Patient/p1'], 'effectiveDateTime' => '2026-10-01T09:00:00Z',
             'code' => ['coding' => [['code' => '8310-5']]], 'valueQuantity' => ['value' => 100.4, 'code' => '[degF]']],
            ['resourceType' => 'Observation', 'id' => 'o3', 'subject' => ['reference' => 'Patient/p1'], 'effectiveDateTime' => '2026-10-02T08:00:00Z',
             'code' => ['text' => 'HbA1c'], 'valueQuantity' => ['value' => 6.1, 'unit' => '%'], 'referenceRange' => [['text' => '4.0-5.6']]],
            ['resourceType' => 'Encounter', 'id' => 'e1', 'subject' => ['reference' => 'Patient/p1'], 'period' => ['start' => '2026-09-15T10:00:00Z'],
             'class' => ['code' => 'EMER', 'display' => 'Emergency'], 'serviceProvider' => ['display' => 'Port of Spain General']],
            ['resourceType' => 'MedicationStatement', 'id' => 'm1', 'subject' => ['reference' => 'Patient/p2'], 'status' => 'active',
             'medicationCodeableConcept' => ['text' => 'Metformin 500 mg'], 'dosage' => [['text' => '1 tab twice daily']]],
        ];
        return json_encode(['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => array_map(fn ($r) => ['resource' => $r], $entries)]);
    }

    public function test_fhir_bundle_is_staged_matched_and_merged_safely(): void
    {
        $user = $this->user(['integrations.review']);
        $anita = $this->patient(['email' => null]);
        $ravi = $this->patient(['patient_number' => 'PT-R', 'first_name' => 'Ravi', 'last_name' => 'Persad', 'gender' => 'M', 'date_of_birth' => '1970-03-03', 'national_id' => '19700303555']);
        DB::connection('tenant')->table('patient_allergies')->insert(['patient_id' => $anita, 'allergen' => 'Peanuts', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $source = $this->source();

        $batch = app(RecordSyncService::class)->ingestFile($source, $this->bundle(), 'export.json', $user->id);
        $this->assertNotSame('failed', $batch->status, (string) $batch->error);
        $db = DB::connection('tenant');

        // Exact match: linked, empty fields filled, existing phone kept, difference recorded.
        $p1 = StagedRecord::on('tenant')->where('external_id', 'p1')->first();
        $this->assertSame('matched', $p1->match_status);
        $this->assertSame('imported', $p1->status);
        $this->assertSame('anita@example.com', $db->table('patients')->where('id', $anita)->value('email'));
        $this->assertSame('868-555-1234', $db->table('patients')->where('id', $anita)->value('phone_primary'));
        $this->assertArrayHasKey('phone_primary', $p1->differences);

        // New patient created and linked.
        $p2 = StagedRecord::on('tenant')->where('external_id', 'p2')->first();
        $this->assertSame('new', $p2->match_status);
        $this->assertSame('imported', $p2->status);
        $this->assertTrue($db->table('patients')->where('first_name', 'Marcus')->where('national_id', '19900101999')->exists());

        // Conflict waits for a person; TTMed DOB untouched.
        $p3 = StagedRecord::on('tenant')->where('external_id', 'p3')->first();
        $this->assertSame('conflict', $p3->match_status);
        $this->assertSame('pending', $p3->status);
        $this->assertSame('1970-03-03', substr($db->table('patients')->where('id', $ravi)->value('date_of_birth'), 0, 10));

        // Allergies: new one added with provenance, existing "Peanuts" not duplicated.
        $this->assertSame(1, $db->table('patient_allergies')->where('patient_id', $anita)->where('allergen', 'Penicillin')->where('severity', 'severe')->where('external_source_id', $source->id)->count());
        $this->assertSame(1, $db->table('patient_allergies')->where('patient_id', $anita)->whereRaw('LOWER(allergen) = ?', ['peanuts'])->count());
        $this->assertSame('duplicate', StagedRecord::on('tenant')->where('external_id', 'a2')->value('status'));

        // Vitals merged into one reading, °F converted to °C, never attached to a TTMed encounter.
        $v = $db->table('vital_signs')->where('patient_id', $anita)->where('external_source_id', $source->id)->get();
        $this->assertCount(1, $v);
        $this->assertEquals(132, $v[0]->systolic_bp);
        $this->assertEquals(84, $v[0]->diastolic_bp);
        $this->assertEquals(38.0, (float) $v[0]->temperature);
        $this->assertNull($v[0]->encounter_id);

        // Lab result and visit go to read-only external history.
        $this->assertTrue($db->table('external_history_entries')->where('patient_id', $anita)->where('title', 'HbA1c')->exists());
        $this->assertTrue($db->table('external_history_entries')->where('patient_id', $anita)->where('facility', 'Port of Spain General')->exists());

        // New patient's clinical data landed on the new patient.
        $marcus = $db->table('patients')->where('first_name', 'Marcus')->value('id');
        $this->assertTrue($db->table('patient_conditions')->where('patient_id', $marcus)->where('condition_name', 'Type 2 diabetes mellitus')->exists());
        $this->assertTrue($db->table('patient_medications')->where('patient_id', $marcus)->where('medication_name', 'Metformin 500 mg')->where('is_current', true)->exists());

        // Re-sending the same file stages nothing new.
        $again = app(RecordSyncService::class)->ingestFile($source, $this->bundle(), 'export.json', $user->id);
        $this->assertSame(0, $again->counts['staged'] ?? 0);
        $this->assertSame($again->counts['fetched'], $again->counts['unchanged']);
    }

    public function test_reviewer_decision_links_conflict_and_releases_waiting_records(): void
    {
        $user = $this->user(['integrations.review']);
        $ravi = $this->patient(['patient_number' => 'PT-R', 'first_name' => 'Ravi', 'last_name' => 'Persad', 'date_of_birth' => '1970-03-03', 'national_id' => '19700303555']);
        $source = $this->source(['auto_import' => false]);
        $bundle = json_encode(['resourceType' => 'Bundle', 'entry' => [
            ['resource' => ['resourceType' => 'Patient', 'id' => 'p3', 'name' => [['given' => ['Ravi'], 'family' => 'Persad']], 'birthDate' => '1971-02-02',
                'identifier' => [['type' => ['coding' => [['code' => 'NI']]], 'value' => '1970-0303-555']]]],
            ['resource' => ['resourceType' => 'Condition', 'id' => 'c9', 'subject' => ['reference' => 'Patient/p3'], 'code' => ['text' => 'Hypertension']]],
        ]]);
        app(RecordSyncService::class)->ingestFile($source, $bundle, 'b.json', $user->id);

        $p = StagedRecord::on('tenant')->where('resource_type', 'patient')->first();
        $this->assertSame('conflict', $p->match_status);  // formatted national ID normalised and matched; DOB differs
        $this->assertSame($ravi, $p->matched_patient_id);
        $c = StagedRecord::on('tenant')->where('resource_type', 'condition')->first();
        $this->assertSame('pending', $c->status);

        $importer = app(RecordImporter::class);
        $importer->import($c, $user->id);
        $this->assertSame('pending', $c->fresh()->status); // still waiting for its patient
        $this->assertSame('unresolved', $c->fresh()->match_status);

        $importer->import($p, $user->id, 'link', $ravi);
        $this->assertSame('imported', $p->fresh()->status);
        $this->assertSame('imported', $c->fresh()->status);
        $this->assertTrue(DB::connection('tenant')->table('patient_conditions')->where('patient_id', $ravi)->where('condition_name', 'Hypertension')->exists());
        $this->assertSame('1970-03-03', substr(DB::connection('tenant')->table('patients')->where('id', $ravi)->value('date_of_birth'), 0, 10));
    }

    public function test_hl7_v2_adt_with_allergies_diagnoses_and_vitals_via_inbox(): void
    {
        $this->user(['integrations.review']);
        $source = $this->source(['format' => 'hl7_v2', 'transport' => 'inbox', 'name' => 'Clinic EMR', 'kind' => 'emr']);
        $msg = "MSH|^~\\&|EMR|CLINIC|TTMED|TTMED|20261101120000||ADT^A08|MSG001|P|2.5\r"
             . "PID|1||MRN777^^^CLINIC^MR~19881111222^^^TTGOV^NI||Baptiste^Kerry^Ann||19881111|F|||12 Frederick St^^Port of Spain||(868)620-1111\r"
             . "AL1|1|DA|^Sulfa drugs|SV|Rash\r"
             . "DG1|1||I10^Essential hypertension^I10|||F\r"
             . "OBX|1|NM|8867-4^Heart rate^LN||78|/min|||||F|||20261101113000\r"
             . "OBX|2|NM|29463-7^Body weight^LN||154|[lb_av]|||||F|||20261101113000\r"
             . "OBX|3|ST|718-7^Hemoglobin^LN||12.9|g/dL|12-16|N|||F|||20261101090000\r"
             . "MSH|^~\\&|EMR|CLINIC|TTMED|TTMED|20261102120000||ADT^A08|MSG002|P|2.5\r"
             . "PID|1||MRN888^^^CLINIC^MR||Lee^Daniel||19750505|M\r";
        $this->assertCount(2, Hl7v2Mapper::messages($msg));

        $inbox = app(\App\Tenancy\TenantContext::class)->storagePath($source->inboxPath());
        mkdir($inbox, 0777, true);
        file_put_contents($inbox . '/adt.hl7', $msg);
        file_put_contents($inbox . '/broken.hl7', 'not hl7 at all');
        $batch = app(RecordSyncService::class)->sync($source, 'nightly');
        $this->assertNotSame('failed', $batch->status, (string) $batch->error);
        $this->assertFileDoesNotExist($inbox . '/adt.hl7');
        $this->assertCount(1, glob(dirname($inbox) . '/processed/*adt.hl7'));
        $this->assertCount(1, glob(dirname($inbox) . '/failed/*broken.hl7'));
        $this->assertStringContainsString('broken.hl7', $batch->error);

        $db = DB::connection('tenant');
        $kerry = $db->table('patients')->where('first_name', 'Kerry')->first();
        $this->assertSame('Baptiste', $kerry->last_name);
        $this->assertSame('Ann', $kerry->middle_name);
        $this->assertSame('19881111222', $kerry->national_id);
        $this->assertSame('Port of Spain', $kerry->city);
        $this->assertTrue($db->table('patient_allergies')->where('patient_id', $kerry->id)->where('allergen', 'Sulfa drugs')->where('severity', 'severe')->exists());
        $this->assertTrue($db->table('patient_conditions')->where('patient_id', $kerry->id)->where('condition_name', 'Essential hypertension')->exists());
        $v = $db->table('vital_signs')->where('patient_id', $kerry->id)->first();
        $this->assertEquals(78, $v->pulse_rate);
        $this->assertEquals(69.9, (float) $v->weight_kg);
        $this->assertTrue($db->table('external_history_entries')->where('patient_id', $kerry->id)->where('title', 'Hemoglobin')->exists());
        $this->assertTrue($db->table('patients')->where('first_name', 'Daniel')->exists());
    }

    public function test_csv_patient_list(): void
    {
        $user = $this->user(['integrations.review']);
        $this->patient();
        $source = $this->source(['format' => 'csv', 'kind' => 'emr', 'auto_import' => false]);
        $csv = "MRN,First Name,Surname,DOB,Sex,National ID,Phone,Allergies\n"
             . "A1,anita,RAMDIAL,12/04/1985,F,,868 555 1234,Latex; Aspirin\n"
             . "A2,Joel,Mohammed,1999-12-31,M,19991231777,,\n";
        $batch = app(RecordSyncService::class)->ingestFile($source, $csv, 'list.csv', $user->id);
        $this->assertSame('staged', $batch->status);
        $a1 = StagedRecord::on('tenant')->where('external_id', 'A1')->first();
        $this->assertSame('matched', $a1->match_status); // case-insensitive name + DD/MM/YYYY DOB
        $this->assertSame('pending', $a1->status);       // auto-import off
        $this->assertSame(2, StagedRecord::on('tenant')->where('resource_type', 'allergy')->count());
        $this->assertSame('new', StagedRecord::on('tenant')->where('external_id', 'A2')->value('match_status'));
    }

    public function test_same_name_with_different_dob_is_never_auto_created(): void
    {
        $user = $this->user(['integrations.review']);
        $existing = $this->patient(['national_id' => null]);
        $source = $this->source(); // auto-import on
        $bundle = json_encode(['resourceType' => 'Bundle', 'entry' => [
            ['resource' => ['resourceType' => 'Patient', 'id' => 'typo', 'name' => [['given' => ['Anita'], 'family' => 'Ramdial']], 'birthDate' => '1985-04-13']],
        ]]);
        app(RecordSyncService::class)->ingestFile($source, $bundle, 'b.json', $user->id);
        $r = StagedRecord::on('tenant')->where('external_id', 'typo')->first();
        $this->assertSame('possible', $r->match_status);
        $this->assertSame('pending', $r->status);
        $this->assertSame($existing, $r->matched_patient_id);
        $this->assertSame(1, DB::connection('tenant')->table('patients')->where('first_name', 'Anita')->count());
    }

    public function test_bad_files_fail_cleanly(): void
    {
        $user = $this->user(['integrations.review']);
        $batch = app(RecordSyncService::class)->ingestFile($this->source(['format' => 'csv']), "foo,bar\n1,2", 'x.csv', $user->id);
        $this->assertSame('failed', $batch->status);
        $this->assertStringContainsString('first_name', $batch->error);
        $batch = app(RecordSyncService::class)->ingestFile($this->source(), '{"nope": true}', 'x.json', $user->id);
        $this->assertSame('failed', $batch->status);
    }

    public function test_fhir_api_search_with_paging_cursor_and_host_lock(): void
    {
        $this->user(['integrations.review']);
        $source = $this->source(['transport' => 'fhir_api', 'base_url' => 'https://fhir.example.org/r4', 'auth_type' => 'bearer',
            'settings' => ['resource_types' => ['Patient', 'AllergyIntolerance']]]);
        $source->putSecrets(['token' => 'tok123']);
        $source->save();

        $mode = 'first';
        Http::fake(function ($request) use (&$mode) {
            $url = urldecode($request->url());
            if ($mode === 'evil') {
                return Http::response(['resourceType' => 'Bundle', 'entry' => [], 'link' => [['relation' => 'next', 'url' => 'https://evil.example.net/steal']]]);
            }
            if ($mode === 'later') return Http::response(['resourceType' => 'Bundle', 'entry' => []]);
            if (str_contains($url, '/Patient?') && str_contains($url, 'page=2')) {
                return Http::response(['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'x2', 'name' => [['given' => ['Omar'], 'family' => 'Ali']], 'birthDate' => '2003-03-03']]]]);
            }
            if (str_contains($url, '/Patient?')) {
                return Http::response(['resourceType' => 'Bundle', 'entry' => [['resource' => ['resourceType' => 'Patient', 'id' => 'x1', 'name' => [['given' => ['Zara'], 'family' => 'Ali']], 'birthDate' => '2001-01-01']]],
                    'link' => [['relation' => 'next', 'url' => 'https://fhir.example.org/r4/Patient?page=2']]]);
            }
            if (str_contains($url, '/AllergyIntolerance?') && str_contains($url, 'patient=x1')) {
                return Http::response(['resourceType' => 'Bundle', 'entry' => [
                    ['resource' => ['resourceType' => 'AllergyIntolerance', 'id' => 'al-x1', 'patient' => ['reference' => 'Patient/x1'], 'code' => ['text' => 'Shellfish']]]]]);
            }
            return Http::response(['resourceType' => 'Bundle', 'entry' => []]);
        });

        $batch = app(RecordSyncService::class)->sync($source, 'nightly');
        $this->assertNotSame('failed', $batch->status, (string) $batch->error);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer tok123'));
        $db = DB::connection('tenant');
        $this->assertTrue($db->table('patients')->where('first_name', 'Omar')->exists());
        $zara = $db->table('patients')->where('first_name', 'Zara')->value('id');
        $this->assertTrue($db->table('patient_allergies')->where('patient_id', $zara)->where('allergen', 'Shellfish')->exists());
        $this->assertNotNull($source->fresh()->cursor);

        // Next run asks only for changes since the cursor.
        $mode = 'later';
        app(RecordSyncService::class)->sync($source->fresh(), 'nightly');
        Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), '_lastUpdated=gt'));

        // A "next" link to another host is refused.
        $mode = 'evil';
        $b = app(RecordSyncService::class)->sync($source->fresh(), 'nightly');
        $this->assertSame('failed', $b->status);
        $this->assertStringContainsString('different host', $b->error);
    }

    public function test_private_addresses_and_plain_http_are_refused_outside_local(): void
    {
        $this->app['env'] = 'production';
        try {
            FhirClient::assertSafeUrl('https://127.0.0.1/fhir');
            $this->fail('loopback allowed');
        } catch (RecordFormatException $e) {
            $this->assertStringContainsString('private network', $e->getMessage());
        }
        $this->expectException(RecordFormatException::class);
        FhirClient::assertSafeUrl('http://fhir.example.org');
    }
}
