<?php

namespace Database\Seeders;

use App\Models\Tenant\SpecialtyRecord;
use App\Specialties\SpecialtyRegistry;
use Carbon\Carbon;
use Database\Seeders\Tenant\VaccineCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Full demo data for the "Chakra" medical centre: everything the Shiva demo has
 * (branches, staff, patients, a week of visits, labs, imaging, billing, queue,
 * appointments, follow-ups) plus specialist doctors with specialty modules switched on,
 * patients with specialty histories (antenatal, gynae ultrasound, contraception,
 * child growth & vaccines, cardiology, ophthalmology, chronic disease) and charts.
 *
 * Run:  php artisan tenant:seed <centre_code> "Database\Seeders\ChakraDemoSeeder"
 *
 * Every staff login shares ONE randomly generated password, printed at the end of the run.
 * Existing user accounts (e.g. the centre admin created by the platform) are kept.
 * WARNING: clinical, billing and patient data in the centre is replaced.
 */
class ChakraDemoSeeder extends DemoDataSeeder
{
    private ?string $generatedPassword = null;

    /** Specialty modules switched on per staff alias. */
    private const MODULES = [
        'rsharma'   => ['general_practice'],
        'pramlogan' => ['internal_medicine', 'endocrinology'],
        'kali'      => ['cardiology'],
        'sbaptiste' => ['general_practice'],
        'obgyn'     => ['obgyn'],
        'paeds'     => ['paediatrics'],
        'eyes'      => ['ophthalmology'],
    ];

    protected function centreLabel(): string { return 'Chakra Medical Centre'; }
    protected function patientPrefix(): string { return 'CHK'; }

    protected function password(): string
    {
        // Generated per run; never stored in code.
        return $this->generatedPassword ??= 'Chakra-' . Str::password(10, true, true, false);
    }

    protected function branches(): array
    {
        return [
            ['key' => 'MAIN',  'name' => 'Chakra Main — Chaguanas', 'phone' => '868-665-0101', 'email' => 'main@chakra.demo',
             'address' => '45 Main Road, Chaguanas', 'city' => 'Chaguanas', 'is_active' => true, 'is_main' => true],
            ['key' => 'NORTH', 'name' => 'Chakra South — San Fernando', 'phone' => '868-652-0202', 'email' => 'south@chakra.demo',
             'address' => '12 Coffee Street, San Fernando', 'city' => 'San Fernando', 'is_active' => true, 'is_main' => false],
        ];
    }

    /**
     * Aliases on the left are the roles the base demo relies on (lead GP, internist, cardiologist…);
     * the logins are Chakra's own. Emails use the reserved .demo domain so nothing is ever sent.
     */
    protected function staff(): array
    {
        return [
            'rsharma'    => ['Dr. Vishnu Maharaj',     'vmaharaj',  'vmaharaj@chakra.demo',  'tenant.admin',        'Dr.', 'Vishnu',  'Maharaj',   'General Practice',         true,  'MAIN'],
            'pramlogan'  => ['Dr. Nadia Khan',         'nkhan',     'nkhan@chakra.demo',     'tenant.doctor',       'Dr.', 'Nadia',   'Khan',      'Internal Medicine',        true,  'MAIN'],
            'kali'       => ['Dr. Andre Joseph',       'ajoseph',   'ajoseph@chakra.demo',   'tenant.specialist',   'Dr.', 'Andre',   'Joseph',    'Cardiology',               true,  'NORTH'],
            'sbaptiste'  => ['Dr. Melissa Ramsaran',   'mramsaran', 'mramsaran@chakra.demo', 'tenant.doctor',       'Dr.', 'Melissa', 'Ramsaran',  'General Practice',         true,  'NORTH'],
            'obgyn'      => ['Dr. Renee Mohammed',     'rmohammed', 'rmohammed@chakra.demo', 'tenant.specialist',   'Dr.', 'Renee',   'Mohammed',  'Obstetrics & Gynaecology', true,  'MAIN'],
            'paeds'      => ['Dr. Darren Lee Chee',    'dleechee',  'dleechee@chakra.demo',  'tenant.specialist',   'Dr.', 'Darren',  'Lee Chee',  'Paediatrics',              true,  'MAIN'],
            'eyes'       => ['Dr. Sunil Persad',       'spersad',   'spersad@chakra.demo',   'tenant.specialist',   'Dr.', 'Sunil',   'Persad',    'Ophthalmology',            true,  'NORTH'],
            'ksingh'     => ['Nurse Shirvani Rampersad','srampersad','srampersad@chakra.demo','tenant.nurse',       'Ms.', 'Shirvani','Rampersad', null,                       false, 'MAIN'],
            'mthomas'    => ['Nurse Kyle Walcott',     'kwalcott',  'kwalcott@chakra.demo',  'tenant.nurse',        'Mr.', 'Kyle',    'Walcott',   null,                       false, 'NORTH'],
            'amohammed'  => ['Keisha Phillip',         'kphillip',  'kphillip@chakra.demo',  'tenant.receptionist', 'Ms.', 'Keisha',  'Phillip',   null,                       false, 'MAIN'],
            'chernandez' => ['Rohan Boodoo',           'rboodoo',   'rboodoo@chakra.demo',   'tenant.receptionist', 'Mr.', 'Rohan',   'Boodoo',    null,                       false, 'NORTH'],
            'tgomez'     => ['Joanne Ali',             'jali',      'jali@chakra.demo',      'tenant.cashier',      'Ms.', 'Joanne',  'Ali',       null,                       false, 'MAIN'],
            'dcharles'   => ['Brian Lutchman',         'blutchman', 'blutchman@chakra.demo', 'tenant.accountant',   'Mr.', 'Brian',   'Lutchman',  null,                       false, 'MAIN'],
            'manager'    => ['Gail Williams',          'gwilliams', 'gwilliams@chakra.demo', 'tenant.manager',      'Ms.', 'Gail',    'Williams',  null,                       false, 'MAIN'],
        ];
    }

    /** Keep existing user accounts; clear specialty/paediatric data too. */
    protected function resetTables(): array
    {
        $tables = array_values(array_diff(parent::resetTables(), ['users', 'user_roles']));
        return array_merge($tables, ['specialty_records', 'patient_vaccinations', 'pediatric_milestones']);
    }

    protected function truncate(): void
    {
        parent::truncate();

        // Remove this seeder's own accounts from a previous run (other accounts are untouched).
        // Done after the clinical tables are cleared so nothing still references them.
        $schema = DB::connection($this->db)->getSchemaBuilder();
        $schema->disableForeignKeyConstraints();
        $ids = DB::connection($this->db)->table('users')->whereIn('username', array_column($this->staff(), 1))->pluck('id');
        DB::connection($this->db)->table('user_roles')->whereIn('user_id', $ids)->delete();
        DB::connection($this->db)->table('users')->whereIn('id', $ids)->delete();
        $schema->enableForeignKeyConstraints();
    }

    public function run(): void
    {
        parent::run();

        $this->command->info('Adding specialty modules, specialists and specialty histories…');
        (new VaccineCatalogSeeder())->run();
        $this->enableModules();
        $this->seedPregnancy();
        $this->seedGynaecology();
        $this->seedContraception();
        $this->seedChildToddler();
        $this->seedChildPreschool();
        $this->seedCardiology();
        $this->seedOphthalmology();
        $this->seedChronicGp();
        $this->seedInternalMedicine();
        $this->printLogins();
    }

    // ── Setup ────────────────────────────────────────────────────────────────

    private function enableModules(): void
    {
        foreach (self::MODULES as $alias => $modules) {
            DB::connection($this->db)->table('users')->where('id', $this->userIds[$alias])->update([
                'specialty_modules'        => json_encode($modules),
                'pediatric_module_enabled' => $alias === 'paeds',
                'vaccine_module_enabled'   => in_array($alias, ['paeds', 'rsharma', 'sbaptiste'], true),
            ]);
        }
    }

    private int $patientSeq = 100;

    private function patient(string $first, string $last, string $gender, string $dob, string $branchKey = 'MAIN', ?string $ins = null, array $allergies = [], array $conditions = []): int
    {
        $this->patientSeq++;
        $id = DB::connection($this->db)->table('patients')->insertGetId([
            'patient_number'        => 'CHK-' . str_pad($this->patientSeq, 5, '0', STR_PAD_LEFT),
            'first_name'            => $first,
            'last_name'             => $last,
            'gender'                => $gender,
            'date_of_birth'         => $dob,
            'phone_primary'         => '868-' . rand(300, 799) . '-' . rand(1000, 9999),
            'address'               => rand(2, 98) . ' ' . ($branchKey === 'MAIN'
                                            ? ['Caroni Savannah Road', 'Montrose Main Road', 'Ramsaran Street', 'Edinburgh 500'][rand(0, 3)]
                                            : ['Coffee Street', 'Royal Road', 'Cipero Street', 'Gulf View'][rand(0, 3)]),
            'city'                  => $branchKey === 'MAIN' ? 'Chaguanas' : 'San Fernando',
            'country'               => 'Trinidad and Tobago',
            'insurance_provider_id' => $ins ? ($this->insuranceIds[$ins] ?? null) : null,
            'insurance_policy_number' => $ins ? 'POL-' . rand(100000, 999999) : null,
            'registered_by'         => $this->userIds['amohammed'],
            'primary_doctor_id'     => $this->doctorIds['rsharma'],
            'branch_id'             => $this->branchIds[$branchKey],
            'is_active'             => true,
            'is_deceased'           => false,
            'created_at'            => now()->subYears(2),
            'updated_at'            => now(),
        ]);
        foreach ($allergies as $a) {
            DB::connection($this->db)->table('patient_allergies')->insert(['patient_id' => $id, 'allergen' => $a, 'reaction' => 'Rash', 'severity' => 'moderate', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($conditions as $c) {
            DB::connection($this->db)->table('patient_conditions')->insert(['patient_id' => $id, 'condition_name' => $c, 'status' => 'chronic', 'recorded_by' => $this->userIds['rsharma'], 'created_at' => now(), 'updated_at' => now()]);
        }
        return $id;
    }

    /** A completed visit with the given doctor. */
    private function visit(int $patientId, string $doctorAlias, Carbon $at, string $complaint, string $branchKey = 'MAIN'): int
    {
        $at = $at->copy()->setTime(rand(8, 15), [0, 15, 30, 45][rand(0, 3)]);
        return DB::connection($this->db)->table('encounters')->insertGetId([
            'patient_id'        => $patientId,
            'branch_id'         => $this->branchIds[$branchKey],
            'doctor_id'         => $this->doctorIds[$doctorAlias],
            'visit_type'        => 'walk_in',
            'status'            => 'completed',
            'encounter_date'    => $at->format('Y-m-d'),
            'checked_in_at'     => $at,
            'seen_by_nurse_at'  => $at->copy()->addMinutes(10),
            'seen_by_doctor_at' => $at->copy()->addMinutes(25),
            'completed_at'      => $at->copy()->addMinutes(50),
            'checked_in_by'     => $this->userIds['amohammed'],
            'chief_complaint'   => $complaint,
            'created_at'        => $at,
            'updated_at'        => $at,
        ]);
    }

    private function vitals(int $patientId, int $encounterId, Carbon $at, array $v): void
    {
        DB::connection($this->db)->table('vital_signs')->insert(array_merge([
            'patient_id' => $patientId, 'encounter_id' => $encounterId, 'recorded_by' => $this->userIds['ksingh'],
            'recorded_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ], $v));
    }

    /** A signed specialty record, computed and hashed exactly as the app does. */
    private function record(int $patientId, ?int $encounterId, string $doctorAlias, string $module, string $form, array $data, Carbon $at): void
    {
        $m = SpecialtyRegistry::find($module);
        $clean = $m->sanitize($form, $data);
        $computed = $m->compute($form, $clean);
        $doctorUser = $this->userIds[$doctorAlias];
        DB::connection($this->db)->table('specialty_records')->insert([
            'patient_id'          => $patientId,
            'encounter_id'        => $encounterId,
            'module_key'          => $module,
            'form_key'            => $form,
            'form_version'        => 1,
            'data'                => json_encode($clean),
            'computed'            => json_encode($computed),
            'summary'             => $m->summarize($form, $clean, $computed),
            'status'              => 'signed',
            'attending_doctor_id' => $doctorUser,
            'recorded_by'         => $doctorUser,
            'recorded_at'         => $at,
            'signed_by'           => $doctorUser,
            'signed_at'           => $at->copy()->addMinutes(5),
            'content_hash'        => SpecialtyRecord::hashData($clean),
            'created_at'          => $at,
            'updated_at'          => $at,
        ]);
    }

    private static function d(Carbon $c): string { return $c->toDateString(); }

    // ── Obstetrics: a pregnancy at 30 weeks ──────────────────────────────────

    private function seedPregnancy(): void
    {
        $pid = $this->patient('Alicia', 'Ramnarine', 'F', now()->subYears(31)->toDateString(), 'MAIN', 'GDN');
        $lmp = now()->subWeeks(30)->startOfDay();
        $edd = $lmp->copy()->addDays(280);

        $at = $lmp->copy()->addWeeks(10);
        $enc = $this->visit($pid, 'obgyn', $at, 'Booking visit — first pregnancy check');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'history', ['gravida' => 2, 'para' => 1, 'miscarriages' => 0, 'living' => 1, 'previous_cs' => 0, 'menarche_age' => 12, 'lmp' => self::d($lmp), 'cycle_length' => 28, 'cycle_pattern' => 'regular', 'last_screen_date' => self::d(now()->subYears(2)), 'last_screen_result' => 'NILM, HPV negative'], $at);
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'anc_booking', [
            'booking_date' => self::d($at), 'lmp' => self::d($lmp), 'lmp_certain' => 'yes', 'cycle_length' => 28, 'edd_basis' => 'lmp', 'edd_final' => self::d($edd),
            'height_cm' => 162, 'weight_kg' => 64, 'sbp' => 112, 'dbp' => 70, 'urine_protein' => 'neg',
            'blood_group' => 'O', 'rhesus' => 'neg', 'antibodies' => 'neg', 'hb' => 10.6, 'hb_electrophoresis' => 'AA', 'hiv' => 'neg', 'syphilis' => 'neg', 'hbsag' => 'neg', 'rubella' => 'immune', 'urine_culture' => 'neg', 'fasting_glucose' => 4.6,
            'risk_factors' => [], 'aspirin' => 'na', 'care_pathway' => 'low', 'plan' => 'Folic acid and iron. Anti-D pathway (Rh negative). Dating scan booked.',
        ], $at);

        $at = $lmp->copy()->addWeeks(12)->addDays(2);
        $enc = $this->visit($pid, 'obgyn', $at, 'Dating scan');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'ob_us', ['scan_date' => self::d($at), 'scan_type' => 'nt', 'approach' => 'transabdominal', 'fetuses' => 1, 'cardiac_activity' => 'present', 'fhr' => 158, 'ga_weeks' => 12, 'ga_days' => 2, 'crl' => 58, 'nt' => 1.6, 'placenta' => 'posterior', 'impression' => 'Single live intrauterine pregnancy consistent with dates. NT normal.'], $at);

        $at = $lmp->copy()->addWeeks(20)->addDays(3);
        $enc = $this->visit($pid, 'obgyn', $at, 'Anatomy scan');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'ob_us', ['scan_date' => self::d($at), 'scan_type' => 'anatomy', 'approach' => 'transabdominal', 'fetuses' => 1, 'cardiac_activity' => 'present', 'fhr' => 146, 'ga_weeks' => 20, 'ga_days' => 3, 'bpd' => 48, 'hc' => 178, 'ac' => 152, 'fl' => 33, 'placenta' => 'posterior', 'dvp' => 5.1, 'cervical_length' => 38, 'presentation' => 'variable', 'anatomy' => 'No structural anomalies seen.', 'impression' => 'Normal anatomy survey. Growth appropriate.'], $at);

        foreach ([[16, 15, 66.0, 110, 68], [20, 20, 67.5, 114, 70], [24, 24, 69.2, 116, 72], [28, 27, 71.0, 124, 78], [30, 28, 72.1, 138, 88]] as [$w, $sfh, $wt, $s, $di]) {
            $at = $lmp->copy()->addWeeks($w)->addDays(1);
            $enc = $this->visit($pid, 'obgyn', $at, "Antenatal visit {$w} weeks");
            $this->vitals($pid, $enc, $at, ['systolic_bp' => $s, 'diastolic_bp' => $di, 'pulse_rate' => 84, 'weight_kg' => $wt, 'height_cm' => 162]);
            $this->record($pid, $enc, 'obgyn', 'obgyn', 'anc_visit', [
                'visit_date' => self::d($at), 'edd' => self::d($edd), 'weight_kg' => $wt, 'sbp' => $s, 'dbp' => $di,
                'urine_protein' => $w === 30 ? 'trace' : 'neg', 'urine_glucose' => 'neg', 'sfh_cm' => $sfh,
                'lie' => 'longitudinal', 'presentation' => $w >= 28 ? 'cephalic' : 'unsure', 'fhr' => rand(135, 150), 'fetal_movements' => $w >= 20 ? 'normal' : 'not_yet', 'oedema' => $w === 30 ? 'ankle' : 'none',
                'plan' => $w === 30 ? 'BP borderline, SFH 2 cm below dates. Growth scan and repeat BP in 1 week; PET bloods.' : 'Routine. Continue supplements.',
            ], $at);
        }

        $at = $lmp->copy()->addWeeks(28)->addDays(4);
        $enc = $this->visit($pid, 'obgyn', $at, 'Growth scan');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'ob_us', ['scan_date' => self::d($at), 'scan_type' => 'growth', 'approach' => 'transabdominal', 'fetuses' => 1, 'cardiac_activity' => 'present', 'fhr' => 142, 'ga_weeks' => 28, 'ga_days' => 4, 'bpd' => 72, 'hc' => 262, 'ac' => 236, 'fl' => 53, 'efw_centile' => '10-90', 'afi' => 13.5, 'placenta' => 'posterior', 'presentation' => 'cephalic', 'ua_pi' => 0.95, 'ua_edf' => 'present', 'impression' => 'Growth on the 25th centile. Liquor and Doppler normal.'], $at);
    }

    // ── Gynaecology: postmenopausal bleeding work-up ─────────────────────────

    private function seedGynaecology(): void
    {
        $pid = $this->patient('Natasha', 'Bissessar', 'F', now()->subYears(56)->toDateString(), 'MAIN', 'SAG', [], ['Hypertension']);

        $at = now()->subMonths(13);
        $enc = $this->visit($pid, 'obgyn', $at, 'Annual gynae review');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'gyn_us', ['scan_date' => self::d($at), 'approach' => 'transvaginal', 'indication' => 'Routine review', 'menopausal' => 'post', 'chaperone_present' => 'yes', 'chaperone_name' => 'Nurse S. Rampersad', 'uterus_position' => 'av', 'uterus_l' => 62, 'uterus_ap' => 34, 'uterus_w' => 40, 'myometrium' => 'homogeneous', 'endometrium_mm' => 3.2, 'endometrium_pattern' => 'thin', 'ro_seen' => 'yes', 'ro_l' => 22, 'ro_w' => 14, 'ro_h' => 12, 'lo_seen' => 'yes', 'lo_l' => 21, 'lo_w' => 13, 'lo_h' => 12, 'free_fluid' => 'none', 'impression' => 'Normal postmenopausal pelvis.'], $at);
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'cervical', ['test_date' => self::d($at), 'test_type' => 'cotest', 'hpv' => 'neg', 'cytology' => 'nilm', 'next_due' => self::d($at->copy()->addYears(5))], $at);

        $at = now()->subDays(12);
        $enc = $this->visit($pid, 'obgyn', $at, 'Postmenopausal bleeding x 2 episodes');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'gyn_us', [
            'scan_date' => self::d($at), 'approach' => 'ta_tv', 'indication' => 'Postmenopausal bleeding', 'menopausal' => 'post', 'chaperone_present' => 'yes', 'chaperone_name' => 'Nurse S. Rampersad',
            'uterus_position' => 'av', 'uterus_l' => 68, 'uterus_ap' => 38, 'uterus_w' => 44, 'myometrium' => 'heterogeneous',
            'fibroids' => [['location' => 'posterior', 'figo' => 4, 'd1' => 18, 'd2' => 15, 'd3' => 14]],
            'endometrium_mm' => 6.5, 'endometrium_pattern' => 'irregular', 'endometrial_lesion' => 'polyp', 'iud' => 'none',
            'ro_seen' => 'yes', 'ro_l' => 23, 'ro_w' => 15, 'ro_h' => 13,
            'lo_seen' => 'yes', 'lo_l' => 48, 'lo_w' => 40, 'lo_h' => 36,
            'adnexal' => [['side' => 'left', 'type' => 'unilocular', 'max_mm' => 42, 'colour_score' => '2', 'orads' => 3]],
            'free_fluid' => 'none', 'impression' => 'Thickened endometrium (6.5 mm) with suspected polyp. Left adnexal cyst, O-RADS 3.', 'recommendation' => 'Endometrial sampling / hysteroscopy. Repeat pelvic US in 8–12 weeks.',
        ], $at);
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'gyn_procedure', ['procedure_date' => self::d($at), 'procedure' => 'endometrial_biopsy', 'indication' => 'PMB with endometrium 6.5 mm', 'consent' => 'written', 'anaesthesia' => 'none', 'findings' => 'Pipelle sample obtained, adequate.', 'specimens' => 'Endometrial biopsy to histology', 'plan' => 'Review with histology in 2 weeks.'], $at);
    }

    // ── Contraception: DMPA then LNG-IUS ─────────────────────────────────────

    private function seedContraception(): void
    {
        $pid = $this->patient('Kezia', 'Charles', 'F', now()->subYears(27)->toDateString(), 'NORTH', 'GDN');
        $at = now()->subMonths(9);
        $enc = $this->visit($pid, 'obgyn', $at, 'Contraception — injection', 'MAIN');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'contraception', ['action' => 'start', 'method' => 'dmpa', 'start_date' => self::d($at), 'ukmec' => 1, 'pregnancy_excluded' => 'test', 'sbp' => 112, 'dbp' => 72, 'bmi' => 23.4, 'counselling' => ['efficacy', 'side_effects', 'missed', 'sti']], $at);

        $at = now()->subMonths(2);
        $enc = $this->visit($pid, 'obgyn', $at, 'Switch to hormonal IUD', 'MAIN');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'contraception', ['action' => 'insert', 'method' => 'lng_ius', 'start_date' => self::d($at), 'ukmec' => 1, 'pregnancy_excluded' => 'yes', 'counselling' => ['efficacy', 'side_effects', 'risks', 'leaflet'], 'device' => 'LNG-IUS 52 mg', 'lot' => 'TU' . rand(10000, 99999), 'expiry' => self::d(now()->addYears(2)), 'consent' => 'written', 'chaperone' => 'Nurse S. Rampersad', 'analgesia' => 'Lidocaine gel', 'sound_cm' => 7.5, 'threads_cm' => 3, 'ease' => 'easy', 'next_due' => self::d($at->copy()->addWeeks(6))], $at);

        $at = now()->subWeeks(1);
        $enc = $this->visit($pid, 'obgyn', $at, 'IUD check', 'MAIN');
        $this->record($pid, $enc, 'obgyn', 'obgyn', 'gyn_us', ['scan_date' => self::d($at), 'approach' => 'transvaginal', 'indication' => 'IUD position check', 'menopausal' => 'pre', 'cycle_day' => 9, 'chaperone_present' => 'yes', 'chaperone_name' => 'Nurse S. Rampersad', 'uterus_position' => 'av', 'endometrium_mm' => 5, 'endometrium_pattern' => 'echogenic', 'iud' => 'correct', 'ro_seen' => 'yes', 'ro_l' => 30, 'ro_w' => 20, 'ro_h' => 18, 'ro_afc' => 9, 'ro_dominant' => 12, 'lo_seen' => 'yes', 'lo_l' => 29, 'lo_w' => 19, 'lo_h' => 17, 'lo_afc' => 8, 'free_fluid' => 'small', 'impression' => 'IUD correctly sited in the fundus. Normal ovaries.'], $at);
    }

    // ── Children: growth charts, vaccines, milestones ────────────────────────

    /** WHO-median-ish growth for boys/girls by age in months (weight kg, length cm, head cm). */
    private function growthPoint(int $months, bool $girl, float $shift = 0.0): array
    {
        $w = $girl ? [0 => 3.2, 1 => 4.2, 2 => 5.1, 4 => 6.4, 6 => 7.3, 9 => 8.2, 12 => 8.9, 18 => 10.2, 24 => 11.5, 36 => 13.9, 48 => 16.1, 56 => 17.4]
                   : [0 => 3.3, 1 => 4.5, 2 => 5.6, 4 => 7.0, 6 => 7.9, 9 => 8.9, 12 => 9.6, 18 => 10.9, 24 => 12.2, 36 => 14.3, 48 => 16.3, 56 => 17.6];
        $h = $girl ? [0 => 49.1, 1 => 53.7, 2 => 57.1, 4 => 62.1, 6 => 65.7, 9 => 70.1, 12 => 74.0, 18 => 80.7, 24 => 86.4, 36 => 95.1, 48 => 102.7, 56 => 107.5]
                   : [0 => 49.9, 1 => 54.7, 2 => 58.4, 4 => 63.9, 6 => 67.6, 9 => 72.0, 12 => 75.7, 18 => 82.3, 24 => 87.8, 36 => 96.1, 48 => 103.3, 56 => 108.0];
        $hc = $girl ? [0 => 33.9, 1 => 36.5, 2 => 38.3, 4 => 40.6, 6 => 42.2, 9 => 43.8, 12 => 44.9, 18 => 46.2, 24 => 47.2, 36 => 48.5]
                    : [0 => 34.5, 1 => 37.3, 2 => 39.1, 4 => 41.6, 6 => 43.3, 9 => 44.9, 12 => 46.1, 18 => 47.4, 24 => 48.3, 36 => 49.5];
        return [round($w[$months] * (1 + $shift), 1), round($h[$months] * (1 + $shift / 3), 1), isset($hc[$months]) ? round($hc[$months] * (1 + $shift / 4), 1) : null];
    }

    private function growthVisits(int $pid, Carbon $dob, array $months, bool $girl, float $shift): void
    {
        foreach ($months as $mo) {
            $at = $dob->copy()->addMonths($mo)->addDays(3);
            if ($at->isFuture()) continue;
            [$w, $h, $hc] = $this->growthPoint($mo, $girl, $shift);
            $enc = $this->visit($pid, 'paeds', $at, $mo === 0 ? 'Newborn check' : "Well-child visit — {$mo} months");
            $this->vitals($pid, $enc, $at, ['weight_kg' => $w, 'height_cm' => $h, 'head_circumference_cm' => $hc, 'temperature' => 36.8, 'pulse_rate' => $mo < 12 ? 130 : 105, 'bmi' => round($w / (($h / 100) ** 2), 1)]);
            if ($mo > 0) {
                $this->record($pid, $enc, 'paeds', 'paediatrics', 'well_child', ['visit_date' => self::d($at), 'age_months' => $mo, 'weight_kg' => $w, 'height_cm' => $h, 'hc_cm' => $hc, 'feeding' => $mo < 6 ? 'breast' : ($mo < 12 ? 'mixed' : 'family_diet'), 'immunisations' => 'yes', 'vision' => 'normal', 'hearing' => 'normal', 'dental' => $mo >= 12 ? 'seen' : null, 'guidance' => $mo < 12 ? ['safe_sleep', 'car_seat', 'nutrition'] : ['water', 'screen_time', 'reading']], $at);
            }
            if (in_array($mo, [12, 24, 36, 48], true)) {
                DB::connection($this->db)->table('pediatric_milestones')->insert([
                    'patient_id' => $pid, 'encounter_id' => $enc, 'recorded_by' => $this->userIds['paeds'], 'age_months' => $mo,
                    'gross_motor' => ['12' => 'Pulls to stand, cruising', '24' => 'Runs, kicks a ball', '36' => 'Pedals tricycle', '48' => 'Hops on one foot'][(string) $mo],
                    'fine_motor' => ['12' => 'Pincer grip', '24' => 'Stacks 6 blocks', '36' => 'Copies a circle', '48' => 'Draws a person (3 parts)'][(string) $mo],
                    'language_communication' => ['12' => '2–3 words', '24' => 'Two-word phrases', '36' => 'Short sentences', '48' => 'Tells a story'][(string) $mo],
                    'social_emotional' => ['12' => 'Waves bye-bye', '24' => 'Parallel play', '36' => 'Takes turns', '48' => 'Cooperative play'][(string) $mo],
                    'developmental_concerns' => false, 'recorded_at' => $at, 'created_at' => $at, 'updated_at' => $at,
                ]);
                $this->record($pid, $enc, 'paeds', 'paediatrics', 'development', ['screen_date' => self::d($at), 'age_months' => $mo, 'corrected' => 'no', 'gross_motor' => 'on_track', 'fine_motor' => 'on_track', 'language' => $mo === 24 && $girl === false ? 'monitor' : 'on_track', 'social' => 'on_track', 'problem_solving' => 'on_track', 'regression' => 'no', 'autism_concern' => 'no'], $at);
            }
        }
    }

    private function vaccinate(int $pid, Carbon $dob, ?int $skipAfterWeeks = null): void
    {
        $defs = DB::connection($this->db)->table('vaccine_dose_definitions')->get();
        $ageWeeks = $dob->diffInWeeks(now());
        foreach ($defs as $d) {
            if ($d->reference !== 'dob' || $d->reference_weeks > $ageWeeks) continue;
            if ($skipAfterWeeks !== null && $d->reference_weeks > $skipAfterWeeks) continue; // leave later doses overdue
            DB::connection($this->db)->table('patient_vaccinations')->insert([
                'patient_id' => $pid, 'vaccine_catalog_id' => $d->vaccine_catalog_id, 'vaccine_dose_definition_id' => $d->id,
                'dose_number' => $d->dose_number, 'branch_id' => $this->branchIds['MAIN'], 'administered_by' => $this->userIds['ksingh'],
                'administered_on' => $dob->copy()->addWeeks($d->reference_weeks)->addDays(2)->toDateString(),
                'lot_number' => 'L' . rand(1000, 9999), 'site' => 'Left thigh', 'route' => 'IM', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function seedChildToddler(): void
    {
        $dob = now()->subMonths(26)->startOfDay();
        $pid = $this->patient('Aarav', 'Singh', 'M', $dob->toDateString(), 'MAIN', 'SAG');
        $this->growthVisits($pid, $dob, [0, 1, 2, 4, 6, 9, 12, 18, 24], false, -0.04);
        $this->vaccinate($pid, $dob, 65); // MMR dose 2 / boosters after ~15 months left due
        $at = now()->subDays(20);
        $enc = $this->visit($pid, 'paeds', $at, 'Fever 2 days, reduced feeding');
        $this->vitals($pid, $enc, $at, ['temperature' => 38.9, 'pulse_rate' => 150, 'respiratory_rate' => 34, 'oxygen_saturation' => 97, 'weight_kg' => 11.8]);
        $this->record($pid, $enc, 'paeds', 'paediatrics', 'febrile_child', ['age_months' => 25, 'temp' => 38.9, 'hr' => 150, 'rr' => 34, 'spo2' => 97, 'crt_s' => 2, 'amber' => ['poor_feeding', 'reduced_activity'], 'plan' => 'Likely viral URTI. Fluids, paracetamol by weight. Safety-net: return if non-blanching rash, lethargy or not drinking.'], $at);
    }

    private function seedChildPreschool(): void
    {
        $dob = now()->subMonths(56)->startOfDay();
        $pid = $this->patient('Zara', 'Mohammed', 'F', $dob->toDateString(), 'NORTH', 'GDN', ['Peanuts']);
        $this->growthVisits($pid, $dob, [0, 2, 6, 12, 18, 24, 36, 48, 56], true, 0.10);
        $this->vaccinate($pid, $dob);
        foreach ([[now()->subMonths(8), 'yes', 'yes', 2], [now()->subMonths(2), 'no', 'no', 0]] as [$at, $day, $night, $ex]) {
            $enc = $this->visit($pid, 'paeds', $at, 'Asthma review');
            $this->record($pid, $enc, 'paeds', 'paediatrics', 'asthma', ['review_on' => self::d($at), 'day_symptoms' => $day, 'night_waking' => $night, 'reliever' => $day, 'activity_limit' => 'no', 'exacerbations' => $ex, 'spacer' => 'good', 'action_plan' => 'yes', 'smoke_exposure' => 'no', 'plan' => $day === 'yes' ? 'Start low-dose ICS via spacer. Review 6 weeks.' : 'Well controlled. Continue ICS.'], $at);
        }
    }

    // ── Cardiology: heart failure with improving EF ──────────────────────────

    private function seedCardiology(): void
    {
        $pid = $this->patient('Winston', 'Baptiste', 'M', now()->subYears(67)->toDateString(), 'NORTH', 'SAG', [], ['Heart failure', 'Atrial fibrillation', 'Hypertension']);
        $at = now()->subMonths(10);
        $enc = $this->visit($pid, 'kali', $at, 'Breathlessness and ankle swelling', 'NORTH');
        $this->record($pid, $enc, 'kali', 'cardiology', 'ecg', ['ecg_date' => self::d($at), 'rhythm' => 'af', 'rate' => 112, 'qrs' => 98, 'qt' => 360, 'axis' => -10, 'findings' => ['lvh'], 'interpretation' => 'Atrial fibrillation with fast ventricular response, LVH voltage.'], $at);
        $this->record($pid, $enc, 'kali', 'cardiology', 'echo', ['echo_date' => self::d($at), 'type' => 'tte', 'lvef' => 32, 'lvedd' => 62, 'wall_motion' => 'global', 'diastolic' => 'g2', 'tapse' => 15, 'pasp' => 42, 'valves' => [['valve' => 'mitral', 'lesion' => 'regurgitation', 'severity' => 'moderate']], 'pericardium' => 'normal', 'conclusion' => 'Dilated LV with severely reduced systolic function. Functional moderate MR.'], $at);
        $this->record($pid, $enc, 'kali', 'cardiology', 'af_risk', ['chf' => 'yes', 'htn' => 'yes', 'age_band' => '65_74', 'dm' => 'no', 'stroke' => 'no', 'vascular' => 'no', 'sex' => 'm', 'hb_htn' => 'no', 'hb_renal' => 'no', 'hb_liver' => 'no', 'hb_stroke' => 'no', 'hb_bleed' => 'no', 'hb_inr' => 'no', 'hb_elderly' => 'yes', 'hb_drugs' => 'no', 'hb_alcohol' => 'no', 'decision' => 'doac'], $at);
        foreach ([[10, 86.4, 4, 3, 6800, ['diuretic', 'beta_blocker']], [6, 82.1, 3, 2, 2900, ['diuretic', 'beta_blocker', 'arni_acei_arb', 'mra']], [2, 80.3, 2, 2, 950, ['diuretic', 'beta_blocker', 'arni_acei_arb', 'mra', 'sglt2i']]] as [$mo, $wt, $k, $nyha, $bnp, $gdmt]) {
            $at = now()->subMonths($mo)->addDays(2);
            $enc = $this->visit($pid, 'kali', $at, 'Heart failure clinic', 'NORTH');
            $this->vitals($pid, $enc, $at, ['systolic_bp' => 118 + $mo, 'diastolic_bp' => 74, 'pulse_rate' => 70 + $mo * 2, 'weight_kg' => $wt]);
            $this->record($pid, $enc, 'kali', 'cardiology', 'hf_review', ['review_on' => self::d($at), 'weight_kg' => $wt, 'dry_weight' => 80, 'nyha' => $nyha, 'sbp' => 118 + $mo, 'hr' => 70 + $mo * 2, 'potassium' => 4.3 + $k / 10, 'creatinine' => 102, 'ntprobnp' => $bnp, 'gdmt' => $gdmt, 'plan' => 'Titrate guideline-directed therapy.'], $at);
            $this->record($pid, $enc, 'kali', 'cardiology', 'assessment', ['assess_date' => self::d($at), 'symptoms' => $mo > 4 ? ['dyspnoea', 'oedema'] : ['palpitations'], 'nyha' => $nyha, 'ccs' => 0, 'sbp' => 118 + $mo, 'dbp' => 74, 'hr' => 70 + $mo * 2, 'rr' => 16, 'spo2' => 96, 'weight_kg' => $wt, 'height_cm' => 176, 'rhythm' => 'irregular', 'oedema_grade' => $mo > 4 ? 'shin' : 'none'], $at);
        }
        $at = now()->subMonths(1);
        $enc = $this->visit($pid, 'kali', $at, 'Repeat echo', 'NORTH');
        $this->record($pid, $enc, 'kali', 'cardiology', 'echo', ['echo_date' => self::d($at), 'type' => 'tte', 'lvef' => 44, 'lvedd' => 58, 'wall_motion' => 'global', 'diastolic' => 'g1', 'tapse' => 18, 'pasp' => 32, 'valves' => [['valve' => 'mitral', 'lesion' => 'regurgitation', 'severity' => 'mild']], 'pericardium' => 'normal', 'conclusion' => 'LV function improved on therapy (EF 44%).'], $at);
    }

    // ── Ophthalmology: diabetic with glaucoma suspect ────────────────────────

    private function seedOphthalmology(): void
    {
        $pid = $this->patient('Gloria', 'Thomas', 'F', now()->subYears(63)->toDateString(), 'NORTH', 'GDN', ['Sulfa drugs'], ['Type 2 diabetes']);
        foreach ([[18, 22, 23, 0.5, 0.55, '6/9', '6/12'], [12, 24, 25, 0.55, 0.6, '6/9', '6/12'], [6, 26, 27, 0.6, 0.65, '6/12', '6/18'], [1, 19, 20, 0.6, 0.65, '6/9', '6/12']] as [$mo, $iopR, $iopL, $cdrR, $cdrL, $vaR, $vaL]) {
            $at = now()->subMonths($mo);
            $enc = $this->visit($pid, 'eyes', $at, 'Eye review', 'NORTH');
            $this->record($pid, $enc, 'eyes', 'ophthalmology', 'eye_exam', ['exam_date' => self::d($at), 'complaint' => 'Diabetic eye review', 'iop_method' => 'gat', 'pupils' => 'normal', 'motility' => 'full', 'dilated' => 'yes',
                'od_va_best' => $vaR, 'od_iop' => $iopR, 'od_ac' => 'deep_quiet', 'od_lens' => 'early_cataract', 'od_cdr' => $cdrR, 'od_macula' => 'Scattered microaneurysms',
                'os_va_best' => $vaL, 'os_iop' => $iopL, 'os_ac' => 'deep_quiet', 'os_lens' => 'early_cataract', 'os_cdr' => $cdrL, 'os_macula' => 'Dot haemorrhages',
                'plan' => $mo === 1 ? 'IOP controlled on latanoprost.' : 'Monitor.'], $at);
            $this->record($pid, $enc, 'eyes', 'ophthalmology', 'glaucoma', ['review_on' => self::d($at), 'diagnosis' => $mo >= 12 ? 'suspect' : 'poag', 'gonioscopy' => 'open',
                'od_iop' => $iopR, 'od_target' => 21, 'od_cdr' => $cdrR, 'od_md' => -1.5 - (18 - $mo) / 10, 'od_rnfl' => 92 - (18 - $mo), 'od_cct' => 540,
                'os_iop' => $iopL, 'os_target' => 21, 'os_cdr' => $cdrL, 'os_md' => -2.8 - (18 - $mo) / 8, 'os_rnfl' => 85 - (18 - $mo), 'os_cct' => 535,
                'drops' => $mo <= 6 ? 'Latanoprost 0.005% nocte both eyes' : 'None', 'adherence' => 'good', 'progression' => $mo === 6 ? 'suspected' : 'stable'], $at);
        }
        $at = now()->subMonths(1);
        $this->record($pid, null, 'eyes', 'ophthalmology', 'dr_grading', ['grade_date' => self::d($at), 'method' => 'photo', 'od_dr' => 2, 'od_dme' => 'none', 'od_treated' => 'no', 'os_dr' => 2, 'os_dme' => 'non_central', 'os_treated' => 'no', 'plan' => 'Moderate NPDR both eyes; OS non-central DME. Review 3 months; optimise HbA1c and BP.'], $at);
        $this->record($pid, null, 'eyes', 'ophthalmology', 'refraction', ['ref_date' => self::d($at), 'method' => 'subjective', 'od_sph' => 1.25, 'od_cyl' => -0.5, 'od_axis' => 90, 'od_add' => 2.5, 'od_va' => '6/9', 'os_sph' => 1.5, 'os_cyl' => -0.75, 'os_axis' => 85, 'os_add' => 2.5, 'os_va' => '6/12', 'pd' => 62, 'rx_type' => 'varifocal'], $at);
    }

    // ── General practice: diabetes & hypertension follow-up ──────────────────

    private function seedChronicGp(): void
    {
        $pid = $this->patient('Ravi', 'Lutchman', 'M', now()->subYears(58)->toDateString(), 'MAIN', 'SAG', [], ['Type 2 diabetes', 'Hypertension']);
        foreach ([[12, 158, 98, 8.9, 96], [9, 148, 92, 8.1, 94], [6, 142, 88, 7.4, 92.5], [3, 134, 84, 7.0, 91], [0, 128, 80, 6.7, 90]] as [$mo, $s, $di, $a1c, $wt]) {
            $at = $mo === 0 ? now()->subDays(5) : now()->subMonths($mo);
            $enc = $this->visit($pid, 'rsharma', $at, 'Diabetes & BP review');
            $this->vitals($pid, $enc, $at, ['systolic_bp' => $s, 'diastolic_bp' => $di, 'pulse_rate' => 78, 'weight_kg' => $wt, 'height_cm' => 172, 'bmi' => round($wt / 1.72 ** 2, 1), 'blood_glucose' => round($a1c * 1.1, 1), 'blood_glucose_timing' => 'fasting']);
            $this->record($pid, $enc, 'rsharma', 'general_practice', 'chronic_review', ['review_date_done' => self::d($at), 'conditions' => ['htn', 'dm2', 'dyslipid'], 'sbp' => $s, 'dbp' => $di, 'hr' => 78, 'weight_kg' => $wt, 'height_cm' => 172, 'waist_cm' => 104 - (12 - $mo) / 2, 'hba1c' => $a1c, 'fbg' => round($a1c * 1.1, 1), 'ldl' => 2.9 - (12 - $mo) / 20, 'creatinine' => 96, 'uacr' => 2.1, 'foot_check' => 'low', 'retinal_screen' => self::d(now()->subMonths(4)), 'smoking' => 'ex', 'adherence' => $mo > 6 ? 'partial' : 'good', 'assessment' => 'Improving control.', 'plan' => 'Continue metformin/amlodipine. Diet & exercise.'], $at);
        }
        $at = now()->subMonths(6);
        $this->record($pid, null, 'rsharma', 'general_practice', 'audit_c', ['q1' => 2, 'q2' => 1, 'q3' => 1, 'sex' => 'm', 'brief_intervention' => 'Discussed safe limits.'], $at);
        $this->record($pid, null, 'rsharma', 'general_practice', 'mood_screen', ['phq1' => 0, 'phq2' => 1, 'gad1' => 1, 'gad2' => 0], $at);
        $this->record($pid, null, 'rsharma', 'general_practice', 'preventive', ['check_date' => self::d($at), 'colorectal' => 'due', 'prostate' => 'discussed', 'lipids' => 'up_to_date', 'diabetes' => 'up_to_date', 'hiv_sti' => 'declined', 'vaccines_due' => ['flu', 'pneumo'], 'activity' => 'some', 'diet' => 'fair', 'advice' => 'FIT test requested. Flu vaccine given.'], $at);
    }

    // ── Internal medicine: elderly multimorbidity ────────────────────────────

    private function seedInternalMedicine(): void
    {
        $pid = $this->patient('Patricia', 'Joseph', 'F', now()->subYears(77)->toDateString(), 'MAIN', 'GDN', ['Penicillin'], ['CKD stage 3', 'Type 2 diabetes', 'Osteoarthritis']);
        $at = now()->subMonths(3);
        $enc = $this->visit($pid, 'pramlogan', $at, 'Medication review, dizziness');
        $this->record($pid, $enc, 'pramlogan', 'internal_medicine', 'charlson', ['age' => 77, 'one' => ['dm', 'cpd'], 'two' => ['renal'], 'three' => [], 'six' => []], $at);
        $this->record($pid, $enc, 'pramlogan', 'internal_medicine', 'med_rec', ['source' => 'pill_bottles', 'medications' => [
            ['drug' => 'Metformin', 'dose' => '500 mg BD', 'action' => 'change', 'reason' => 'eGFR 41 — reduce'],
            ['drug' => 'Amlodipine', 'dose' => '10 mg OD', 'action' => 'continue'],
            ['drug' => 'Diclofenac', 'dose' => '50 mg TDS', 'action' => 'stop', 'reason' => 'CKD — NSAID'],
            ['drug' => 'Paracetamol', 'dose' => '1 g QDS PRN', 'action' => 'start', 'reason' => 'Analgesia'],
        ], 'flags' => ['renal_dose', 'high_risk']], $at);
        foreach ([[3, 22, 95, 0, 104, 92, 37.4], [2, 18, 97, 0, 128, 84, 36.8]] as [$mo, $rr, $sp, $o2, $sbp, $hr, $t]) {
            $at2 = now()->subMonths($mo);
            $this->record($pid, $enc, 'pramlogan', 'internal_medicine', 'observations', ['sbp' => $sbp, 'dbp' => 70, 'hr' => $hr, 'rr' => $rr, 'temp' => $t, 'spo2' => $sp, 'on_oxygen' => $o2 ? 'yes' : 'no', 'consciousness' => 'alert'], $at2);
        }
        $at = now()->subMonths(1);
        $enc = $this->visit($pid, 'pramlogan', $at, 'Diabetes review');
        $this->record($pid, $enc, 'pramlogan', 'endocrinology', 'diabetes', ['review_on' => self::d($at), 'type' => 't2', 'hba1c' => 7.6, 'fbg' => 8.2, 'hypos' => 1, 'severe_hypos' => 0, 'hypo_awareness' => 'normal', 'regimen' => 'Metformin 500 mg OD, linagliptin 5 mg OD', 'weight_kg' => 68, 'height_cm' => 158, 'sbp' => 132, 'dbp' => 74, 'egfr' => 41, 'uacr' => 8.5, 'ldl' => 2.1, 'feet' => 'moderate', 'retinal' => self::d(now()->subMonths(7)), 'plan' => 'Switch DPP-4; review in 3 months.'], $at);
    }

    // ── Output ───────────────────────────────────────────────────────────────

    private function printLogins(): void
    {
        $rows = [];
        foreach ($this->staff() as $alias => [$name, $username, , $role, , , , $specialty]) {
            $mods = implode(', ', array_map(fn ($k) => SpecialtyRegistry::find($k)?->name() ?? $k, self::MODULES[$alias] ?? []));
            if ($alias === 'paeds') $mods .= ', Pediatric growth charts';
            $rows[] = [$name, $username, str_replace('tenant.', '', $role), $specialty ?? '—', $mods ?: '—'];
        }
        $this->command->newLine();
        $this->command->info('Chakra demo logins (all share the password below):');
        $this->command->table(['Name', 'Username', 'Role', 'Specialty', 'Modules'], $rows);
        $this->command->warn('Password for all demo accounts: ' . $this->password());
        $this->command->line('Save it now — it is not stored anywhere else. Re-running this seeder creates a new one.');
    }
}
