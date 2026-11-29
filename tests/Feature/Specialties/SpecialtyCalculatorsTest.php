<?php

namespace Tests\Feature\Specialties;

use App\Specialties\Modules\Nephrology;
use App\Specialties\Modules\Ophthalmology;
use App\Specialties\SpecialtyRegistry;
use Tests\TestCase;

/**
 * Checks clinical calculators against hand-calculated / published reference values.
 */
class SpecialtyCalculatorsTest extends TestCase
{
    private function computed(string $module, string $form, array $data): array
    {
        $m = SpecialtyRegistry::find($module);
        $this->assertNotNull($m, "Module $module missing");
        $out = [];
        foreach ($m->compute($form, $m->sanitize($form, $data)) as $c) $out[$c['key']] = $c;
        return $out;
    }

    public function test_all_specialties_in_settings_have_a_module(): void
    {
        $names = ['General Practice', 'Family Medicine', 'Internal Medicine', 'Paediatrics', 'Obstetrics & Gynaecology', 'General Surgery', 'Orthopaedic Surgery', 'Cardiology', 'Neurology', 'Psychiatry', 'Ophthalmology', 'Ear, Nose & Throat (ENT)', 'Dermatology', 'Radiology', 'Anaesthesiology', 'Emergency Medicine', 'Oncology', 'Urology', 'Gastroenterology', 'Pulmonology', 'Rheumatology', 'Nephrology', 'Endocrinology', 'Haematology', 'Infectious Diseases', 'Physical Medicine & Rehabilitation', 'Pathology', 'Community Medicine', 'Oral & Maxillofacial Surgery', 'Plastic & Reconstructive Surgery', 'Vascular Surgery', 'Neonatology', 'Geriatrics', 'Sports Medicine', 'Occupational Medicine'];
        foreach ($names as $n) $this->assertNotNull(SpecialtyRegistry::forSpecialtyName($n), "No module for $n");
    }

    public function test_every_form_has_valid_rules_and_computes_on_empty_data(): void
    {
        foreach (SpecialtyRegistry::all() as $m) {
            foreach ($m->forms() as $f) {
                $this->assertIsArray($m->rules($f['key']));
                $this->assertIsArray($m->compute($f['key'], []));
            }
        }
    }

    public function test_ckd_epi_2021(): void
    {
        // NKF calculator: female 60 y, Scr 1.0 mg/dL → 64; male 60 y, Scr 1.0 mg/dL → 86
        $this->assertSame(64, (int) round(Nephrology::egfr(88.4, 60, true)));
        $this->assertSame(86, (int) round(Nephrology::egfr(88.4, 60, false)));
        $r = $this->computed('nephrology', 'ckd_review', ['review_on' => '2026-01-01', 'age' => 60, 'sex' => 'f', 'creatinine' => 177, 'uacr' => 40]);
        $this->assertSame(28, $r['egfr']['value']); // NKF calculator: female 60 y, Scr 2.0 mg/dL → 28
        $this->assertStringContainsString('G4', $r['egfr']['interpretation']);
        $this->assertStringContainsString('Very high', $r['kdigo']['value']);
    }

    public function test_das28_and_cdai(): void
    {
        // 0.56√4 + 0.28√2 + 0.70 ln(20) + 0.014×50 = 4.31
        $r = $this->computed('rheumatology', 'ra_activity', ['assess_date' => '2026-01-01', 'tjc28' => 4, 'sjc28' => 2, 'esr' => 20, 'patient_global' => 50, 'evaluator_global' => 4]);
        $this->assertEqualsWithDelta(4.31, $r['das28']['value'], 0.01);
        $this->assertSame('Moderate activity', $r['das28']['interpretation']);
        $this->assertEqualsWithDelta(15.0, $r['cdai']['value'], 0.01);
    }

    public function test_meld_and_child_pugh(): void
    {
        // bili 34.2 µmol/L (2 mg/dL), INR 1.5, Cr 106 µmol/L (1.2 mg/dL) → MELD 15
        $r = $this->computed('gastroenterology', 'liver', ['assess_date' => '2026-01-01', 'bilirubin' => 34.2, 'albumin' => 30, 'inr' => 1.5, 'creatinine' => 106.08, 'ascites' => 2, 'encephalopathy' => 1]);
        $this->assertSame(15, $r['meld']['value']);
        $this->assertSame('Class B (8)', $r['child_pugh']['value']); // bili 34.2 → 2, alb 30 → 2, INR 1.5 → 1, ascites 2, enceph 1
    }

    public function test_hadlock_efw_bpp_and_edd(): void
    {
        $r = $this->computed('obgyn', 'ob_us', ['scan_date' => '2026-09-25', 'scan_type' => 'bpp', 'approach' => 'transabdominal', 'ga_weeks' => 32, 'ga_days' => 0, 'hc' => 295, 'ac' => 280, 'fl' => 62, 'bpp_breathing' => 2, 'bpp_movement' => 2, 'bpp_tone' => 2, 'bpp_liquor' => 0, 'bpp_nst' => 2, 'impression' => 'x']);
        // log10 EFW = 1.326 − 0.00326·28·6.2 + 0.0107·29.5 + 0.0438·28 + 0.158·6.2
        $expected = (int) round(10 ** (1.326 - 0.00326 * 28 * 6.2 + 0.0107 * 29.5 + 0.0438 * 28 + 0.158 * 6.2));
        $this->assertSame($expected, $r['efw']['value']);
        $this->assertSame('8/10', $r['bpp']['value']);
        $this->assertSame('20 Nov 2026', $r['edd_us']['value']);
        $b = $this->computed('obgyn', 'anc_booking', ['booking_date' => '2026-06-01', 'lmp' => '2026-03-20', 'edd_final' => '2026-12-25']);
        $this->assertSame('25 Dec 2026', $b['edd_lmp']['value']);
    }

    public function test_qtc_cha2ds2vasc_hasbled(): void
    {
        $r = $this->computed('cardiology', 'ecg', ['ecg_date' => '2026-01-01', 'rhythm' => 'sinus', 'rate' => 60, 'qt' => 400, 'interpretation' => 'x']);
        $this->assertSame(400, $r['qtc_bazett']['value']); // RR = 1 s
        $a = $this->computed('cardiology', 'af_risk', ['chf' => 'yes', 'htn' => 'yes', 'age_band' => 'ge75', 'dm' => 'no', 'stroke' => 'yes', 'vascular' => 'no', 'sex' => 'f', 'hb_elderly' => 'yes', 'hb_drugs' => 'yes']);
        $this->assertSame(7, $a['cha2ds2vasc']['value']); // 1+1+2+2+1
        $this->assertSame(2, $a['hasbled']['value']);
    }

    public function test_news2_and_gcs(): void
    {
        $r = $this->computed('internal_medicine', 'observations', ['rr' => 25, 'spo2' => 91, 'on_oxygen' => 'yes', 'sbp' => 95, 'hr' => 120, 'temp' => 39.5, 'consciousness' => 'alert']);
        $this->assertSame(3 + 3 + 2 + 2 + 2 + 0 + 2, $r['news2']['value']);
        $this->assertSame('alert', $r['news2']['level']);
        $g = $this->computed('emergency', 'primary_survey', ['gcs_e' => 2, 'gcs_v' => 2, 'gcs_m' => 4]);
        $this->assertSame('8/15', $g['gcs']['value']);
    }

    public function test_pasi_ipss_phq9_abpi_audiogram(): void
    {
        $pasi = ['score_date' => '2026-01-01'];
        foreach (['head', 'ul', 'trunk', 'll'] as $r) { $pasi["{$r}_e"] = 2; $pasi["{$r}_i"] = 2; $pasi["{$r}_s"] = 2; $pasi["{$r}_a"] = 2; }
        $this->assertEqualsWithDelta(12.0, $this->computed('dermatology', 'pasi', $pasi)['pasi']['value'], 0.01); // (0.1+0.2+0.3+0.4)×6×2

        $ipss = array_combine(['q1', 'q2', 'q3', 'q4', 'q5', 'q6', 'q7'], [3, 3, 3, 3, 3, 3, 3]);
        $this->assertSame('Severe', $this->computed('urology', 'ipss', $ipss)['ipss']['interpretation']);

        $phq = []; foreach (range(1, 9) as $i) $phq["q$i"] = 2;
        $p = $this->computed('psychiatry', 'phq9', $phq);
        $this->assertSame(18, $p['phq9']['value']);
        $this->assertArrayHasKey('q9', $p);

        $abpi = $this->computed('vascular', 'abpi', ['test_date' => '2026-01-01', 'brachial_r' => 140, 'brachial_l' => 130, 'dp_r' => 70, 'pt_r' => 84, 'dp_l' => 140, 'pt_l' => 150]);
        $this->assertSame(0.6, $abpi['abpi_r']['value']);
        $this->assertSame('alert', $abpi['abpi_r']['level']);

        $aud = ['test_date' => '2026-01-01', 'r_500' => 30, 'r_1000' => 40, 'r_2000' => 50, 'r_4000' => 60];
        $a = $this->computed('ent', 'audiogram', $aud);
        $this->assertEqualsWithDelta(45.0, $a['r_pta']['value'], 0.01);
        $this->assertSame('Moderate', $a['r_pta']['interpretation']);
    }

    public function test_snellen_to_logmar(): void
    {
        $this->assertSame(0.0, Ophthalmology::logmar('6/6'));
        $this->assertSame(0.3, Ophthalmology::logmar('6/12'));
        $this->assertSame(1.0, Ophthalmology::logmar('6/60'));
    }

    public function test_sanitize_drops_undeclared_keys(): void
    {
        $m = SpecialtyRegistry::find('obgyn');
        $clean = $m->sanitize('gyn_us', ['scan_date' => '2026-01-01', 'approach' => 'transvaginal', 'evil' => '<script>', 'adnexal' => [['side' => 'left', 'hack' => 1]]]);
        $this->assertArrayNotHasKey('evil', $clean);
        $this->assertSame([['side' => 'left']], $clean['adnexal']);
    }
}
