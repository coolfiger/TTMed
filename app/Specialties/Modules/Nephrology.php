<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Nephrology. CKD review with eGFR (CKD-EPI 2021 race-free creatinine equation, NKF/ASN), KDIGO G and A
 * staging with risk heat-map, haemodialysis session (URR), vascular access, transplant review.
 */
class Nephrology extends SpecialtyModule
{
    public function key(): string { return 'nephrology'; }
    public function name(): string { return 'Nephrology'; }
    public function specialties(): array { return ['Nephrology']; }
    public function description(): string { return 'CKD reviews with CKD-EPI 2021 eGFR and KDIGO staging, dialysis sessions (URR), vascular access and transplant follow-up.'; }

    public function forms(): array
    {
        return [
            ['key' => 'ckd_review', 'title' => 'CKD review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('age', 'Age', 'years', 18, 120, ['required' => true]),
                F::select('sex', 'Sex', ['m' => 'Male', 'f' => 'Female'], ['required' => true]),
                F::integer('creatinine', 'Serum creatinine', 'µmol/L', 10, 3000, ['required' => true]),
                F::number('uacr', 'Urine albumin:creatinine', 'mg/mmol', 0, 2000),
                F::text('cause', 'Cause of CKD', ['cols' => 2]),
                F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280), F::integer('dbp', 'Diastolic BP', 'mmHg', 20, 180),
                F::number('potassium', 'Potassium', 'mmol/L', 1, 10), F::number('bicarbonate', 'Bicarbonate', 'mmol/L', 5, 45),
                F::number('hb', 'Haemoglobin', 'g/dL', 2, 25), F::number('phosphate', 'Phosphate', 'mmol/L', 0.1, 6),
                F::number('calcium', 'Adjusted calcium', 'mmol/L', 1, 4), F::number('pth', 'PTH', 'pmol/L', 0, 500),
                F::checks('therapy', 'Kidney-protective therapy', ['acei_arb' => 'ACEi / ARB', 'sglt2i' => 'SGLT2 inhibitor', 'finerenone' => 'Finerenone', 'statin' => 'Statin']),
                F::select('rrt_plan', 'Kidney failure planning', ['na' => 'Not yet', 'education' => 'Education started', 'hd' => 'Haemodialysis', 'pd' => 'Peritoneal dialysis', 'transplant' => 'Transplant work-up', 'conservative' => 'Conservative care']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'dialysis', 'title' => 'Haemodialysis session', 'date_field' => 'session_date', 'fields' => [
                F::date('session_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('access', 'Access', ['avf' => 'AV fistula', 'avg' => 'AV graft', 'tcvc' => 'Tunnelled catheter', 'ntcvc' => 'Non-tunnelled catheter']),
                F::number('dry_weight', 'Target dry weight', 'kg', 20, 300),
                F::number('pre_weight', 'Pre-dialysis weight', 'kg', 20, 300), F::number('post_weight', 'Post-dialysis weight', 'kg', 20, 300),
                F::integer('pre_sbp', 'Pre SBP', 'mmHg', 50, 280), F::integer('post_sbp', 'Post SBP', 'mmHg', 50, 280),
                F::number('duration_h', 'Duration', 'h', 0.5, 10), F::integer('blood_flow', 'Blood flow', 'mL/min', 50, 600),
                F::number('urea_pre', 'Urea pre', 'mmol/L', 1, 100), F::number('urea_post', 'Urea post', 'mmol/L', 0.5, 100),
                F::number('ktv', 'Kt/V (machine)', null, 0, 4),
                F::checks('events', 'Intradialytic events', ['hypotension' => 'Hypotension', 'cramps' => 'Cramps', 'clotting' => 'Circuit clotting', 'access_problem' => 'Access problem', 'chest_pain' => 'Chest pain']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'access', 'title' => 'Vascular access assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Access', ['avf' => 'AV fistula', 'avg' => 'AV graft', 'tcvc' => 'Tunnelled catheter', 'pd_catheter' => 'PD catheter']),
                F::text('site', 'Site'),
                F::date('created', 'Date created'),
                F::select('thrill', 'Thrill / bruit', ['good' => 'Good', 'reduced' => 'Reduced', 'absent' => 'Absent', 'na' => 'N/A']),
                F::select('exit_site', 'Exit site / skin', ['clean' => 'Clean', 'erythema' => 'Erythema', 'discharge' => 'Discharge', 'aneurysm' => 'Aneurysmal', 'na' => 'N/A']),
                F::integer('access_flow', 'Access flow (Qa)', 'mL/min', 0, 5000),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'transplant', 'title' => 'Kidney transplant review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::date('transplant_date', 'Transplant date'),
                F::integer('creatinine', 'Creatinine', 'µmol/L', 10, 3000),
                F::number('tacrolimus', 'Tacrolimus trough', 'µg/L', 0, 40),
                F::number('uacr', 'Urine albumin:creatinine', 'mg/mmol', 0, 2000),
                F::number('bk_vl', 'BK virus PCR', 'log copies/mL', 0, 12),
                F::text('immunosuppression', 'Immunosuppression', ['cols' => 2]),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'egfr', 'title' => 'eGFR (CKD-EPI 2021)', 'form' => 'ckd_review', 'unit' => 'mL/min/1.73m²', 'y_min' => 0, 'series' => [['computed' => 'egfr', 'label' => 'eGFR']], 'bands' => [['from' => 0, 'to' => 15, 'label' => 'G5', 'color' => 'rgba(220,38,38,0.08)'], ['from' => 15, 'to' => 30, 'label' => 'G4', 'color' => 'rgba(249,115,22,0.07)'], ['from' => 30, 'to' => 60, 'label' => 'G3', 'color' => 'rgba(250,204,21,0.07)']]],
            ['key' => 'uacr', 'title' => 'Albuminuria (uACR)', 'form' => 'ckd_review', 'unit' => 'mg/mmol', 'series' => [['field' => 'uacr', 'label' => 'uACR']]],
            ['key' => 'k_hb', 'title' => 'Potassium & haemoglobin', 'form' => 'ckd_review', 'series' => [['field' => 'potassium', 'label' => 'K (mmol/L)'], ['field' => 'hb', 'label' => 'Hb (g/dL)']]],
            ['key' => 'urr', 'title' => 'Urea reduction ratio', 'form' => 'dialysis', 'unit' => '%', 'series' => [['computed' => 'urr', 'label' => 'URR']], 'bands' => [['from' => 65, 'to' => 100, 'label' => 'Target ≥ 65%', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'tx_cr', 'title' => 'Transplant creatinine & tacrolimus', 'form' => 'transplant', 'series' => [['field' => 'creatinine', 'label' => 'Creatinine (µmol/L)'], ['field' => 'tacrolimus', 'label' => 'Tacrolimus (µg/L)']]],
        ];
    }

    /** CKD-EPI 2021 (race-free). Scr in µmol/L. */
    public static function egfr(float $scrUmol, float $age, bool $female): float
    {
        $scr = $scrUmol / 88.4;
        $k = $female ? 0.7 : 0.9;
        $a = $female ? -0.241 : -0.302;
        return 142 * (min($scr / $k, 1) ** $a) * (max($scr / $k, 1) ** -1.200) * (0.9938 ** $age) * ($female ? 1.012 : 1);
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'ckd_review') {
            $g = null; $a = null;
            if (($cr = self::n($d, 'creatinine')) && ($age = self::n($d, 'age')) && !empty($d['sex'])) {
                $e = self::egfr($cr, $age, $d['sex'] === 'f');
                $g = $e >= 90 ? 'G1' : ($e >= 60 ? 'G2' : ($e >= 45 ? 'G3a' : ($e >= 30 ? 'G3b' : ($e >= 15 ? 'G4' : 'G5'))));
                $out[] = self::result('egfr', 'eGFR (CKD-EPI 2021)', (int) round($e), "Stage $g", in_array($g, ['G4', 'G5'], true) ? 'alert' : (in_array($g, ['G3a', 'G3b'], true) ? 'warn' : 'normal'), 'mL/min/1.73m²');
            }
            if (($u = self::n($d, 'uacr')) !== null) {
                $a = $u < 3 ? 'A1' : ($u <= 30 ? 'A2' : 'A3');
                $out[] = self::result('acr_stage', 'Albuminuria', $a, ['A1' => 'Normal–mildly increased', 'A2' => 'Moderately increased', 'A3' => 'Severely increased'][$a], $a === 'A1' ? 'normal' : ($a === 'A2' ? 'warn' : 'alert'));
            }
            if ($g && $a) {
                $map = ['G1' => ['A1' => 'Low', 'A2' => 'Moderate', 'A3' => 'High'], 'G2' => ['A1' => 'Low', 'A2' => 'Moderate', 'A3' => 'High'],
                        'G3a' => ['A1' => 'Moderate', 'A2' => 'High', 'A3' => 'Very high'], 'G3b' => ['A1' => 'High', 'A2' => 'Very high', 'A3' => 'Very high'],
                        'G4' => ['A1' => 'Very high', 'A2' => 'Very high', 'A3' => 'Very high'], 'G5' => ['A1' => 'Very high', 'A2' => 'Very high', 'A3' => 'Very high']];
                $risk = $map[$g][$a];
                $out[] = self::result('kdigo', 'KDIGO risk', "$g$a — $risk", null, ['Low' => 'normal', 'Moderate' => 'warn', 'High' => 'alert', 'Very high' => 'alert'][$risk]);
            }
            if (($k = self::n($d, 'potassium')) !== null && $k >= 6.0) $out[] = self::result('k', 'Potassium', $k, 'Severe hyperkalaemia', 'alert', 'mmol/L');
            if (($hb = self::n($d, 'hb')) !== null && $hb < 10) $out[] = self::result('anaemia', 'Anaemia of CKD', $hb, 'Check iron; consider ESA', 'warn', 'g/dL');
            if (($bic = self::n($d, 'bicarbonate')) !== null && $bic < 22) $out[] = self::result('acidosis', 'Metabolic acidosis', $bic, 'Consider bicarbonate', 'warn', 'mmol/L');
            if ($bp = self::bpResult($d)) $out[] = $bp;
        }
        if ($formKey === 'dialysis') {
            if (($pre = self::n($d, 'urea_pre')) && ($post = self::n($d, 'urea_post')) !== null) {
                $urr = ($pre - $post) / $pre * 100;
                $out[] = self::result('urr', 'Urea reduction ratio', round($urr, 1), $urr >= 65 ? 'Adequate' : 'Below 65% target', $urr >= 65 ? 'normal' : 'warn', '%');
            }
            if (($pw = self::n($d, 'pre_weight')) && ($po = self::n($d, 'post_weight'))) $out[] = self::result('uf', 'Fluid removed', round($pw - $po, 1), null, 'normal', 'kg');
            if (($pw = self::n($d, 'pre_weight')) && ($dw = self::n($d, 'dry_weight')) && $pw - $dw > 3) $out[] = self::result('idwg', 'Interdialytic weight gain', round($pw - $dw, 1), '> 3 kg above dry weight', 'warn', 'kg');
            if (($kt = self::n($d, 'ktv')) !== null && $kt < 1.2) $out[] = self::result('ktv', 'Kt/V', $kt, 'Below 1.2', 'warn');
        }
        if ($formKey === 'access' && (($d['thrill'] ?? null) === 'absent' || in_array($d['exit_site'] ?? null, ['discharge'], true))) $out[] = self::result('access', 'Access problem', ($d['thrill'] ?? null) === 'absent' ? 'No thrill — possible thrombosis' : 'Exit-site infection', 'Urgent access review', 'alert');
        if ($formKey === 'transplant' && ($bk = self::n($d, 'bk_vl')) !== null && $bk >= 4) $out[] = self::result('bk', 'BK viraemia', $bk, '≥ 4 log — reduce immunosuppression', 'warn');
        return $out;
    }
}
