<?php

namespace Database\Seeders;

use App\Billing\ChargeService;
use App\Billing\StarterPriceList;
use App\Clinical\Icd10Catalogue;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Patients\PatientIdentity;
use App\Services\BillingService;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Demo data for the features added after the main demo seed: varied patient IDs (driver's permits,
 * passports, a foreign resident, a child with no ID), patient photos, a fuller medical background
 * (ICD-10 coded conditions, allergy reactions, dosing, past surgeries), visit charges with IV add-ons
 * and a follow-up bill, and files to compare (X-rays from two visits, letters, lab reports, cards).
 *
 * Adds to whatever patients the centre already has, so it works for any demo centre and keeps
 * anything testers entered. Runs once per centre (pass $force to run again).
 * Every patient, document and image is fictional and marked as demo data.
 */
class DemoFeatureSeeder extends Seeder
{
    public const MARKER = 'demo.feature_data_v1';

    private $db;
    private User $doctor;
    private ?User $nurse;
    private ?int $doctorRowId;
    private string $tenantCode;
    private array $log = [];

    public function __construct(private bool $force = false) {}

    public function run(): void
    {
        $settings = app(CentreSettingsService::class);
        if (!$this->force && $settings->get(self::MARKER)) {
            $this->say('Feature demo data is already loaded for this centre (use --force to add it again).');
            return;
        }
        $this->db = DB::connection('tenant');
        $this->tenantCode = app(TenantContext::class)->get()?->code ?? 'default';

        $doctorUsers = $this->db->table('doctors')->join('staff_profiles', 'staff_profiles.id', '=', 'doctors.staff_profile_id')
            ->orderBy('doctors.id')->pluck('doctors.id', 'staff_profiles.user_id');
        $this->doctor = User::whereIn('id', $doctorUsers->keys())->orderBy('id')->get()->first(fn ($u) => ChargeService::canCharge($u))
            ?? User::orderBy('id')->firstOrFail();
        $this->nurse = User::whereHas('roles', fn ($q) => $q->where('slug', 'like', '%nurse%'))->orderBy('id')->first() ?? $this->doctor;
        if (!ChargeService::canCharge($this->nurse)) $this->nurse = $this->doctor;
        $this->doctorRowId = $doctorUsers[$this->doctor->id] ?? null;
        Auth::guard('tenant')->setUser($this->doctor);   // audit entries name a real staff member

        if (!$this->db->table('services')->where('code', 'IV-THERAPY')->exists()) StarterPriceList::install();

        // All or nothing, so a failure part-way can simply be re-run.
        $this->db->transaction(function () use ($settings) {
            $this->patientIds();
            $this->photos();
            $this->medicalBackground();
            $this->imagingFiles();
            $this->documents();
            $this->visitCharges();
            $settings->set(self::MARKER, now()->toDateTimeString());
        });
        foreach ($this->log as $l) $this->say("  • $l");
    }

    private function say(string $m): void
    {
        $this->command ? $this->command->info($m) : null;
    }

    private function patients()
    {
        return Patient::orderBy('id')->get();
    }

    // ── Patient IDs ─────────────────────────────────────────────────────────

    private function patientIds(): void
    {
        $p = $this->patients()->filter(fn ($x) => $x->id_type === 'national_id' || !$x->id_number)->values();
        $changes = [
            // position in list => [type, number, foreign]
            6  => ['drivers_permit', '512874B', false],
            12 => ['drivers_permit', '604312', false],     // entered without the trailing letter
            15 => ['passport', 'TA482915', false],
            19 => ['passport', 'V123456789', true],        // foreign resident: Venezuelan passport, longer than T&T
        ];
        $n = 0;
        foreach ($changes as $i => [$type, $num, $foreign]) {
            $pt = $p[$i] ?? null;
            if (!$pt) continue;
            $key = PatientIdentity::key($type, $num, $foreign);
            if (Patient::where('id_key', $key)->where('id', '!=', $pt->id)->exists()) continue;
            $pt->forceFill(['id_type' => $type, 'id_number' => $num, 'id_key' => $key, 'id_foreign' => $foreign,
                'national_id' => null, 'passport_number' => $type === 'passport' ? $num : null])->save();
            $n++;
        }

        // A child registered without an ID (IDs are optional under 18 by default).
        $parent = $this->patients()->first();
        $added = 0;
        if ($parent && !Patient::where('first_name', 'Aanya')->where('last_name', $parent->last_name)->exists()) {
            $prefix = Str::before($parent->patient_number, '-') ?: 'PT';
            $next = (int) Patient::withTrashed()->where('patient_number', 'like', "$prefix-%")->get()
                ->map(fn ($x) => (int) Str::after($x->patient_number, '-'))->max() + 1;
            Patient::forceCreate([
                'patient_number' => $prefix . '-' . str_pad($next, 5, '0', STR_PAD_LEFT), 'first_name' => 'Aanya', 'last_name' => $parent->last_name,
                'gender' => 'F', 'date_of_birth' => now()->subYears(6)->subMonths(4)->toDateString(), 'phone_primary' => $parent->phone_primary,
                'address' => $parent->address, 'city' => $parent->city, 'country' => 'Trinidad and Tobago', 'branch_id' => $parent->branch_id,
                'primary_doctor_id' => $parent->primary_doctor_id, 'registered_by' => $this->doctor->id, 'is_active' => true, 'is_deceased' => false,
                'notes' => "Daughter of {$parent->first_name} {$parent->last_name}. No ID yet (under 18).",
            ]);
            $added = 1;
        }
        $this->log[] = "Patient IDs: $n patients switched to driver's permits, passports or a foreign passport" . ($added ? '; a child added with no ID' : '');
    }

    // ── Photos ──────────────────────────────────────────────────────────────

    private function photos(): void
    {
        $n = 0;
        foreach ($this->patients() as $i => $p) {
            if ($p->photo_path || $i % 4 === 3) continue;   // leave some without, to show "Add photo"
            $path = "tenants/{$this->tenantCode}/patient-photos/{$p->id}-" . Str::random(20) . '.jpg';
            Storage::disk('local')->put($path, $this->portrait($p, $i));
            $p->forceFill(['photo_path' => $path, 'photo_updated_at' => now()])->save();
            $n++;
        }
        $this->log[] = "Photos: $n patient portraits (illustrations, clearly not real people)";
    }

    /** A simple illustrated head-and-shoulders portrait with the patient's initials. */
    private function portrait(Patient $p, int $seed): string
    {
        $s = 512;
        $im = imagecreatetruecolor($s, $s);
        $bgs = [[214, 228, 240], [228, 222, 240], [220, 236, 226], [242, 232, 218], [232, 232, 232]];
        $skins = [[141, 85, 36], [198, 134, 66], [224, 172, 105], [241, 194, 125], [255, 219, 172], [110, 68, 40]];
        $shirts = [[52, 93, 160], [120, 64, 120], [40, 120, 100], [170, 70, 60], [70, 70, 80], [200, 150, 40]];
        [$r, $g, $b] = $bgs[$seed % 5];
        imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
        $skin = imagecolorallocate($im, ...$skins[($seed * 7 + 3) % 6]);
        $shirt = imagecolorallocate($im, ...$shirts[($seed * 5 + 1) % 6]);
        $hair = imagecolorallocate($im, 30 + ($seed % 3) * 25, 22 + ($seed % 3) * 15, 18);
        imagefilledellipse($im, 256, 520, 420, 300, $shirt);             // shoulders
        imagefilledrectangle($im, 226, 300, 286, 380, $skin);            // neck
        imagefilledellipse($im, 256, 220, 210, 250, $skin);              // face
        if ($p->gender === 'F') {
            imagefilledellipse($im, 256, 150, 240, 150, $hair);
            imagefilledrectangle($im, 140, 150, 170, 330, $hair);
            imagefilledrectangle($im, 342, 150, 372, 330, $hair);
        } else {
            imagefilledellipse($im, 256, 128, 214, 110, $hair);
        }
        $dark = imagecolorallocate($im, 40, 30, 25);
        imagefilledellipse($im, 218, 225, 18, 12, $dark);
        imagefilledellipse($im, 294, 225, 18, 12, $dark);
        imagearc($im, 256, 275, 70, 34, 20, 160, $dark);
        $white = imagecolorallocate($im, 255, 255, 255);
        $ini = strtoupper(mb_substr($p->first_name, 0, 1) . mb_substr($p->last_name, 0, 1));
        imagefilledrectangle($im, 0, 470, $s, $s, imagecolorallocatealpha($im, 0, 0, 0, 70));
        imagestring($im, 5, 12, 485, "$ini  DEMO", $white);
        ob_start(); imagejpeg($im, null, 85); $jpg = ob_get_clean();
        imagedestroy($im);
        return $jpg;
    }

    // ── Medical background ──────────────────────────────────────────────────

    private const ICD = [
        'hypertension' => 'I10', 'type 2 diabetes' => 'E11.9', 'hypothyroid' => 'E03.9', 'hyperlipid' => 'E78.5', 'dyslipid' => 'E78.5',
        'asthma' => 'J45.909', 'iron deficiency' => 'D50.9', 'ischaemic heart' => 'I25.10', 'ischemic heart' => 'I25.10', 'gout' => 'M10.9',
        'allergic rhinitis' => 'J30.9', 'ckd' => 'N18.30', 'migraine' => 'G43.909', 'bph' => 'N40.0', 'rheumatoid' => 'M06.9',
        'anxiety' => 'F41.9', 'gerd' => 'K21.9', 'copd' => 'J44.9', 'sleep apnoea' => 'G47.33', 'sleep apnea' => 'G47.33',
        'osteoporosis' => 'M81.0', 'atrial fibrillation' => 'I48.91', 'neuropathy' => 'G62.9', 'heart failure' => 'I50.9', 'obesity' => 'E66.9',
        'depression' => 'F32.9', 'eczema' => 'L30.9', 'epilepsy' => 'G40.909', 'glaucoma' => 'H40.9', 'sickle' => 'D57.1',
    ];

    private const ALLERGY = [
        'penicillin' => ['Hives and facial swelling', 'severe'], 'sulfa' => ['Widespread rash', 'moderate'], 'codeine' => ['Nausea and vomiting', 'mild'],
        'morphine' => ['Itching, low blood pressure', 'moderate'], 'aspirin' => ['Wheeze / bronchospasm', 'severe'], 'nsaid' => ['Wheeze / bronchospasm', 'severe'],
        'ibuprofen' => ['Stomach bleeding (2019)', 'severe'], 'latex' => ['Contact dermatitis', 'moderate'], 'dust' => ['Sneezing, itchy eyes', 'mild'],
        'pollen' => ['Sneezing, itchy eyes', 'mild'], 'erythromycin' => ['Stomach upset', 'mild'], 'shellfish' => ['Lip swelling', 'severe'],
    ];

    private const DOSING = [
        'metformin' => ['Twice daily with meals', 'oral'], 'amlodipine' => ['Once daily', 'oral'], 'levothyroxine' => ['Once daily before breakfast', 'oral'],
        'atorvastatin' => ['At night', 'oral'], 'rosuvastatin' => ['At night', 'oral'], 'salbutamol' => ['2 puffs when needed', 'inhaled'],
        'tiotropium' => ['1 inhalation daily', 'inhaled'], 'fluticasone' => ['2 sprays each nostril daily', 'nasal'], 'insulin' => ['10 units at night', 'subcutaneous'],
        'alendronate' => ['Once weekly, upright, empty stomach', 'oral'], 'warfarin' => ['Once daily, per INR', 'oral'], 'methotrexate' => ['Once weekly (Monday)', 'oral'],
        'folic' => ['Once weekly, day after methotrexate', 'oral'], 'pregabalin' => ['Twice daily', 'oral'], 'furosemide' => ['Every morning', 'oral'],
        'allopurinol' => ['Once daily', 'oral'], 'cpap' => ['Nightly', 'other'],
    ];

    private const SURGERIES = [
        ['Appendicectomy (laparoscopic)', 11, 'San Fernando General Hospital'],
        ['Laparoscopic cholecystectomy', 7, 'Port of Spain General Hospital'],
        ['Caesarean section', 24, 'Mount Hope Women\'s Hospital', 'F'],
        ['Right inguinal hernia repair', 9, 'Southern Medical Clinic', 'M'],
        ['Cataract surgery, left eye', 3, 'Port of Spain General Hospital'],
        ['Carpal tunnel release, right', 6, 'St Clair Medical Centre'],
        ['Total right hip replacement', 5, 'Eric Williams Medical Sciences Complex'],
        ['Tonsillectomy', 30, 'Eric Williams Medical Sciences Complex'],
    ];

    private function medicalBackground(): void
    {
        $coded = 0;
        foreach ($this->db->table('patient_conditions')->whereNull('icd10_code')->get() as $c) {
            $name = strtolower($c->condition_name);
            foreach (self::ICD as $needle => $code) {
                if (str_contains($name, $needle)) {
                    $code = Icd10Catalogue::find($code)?->code ?? (DB::connection('tenant')->table('icd10_codes')->exists() ? null : $code);
                    if ($code) {
                        $this->db->table('patient_conditions')->where('id', $c->id)->update(['icd10_code' => $code,
                            'diagnosed_date' => $c->diagnosed_date ?? now()->subYears(1 + $c->id % 9)->subMonths($c->id % 11)->toDateString()]);
                        $coded++;
                    }
                    break;
                }
            }
        }

        $allergies = 0;
        foreach ($this->db->table('patient_allergies')->get() as $a) {
            foreach (self::ALLERGY as $needle => [$reaction, $sev]) {
                if (str_contains(strtolower($a->allergen), $needle)) {
                    $this->db->table('patient_allergies')->where('id', $a->id)->update(['reaction' => $reaction, 'severity' => $sev]);
                    $allergies++;
                    break;
                }
            }
        }

        $meds = 0;
        foreach ($this->db->table('patient_medications')->get() as $m) {
            foreach (self::DOSING as $needle => [$freq, $route]) {
                if (str_contains(strtolower($m->medication_name), $needle)) {
                    $this->db->table('patient_medications')->where('id', $m->id)->update(['frequency' => $freq, 'route' => $route,
                        'start_date' => $m->start_date ?? now()->subMonths(3 + $m->id % 40)->toDateString()]);
                    $meds++;
                    break;
                }
            }
        }

        $surg = 0;
        $k = 0;
        foreach ($this->patients() as $i => $p) {
            if ($i % 2 === 1 || $this->db->table('patient_surgeries')->where('patient_id', $p->id)->exists()) continue;
            $age = $p->date_of_birth ? \Carbon\Carbon::parse($p->date_of_birth)->age : 40;
            for ($tries = 0; $tries < count(self::SURGERIES); $tries++) {
                $s = self::SURGERIES[$k++ % count(self::SURGERIES)];
                if (isset($s[3]) && $s[3] !== $p->gender) continue;
                if ($s[1] >= $age - 2) continue;
                $this->db->table('patient_surgeries')->insert(['patient_id' => $p->id, 'procedure_name' => $s[0],
                    'surgery_year' => (int) now()->subYears($s[1])->format('Y'), 'hospital' => $s[2], 'recorded_by' => $this->doctor->id,
                    'created_at' => now()->subMonths(6), 'updated_at' => now()->subMonths(6)]);
                $surg++;
                break;
            }
        }
        $this->log[] = "Medical background: $coded conditions given ICD-10 codes, $allergies allergy reactions, $meds medication doses, $surg past surgeries";
    }

    // ── X-rays and other imaging, with real image files ────────────────────

    private function imagingFiles(): void
    {
        $dir = app(TenantContext::class)->storagePath('imaging');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $attached = 0;

        // Give existing reports an image so they open in the viewer.
        foreach ($this->db->table('imaging_reports as r')->join('imaging_orders as o', 'o.id', '=', 'r.imaging_order_id')
                     ->whereNull('r.report_pdf_path')->get(['r.id', 'o.modality', 'o.body_part', 'o.performed_at', 'r.patient_id']) as $r) {
            $path = $this->writeImage($dir, $this->xray($this->region($r->body_part, $r->modality), (int) $r->id % 2, "{$r->body_part} " . substr((string) $r->performed_at, 0, 10)));
            $this->db->table('imaging_reports')->where('id', $r->id)->update(['report_pdf_path' => $path, 'report_pdf_size' => filesize($path)]);
            $attached++;
        }

        // Pairs from two visits for comparison: last month and this week.
        $pairs = 0;
        $who = $this->patients()->filter(fn ($p) => $this->db->table('patient_conditions')->where('patient_id', $p->id)
            ->where(fn ($q) => $q->where('condition_name', 'like', '%COPD%')->orWhere('condition_name', 'like', '%Asthma%'))->exists())->take(2);
        if ($who->isEmpty()) $who = $this->patients()->take(1);
        foreach ($who as $p) {
            foreach ([[35, 1, 'Right lower zone consolidation. Suggest follow-up film in 4 to 6 weeks.', 'Right lower lobe pneumonia.'],
                      [6, 0, 'Previously seen right lower zone opacity has largely resolved. Lungs otherwise clear.', 'Resolving right lower lobe pneumonia.']] as [$days, $sick, $findings, $impr]) {
                $when = now()->subDays($days)->setTime(10, 30);
                $order = $this->db->table('imaging_orders')->insertGetId(['order_number' => 'IMG-' . $when->format('Ymd') . '-D' . $p->id . $days,
                    'patient_id' => $p->id, 'ordered_by' => $this->doctor->id, 'branch_id' => $p->branch_id, 'modality' => 'xray', 'body_part' => 'Chest PA',
                    'clinical_indication' => $sick ? 'Productive cough, fever, crackles right base' : 'Follow-up film after pneumonia', 'priority' => 'routine',
                    'status' => 'report_reviewed', 'ordered_at' => $when, 'performed_at' => $when->copy()->addHour(), 'report_received_at' => $when->copy()->addHours(4),
                    'reviewed_at' => $when->copy()->addHours(6), 'reviewed_by' => $this->doctor->id, 'created_at' => $when, 'updated_at' => $when]);
                $path = $this->writeImage($dir, $this->xray('chest', $sick, 'CHEST PA ' . $when->format('Y-m-d')));
                $this->db->table('imaging_reports')->insert(['imaging_order_id' => $order, 'patient_id' => $p->id, 'radiologist_name' => 'Dr. K. Baptiste (demo)',
                    'report_status' => 'final', 'findings' => $findings, 'impression' => $impr, 'report_pdf_path' => $path, 'report_pdf_size' => filesize($path),
                    'source' => 'manual', 'is_critical' => false, 'report_datetime' => $when->copy()->addHours(4), 'created_at' => $when, 'updated_at' => $when]);
            }
            $pairs++;
        }
        $this->log[] = "Imaging: images attached to $attached existing reports; $pairs patients with chest X-rays a month apart to compare";
    }

    private function region(?string $part, ?string $modality): string
    {
        $p = strtolower((string) $part . ' ' . $modality);
        return match (true) {
            str_contains($p, 'knee') => 'knee', str_contains($p, 'spine') || str_contains($p, 'lumbar') => 'spine',
            str_contains($p, 'abd') || str_contains($p, 'kub') || str_contains($p, 'ultra') => 'abdomen', default => 'chest',
        };
    }

    private function writeImage(string $dir, string $png): string
    {
        $path = $dir . '/' . uniqid('img_', true) . '.png';
        file_put_contents($path, $png);
        return $path;
    }

    /** A schematic radiograph (clearly labelled as a demo image). $variant 1 adds an abnormal opacity. */
    private function xray(string $region, int $variant, string $label): string
    {
        $w = 900; $h = 1100;
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 8, 8, 8));
        $soft = imagecolorallocate($im, 48, 48, 48);
        $bone = imagecolorallocate($im, 205, 205, 200);
        $air = imagecolorallocate($im, 22, 22, 22);
        imagesetthickness($im, 9);
        if ($region === 'chest') {
            imagefilledellipse($im, 450, 640, 780, 1100, $soft);                 // body
            imagefilledellipse($im, 300, 560, 270, 680, $air);                    // lungs
            imagefilledellipse($im, 600, 560, 270, 680, $air);
            imagefilledellipse($im, 500, 700, 280, 300, imagecolorallocate($im, 70, 70, 70)); // heart
            for ($i = 0; $i < 10; $i++) {                                         // ribs
                imagearc($im, 450, 250 + $i * 62, 640, 150, 195, 345, $bone);
            }
            imagesetthickness($im, 14);
            imageline($im, 150, 210, 420, 250, $bone); imageline($im, 750, 210, 480, 250, $bone); // clavicles
            imagefilledrectangle($im, 430, 120, 470, 1060, imagecolorallocate($im, 150, 150, 148));  // spine
            imagefilledellipse($im, 450, 1000, 860, 120, imagecolorallocate($im, 60, 60, 60));        // diaphragm
            if ($variant) imagefilledellipse($im, 285, 780, 190, 170, imagecolorallocate($im, 120, 120, 118)); // consolidation
        } elseif ($region === 'knee') {
            imagefilledellipse($im, 450, 550, 520, 1300, $soft);
            imagefilledrectangle($im, 360, 0, 540, 470, $bone);
            imagefilledellipse($im, 450, 470, 330, 120, $bone);
            imagefilledrectangle($im, 370, 560, 530, $h, $bone);
            imagefilledellipse($im, 450, 560, 320, 90, $bone);
            imagefilledellipse($im, 450, 400, 150, 170, imagecolorallocate($im, 170, 170, 165)); // patella
            if ($variant) imagefilledellipse($im, 380, 520, 60, 30, $air);           // joint narrowing
        } elseif ($region === 'spine') {
            imagefilledellipse($im, 450, 550, 700, 1300, $soft);
            for ($i = 0; $i < 6; $i++) {
                imagefilledrectangle($im, 360, 80 + $i * 165, 540, 200 + $i * 165, $bone);
                imagefilledrectangle($im, 300, 120 + $i * 165, 600, 150 + $i * 165, imagecolorallocate($im, 160, 160, 158));
            }
            if ($variant) imagefilledrectangle($im, 360, 905, 540, 940, $air);
        } else {
            imagefilledellipse($im, 450, 550, 820, 1150, $soft);
            imagefilledrectangle($im, 430, 80, 470, 1060, imagecolorallocate($im, 150, 150, 148));
            imagefilledellipse($im, 450, 980, 640, 260, imagecolorallocate($im, 100, 100, 98)); // pelvis
            for ($i = 0; $i < 7; $i++) imagefilledellipse($im, 250 + ($i * 73) % 420, 350 + ($i * 91) % 420, 90, 60, $air); // bowel gas
        }
        for ($i = 0; $i < 6; $i++) imagefilter($im, IMG_FILTER_GAUSSIAN_BLUR);
        $white = imagecolorallocate($im, 235, 235, 235);
        imagestring($im, 5, 24, 24, strtoupper($label), $white);
        imagestring($im, 4, 24, 48, 'DEMO IMAGE - NOT A REAL PATIENT', imagecolorallocate($im, 200, 160, 60));
        imagestring($im, 5, $w - 40, 24, 'R', $white);
        ob_start(); imagepng($im); $png = ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    // ── Documents: letters, lab reports, cards ──────────────────────────────

    private function documents(): void
    {
        $dir = app(TenantContext::class)->storagePath('documents');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $cat = fn (string $code) => $this->db->table('document_categories')->where('code', $code)->value('id');
        $centre = app(CentreSettingsService::class)->get('centre.name') ?: (app(TenantContext::class)->get()?->name ?? 'Medical Centre');
        $n = 0;
        foreach ($this->patients()->take(8) as $i => $p) {
            $name = trim("{$p->first_name} {$p->last_name}");
            $items = match ($i % 4) {
                0 => [['Referral letter to cardiology', 'referral', $this->letter($centre, $name, 'Referral: Cardiology',
                        "Thank you for seeing {$name}, who reports exertional chest tightness over the past six weeks. ECG shows no acute changes. Please assess for ischaemic heart disease and advise on further investigation.")],
                      ['HbA1c and lipid results', 'lab_results', $this->labReport($name, [['HbA1c', '7.8', '%', '4.0 to 5.6'], ['Total cholesterol', '5.9', 'mmol/L', '< 5.2'], ['LDL', '3.8', 'mmol/L', '< 2.6'], ['Triglycerides', '1.9', 'mmol/L', '< 1.7']], 120), 118],
                      ['HbA1c and lipid results (repeat)', 'lab_results', $this->labReport($name, [['HbA1c', '6.9', '%', '4.0 to 5.6'], ['Total cholesterol', '4.8', 'mmol/L', '< 5.2'], ['LDL', '2.7', 'mmol/L', '< 2.6'], ['Triglycerides', '1.5', 'mmol/L', '< 1.7']], 14), 12]],
                1 => [['Insurance card', 'insurance', $this->card($name, 'HEALTH INSURANCE', ['Policy  POL-' . (100 + $p->id), 'Group   DEMO-GRP-01', 'Valid   ' . now()->addYear()->format('m/Y')])]],
                2 => [['Hospital discharge summary', 'other', $this->letter('Port of Spain General Hospital (demo)', $name, 'Discharge summary',
                        "Admitted with community-acquired pneumonia. Treated with IV ceftriaxone for 3 days, switched to oral antibiotics. Discharged in stable condition. Please review in clinic within one week and repeat chest X-ray in 6 weeks.")]],
                default => [['Medical certificate (copy)', 'medical_cert', $this->letter($centre, $name, 'Medical certificate',
                        "This is to certify that {$name} was seen at this centre and is unfit for work for two (2) days owing to an acute illness.")]],
            };
            foreach ($items as $item) {
                [$title, $code, [$bytes, $mime, $ext]] = $item;
                $when = now()->subDays($item[3] ?? (3 + $n * 9));
                if ($this->db->table('patient_documents')->where('patient_id', $p->id)->where('title', $title)->exists()) continue;
                $path = $dir . '/' . uniqid('doc_', true) . ".$ext";
                file_put_contents($path, $bytes);
                $this->db->table('patient_documents')->insert(['patient_id' => $p->id, 'uploaded_by' => $this->doctor->id, 'document_category_id' => $cat($code),
                    'title' => $title, 'description' => 'Demo document', 'original_filename' => Str::slug($title) . ".$ext", 'storage_path' => $path,
                    'mime_type' => $mime, 'file_size_bytes' => strlen($bytes), 'version' => 1, 'is_archived' => false,
                    'created_at' => $when, 'updated_at' => $when]);
                $n++;
            }
        }
        $this->log[] = "Documents: $n letters, lab reports and cards (PDF and images) across 8 patients";
    }

    private function pdf(string $html): array
    {
        $out = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><body style="font-family: DejaVu Sans, sans-serif; font-size: 12px; color:#222">'
            . $html . '<p style="margin-top:40px;color:#b45309;font-size:10px">DEMO DOCUMENT. Fictional patient and content.</p></body></html>')->output();
        return [$out, 'application/pdf', 'pdf'];
    }

    private function letter(string $from, string $patient, string $title, string $body): array
    {
        $e = fn ($s) => e($s);
        return $this->pdf("<h2 style='margin:0'>{$e($from)}</h2><p style='color:#666'>" . now()->subDays(rand(5, 60))->format('j F Y') . "</p>
            <h3>{$e($title)}</h3><p><b>Patient:</b> {$e($patient)}</p><p style='line-height:1.6'>{$e($body)}</p>
            <p style='margin-top:30px'>Yours sincerely,<br><br>Dr. A. Clinician (demo)</p>");
    }

    private function labReport(string $patient, array $rows, int $daysAgo): array
    {
        $tr = '';
        foreach ($rows as [$test, $val, $unit, $ref]) {
            $tr .= '<tr><td style="padding:6px;border-bottom:1px solid #ddd">' . e($test) . '</td><td style="padding:6px;border-bottom:1px solid #ddd"><b>' . e($val) . '</b> ' . e($unit)
                . '</td><td style="padding:6px;border-bottom:1px solid #ddd;color:#666">' . e($ref) . '</td></tr>';
        }
        return $this->pdf("<h2 style='margin:0'>Caribbean Diagnostics Laboratory (demo)</h2><p>Collected " . now()->subDays($daysAgo)->format('j F Y')
            . "</p><p><b>Patient:</b> " . e($patient) . "</p><table style='width:100%;border-collapse:collapse'><tr style='background:#f1f5f9'><th align='left' style='padding:6px'>Test</th><th align='left' style='padding:6px'>Result</th><th align='left' style='padding:6px'>Reference</th></tr>$tr</table>");
    }

    private function card(string $patient, string $heading, array $lines): array
    {
        $im = imagecreatetruecolor(1012, 638);
        imagefill($im, 0, 0, imagecolorallocate($im, 23, 78, 140));
        imagefilledrectangle($im, 0, 470, 1012, 638, imagecolorallocate($im, 14, 52, 96));
        $w = imagecolorallocate($im, 255, 255, 255);
        $y = imagecolorallocate($im, 250, 204, 21);
        imagestring($im, 5, 40, 40, $heading, $y);
        imagestring($im, 5, 40, 140, strtoupper($patient), $w);
        foreach ($lines as $i => $l) imagestring($im, 5, 40, 200 + $i * 40, $l, $w);
        imagestring($im, 5, 40, 540, 'DEMO CARD - NOT VALID', $y);
        ob_start(); imagepng($im); $png = ob_get_clean();
        imagedestroy($im);
        return [$png, 'image/png', 'png'];
    }

    // ── Visit charges ───────────────────────────────────────────────────────

    private function visitCharges(): void
    {
        $charges = app(ChargeService::class);
        $svc = fn (string $code) => $this->db->table('services')->where('code', $code)->value('id');
        $done = [];

        // Today's open visits: what the nurse and doctor have given so far.
        $open = $this->db->table('encounters')->whereDate('encounter_date', today())
            ->whereIn('status', ['with_nurse', 'awaiting_doctor', 'with_doctor'])->orderBy('id')->get();
        $plans = [
            ['INJ-DICLO', 'PROC-INJ', 'nurse', 'Lower back pain: IM diclofenac given'],
            ['PROC-PICO', null, 'doctor', 'Nebulised for wheeze'],
            ['OBS-HOUR', null, 'nurse', 'Observation while awaiting review'],
        ];
        foreach ($open as $k => $enc) {
            if (!isset($plans[$k]) || $this->db->table('encounter_charges')->where('encounter_id', $enc->id)->exists()) continue;
            [$code, $parent, $who, $note] = $plans[$k];
            $by = $who === 'nurse' ? $this->nurse : $this->doctor;
            if ($parent && $svc($parent)) {
                $charges->add($by, $enc->id, $svc($parent), 1, $who, [$svc($code) => 1], null, $note);
            } elseif ($svc($code)) {
                $charges->add($by, $enc->id, $svc($code), 1, $who, null, null, $note);
            }
            $done[] = 'today';
        }

        // Yesterday: an IV rehydration visit, billed and paid, then a late charge on a follow-up bill.
        $p = $this->patients()->get(3) ?? $this->patients()->first();
        $branch = $p->branch_id ?? $this->db->table('branches')->value('id');
        $when = now()->subDay()->setTime(9, 40);
        $enc = $this->db->table('encounters')->insertGetId(['patient_id' => $p->id, 'branch_id' => $branch, 'doctor_id' => $this->doctorRowId,
            'visit_type' => 'walk_in', 'status' => 'completed', 'encounter_date' => $when->toDateString(), 'checked_in_at' => $when,
            'seen_by_nurse_at' => $when->copy()->addMinutes(10), 'seen_by_doctor_at' => $when->copy()->addMinutes(25), 'completed_at' => $when->copy()->addHours(3),
            'checked_in_by' => $this->doctor->id, 'chief_complaint' => 'Vomiting and diarrhoea since last night, unable to keep fluids down',
            'created_at' => $when, 'updated_at' => $when->copy()->addHours(3)]);
        $this->db->table('vital_signs')->insert(['patient_id' => $p->id, 'encounter_id' => $enc, 'recorded_by' => $this->nurse->id, 'systolic_bp' => 98,
            'diastolic_bp' => 62, 'pulse_rate' => 112, 'pulse_rhythm' => 'regular', 'respiratory_rate' => 20, 'oxygen_saturation' => 98, 'temperature' => 37.9,
            'temperature_site' => 'oral', 'pain_score' => 5, 'recorded_at' => $when->copy()->addMinutes(10), 'created_at' => $when, 'updated_at' => $when]);
        $diag = 'Acute gastroenteritis with moderate dehydration';
        $this->db->table('consultation_notes')->insert(['encounter_id' => $enc, 'patient_id' => $p->id, 'doctor_id' => $this->doctorRowId,
            'subjective' => 'Vomiting x6 and watery diarrhoea x8 since last night. Crampy abdominal pain. No blood in stool.',
            'objective' => 'Dry mucous membranes, HR 112, BP 98/62, T 37.9. Abdomen soft, mildly tender, no guarding.',
            'assessment' => $diag, 'plan' => 'IV rehydration with 2L normal saline, vitamin B complex, IV ondansetron and ketorolac. Oral rehydration at home. Return if worse.',
            'is_finalized' => true, 'finalized_by' => $this->doctor->id, 'finalized_at' => $when->copy()->addHours(2), 'content_hash' => hash('sha256', $diag . $enc),
            'created_at' => $when->copy()->addMinutes(25), 'updated_at' => $when->copy()->addHours(2)]);
        $icd = Icd10Catalogue::find('A09');
        $this->db->table('diagnoses')->insert(['encounter_id' => $enc, 'patient_id' => $p->id, 'icd10_code_id' => $icd?->id, 'icd10_code' => $icd?->code ?? 'A09',
            'diagnosis_text' => $diag, 'diagnosis_type' => 'primary', 'certainty' => 'confirmed', 'diagnosed_by' => $this->doctor->id, 'created_at' => $when, 'updated_at' => $when]);
        $this->db->table('nursing_procedures')->insert(['encounter_id' => $enc, 'patient_id' => $p->id, 'procedure_type' => 'iv_line', 'procedure_name' => 'IV cannula, left forearm, 20G',
            'performed_by' => $this->nurse->id, 'performed_by_role' => 'nurse', 'site' => 'Left forearm', 'outcome' => 'First attempt, flushing well',
            'performed_at' => $when->copy()->addMinutes(35), 'created_at' => $when, 'updated_at' => $when]);

        $iv = $charges->add($this->nurse, $enc, $svc('IV-THERAPY'), 1, 'nurse',
            [$svc('IV-NS1L') => 2, $svc('IV-VITB') => 1, $svc('SUP-CANN') => 1, $svc('SUP-GSET') => 1], null, '2L over 3 hours');
        $charges->add($this->doctor, $enc, $svc('IV-ONDA'), 1, 'doctor', null, $iv->id, 'Persistent nausea');
        $charges->add($this->doctor, $enc, $svc('IV-KETO'), 1, 'doctor', null, $iv->id, 'Abdominal cramps');
        if ($cons = $svc('CONS-GP') ?: $svc('CONS-URGENT')) $charges->add($this->doctor, $enc, $cons, 1, 'doctor');
        $this->db->table('encounter_charges')->where('encounter_id', $enc)->update(['created_at' => $when->copy()->addHour(), 'updated_at' => $when->copy()->addHour()]);

        $bills = $charges->billVisit($this->doctor, $enc);
        $first = $bills->first();
        if ($first && !$first->isDraft()) {
            $shift = $this->db->table('cashier_shifts')->where('status', 'open')->value('id');
            app(BillingService::class)->collectPayment($first, $first->amount_due, 'card', $this->doctor->id, $shift, 'DEMO-' . $enc);
        }
        // Observation time added after payment: goes on a follow-up bill, the paid bill is untouched.
        $charges->add($this->nurse, $enc, $svc('OBS-HOUR'), 2, 'nurse', null, null, 'Observed 2 hours after infusion');
        $charges->billVisit($this->doctor, $enc);
        $this->log[] = 'Visit charges: ' . count($done) . " of today's open visits have charges on their sheet; yesterday's IV rehydration visit for {$p->first_name} {$p->last_name} is billed, paid, with a follow-up bill for observation time";
    }
}
