<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Pulmonology. Spirometry (FEV1/FVC, bronchodilator response, GOLD spirometric grade), COPD assessment
 * (mMRC, CAT, exacerbations → GOLD 2023 group A/B/E), GINA asthma symptom control, 6-minute walk test,
 * sleep screening (STOP-BANG, Epworth), oxygen assessment.
 */
class Pulmonology extends SpecialtyModule
{
    public function key(): string { return 'pulmonology'; }
    public function name(): string { return 'Pulmonology'; }
    public function specialties(): array { return ['Pulmonology']; }
    public function description(): string { return 'Spirometry with GOLD grading, COPD (mMRC/CAT/GOLD group), GINA asthma control, 6-minute walk and sleep-apnoea screening.'; }

    public function forms(): array
    {
        return [
            ['key' => 'spirometry', 'title' => 'Spirometry', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('Pre-bronchodilator'),
                F::number('fev1', 'FEV1', 'L', 0.1, 8, ['required' => true]),
                F::number('fvc', 'FVC', 'L', 0.1, 10, ['required' => true]),
                F::integer('fev1_pred', 'FEV1 % predicted', '%', 5, 200),
                F::integer('fvc_pred', 'FVC % predicted', '%', 5, 200),
                F::number('pef', 'PEF', 'L/min', 20, 900),
                F::section('Post-bronchodilator'),
                F::number('fev1_post', 'FEV1 post', 'L', 0.1, 8),
                F::number('fvc_post', 'FVC post', 'L', 0.1, 10),
                F::select('quality', 'Test quality (ATS/ERS)', ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D', 'E' => 'E', 'F' => 'F']),
                F::textarea('interpretation', 'Interpretation'),
            ]],
            ['key' => 'copd', 'title' => 'COPD assessment (GOLD)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('mmrc', 'mMRC dyspnoea', [0 => 'Breathless only with strenuous exercise', 1 => 'Short of breath hurrying / slight hill', 2 => 'Walks slower than peers / stops at own pace', 3 => 'Stops after ~100 m', 4 => 'Too breathless to leave the house'], ['cols' => 4]),
                F::integer('cat', 'CAT score (0–40)', null, 0, 40),
                F::integer('exac_moderate', 'Moderate exacerbations (past 12 months)', null, 0, 50),
                F::integer('exac_hospital', 'Exacerbations needing hospitalisation', null, 0, 50),
                F::integer('eos', 'Blood eosinophils', 'cells/µL', 0, 5000),
                F::select('smoking', 'Smoking', ['current' => 'Current', 'ex' => 'Ex-smoker', 'never' => 'Never']),
                F::integer('pack_years', 'Pack-years', null, 0, 300),
                F::text('inhalers', 'Inhaled therapy', ['cols' => 2]),
                F::select('technique', 'Inhaler technique', ['good' => 'Good', 'needs_work' => 'Needs improvement']),
                F::checks('non_pharm', 'Non-pharmacological', ['rehab' => 'Pulmonary rehab', 'vaccines' => 'Vaccines up to date', 'cessation' => 'Smoking cessation support', 'action_plan' => 'Self-management plan']),
                F::integer('spo2', 'Resting SpO₂', '%', 50, 100),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'asthma', 'title' => 'Asthma control (GINA)', 'description' => 'In the past 4 weeks…', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::yesno('day_symptoms', 'Daytime symptoms more than twice a week?'),
                F::yesno('night_waking', 'Any night waking due to asthma?'),
                F::yesno('reliever', 'SABA reliever needed more than twice a week?'),
                F::yesno('activity_limit', 'Any activity limitation due to asthma?'),
                F::integer('act', 'ACT score (if done, 5–25)', null, 5, 25),
                F::integer('exacerbations', 'Exacerbations needing OCS (12 months)', null, 0, 50),
                F::number('pef_best', 'PEF today', 'L/min', 20, 900),
                F::number('pef_personal_best', 'Personal best PEF', 'L/min', 20, 900),
                F::score('gina_step', 'GINA treatment step', [1 => 'Step 1', 2 => 'Step 2', 3 => 'Step 3', 4 => 'Step 4', 5 => 'Step 5']),
                F::select('technique', 'Inhaler technique', ['good' => 'Good', 'needs_work' => 'Needs improvement']),
                F::radio('action_plan', 'Written action plan', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'six_mwt', 'title' => '6-minute walk test', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('distance_m', 'Distance', 'm', 0, 1000, ['required' => true]),
                F::integer('spo2_pre', 'SpO₂ before', '%', 50, 100), F::integer('spo2_nadir', 'Lowest SpO₂', '%', 40, 100),
                F::integer('hr_pre', 'HR before', 'bpm', 30, 200), F::integer('hr_post', 'HR after', 'bpm', 30, 220),
                F::score('borg', 'Borg dyspnoea (end)', [0 => 'Nothing', 1 => 'Very slight', 2 => 'Slight', 3 => 'Moderate', 4 => 'Somewhat severe', 5 => 'Severe', 7 => 'Very severe', 9 => 'Very, very severe', 10 => 'Maximal']),
                F::integer('stops', 'Rests taken', null, 0, 20),
                F::text('oxygen', 'Oxygen during test (L/min)'),
            ]],
            ['key' => 'sleep', 'title' => 'Sleep apnoea screening', 'date_field' => 'screen_date', 'fields' => [
                F::date('screen_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('STOP-BANG'),
                F::yesno('snoring', 'Snoring loudly?'), F::yesno('tired', 'Tired / sleepy during the day?'), F::yesno('observed', 'Observed apnoea / choking?'),
                F::yesno('pressure', 'High blood pressure?'), F::yesno('bmi35', 'BMI > 35?'), F::yesno('age50', 'Age > 50?'),
                F::yesno('neck40', 'Neck circumference > 40 cm?'), F::yesno('male', 'Male?'),
                F::section('Epworth Sleepiness Scale'),
                F::integer('epworth', 'Epworth total (0–24)', null, 0, 24),
                F::section('Sleep study'),
                F::number('ahi', 'AHI', 'events/h', 0, 150),
                F::integer('odi', 'ODI', 'events/h', 0, 150),
                F::select('treatment', 'Treatment', ['none' => 'None', 'cpap' => 'CPAP', 'mad' => 'Mandibular advancement', 'weight' => 'Weight loss / positional']),
                F::number('cpap_hours', 'CPAP use (average)', 'h/night', 0, 12, ['show_if' => ['treatment' => ['cpap']]]),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'fev1', 'title' => 'FEV1 & FVC', 'form' => 'spirometry', 'unit' => 'L', 'series' => [['field' => 'fev1', 'label' => 'FEV1'], ['field' => 'fvc', 'label' => 'FVC']]],
            ['key' => 'ratio', 'title' => 'FEV1/FVC ratio', 'form' => 'spirometry', 'y_min' => 0, 'y_max' => 1, 'series' => [['computed' => 'ratio', 'label' => 'Ratio']], 'bands' => [['from' => 0, 'to' => 0.7, 'label' => 'Obstruction < 0.70', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'cat', 'title' => 'CAT score', 'form' => 'copd', 'y_min' => 0, 'y_max' => 40, 'series' => [['field' => 'cat', 'label' => 'CAT']]],
            ['key' => '6mwd', 'title' => '6-minute walk distance', 'form' => 'six_mwt', 'unit' => 'm', 'series' => [['field' => 'distance_m', 'label' => 'Distance']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        $y = fn ($k) => ($d[$k] ?? null) === 'yes';
        if ($formKey === 'spirometry' && ($f1 = self::n($d, 'fev1')) && ($fv = self::n($d, 'fvc'))) {
            $ratio = $f1 / $fv;
            $postRatio = (($a = self::n($d, 'fev1_post')) && ($b = self::n($d, 'fvc_post'))) ? $a / $b : null;
            $useRatio = $postRatio ?? $ratio;
            $out[] = self::result('ratio', 'FEV1/FVC', round($ratio, 2), $ratio < 0.7 ? 'Obstructive pattern (< 0.70)' : 'Not obstructed', $ratio < 0.7 ? 'warn' : 'normal');
            if ($useRatio < 0.7 && ($p = self::n($d, 'fev1_pred')) !== null) {
                $g = $p >= 80 ? 1 : ($p >= 50 ? 2 : ($p >= 30 ? 3 : 4));
                $out[] = self::result('gold_grade', 'GOLD spirometric grade', "GOLD $g", ['', 'Mild', 'Moderate', 'Severe', 'Very severe'][$g] . ($postRatio === null ? ' (pre-BD — confirm post-BD)' : ''), $g >= 3 ? 'alert' : 'warn');
            }
            if ($useRatio >= 0.7 && ($fp = self::n($d, 'fvc_pred')) !== null && $fp < 80) $out[] = self::result('restrictive', 'Reduced FVC with normal ratio', $fp . '%', 'Possible restriction — full PFTs', 'warn');
            if (($post = self::n($d, 'fev1_post')) !== null) {
                $ml = ($post - $f1) * 1000; $pct = ($post - $f1) / $f1 * 100;
                $sig = $pct >= 12 && $ml >= 200;
                $out[] = self::result('bdr', 'Bronchodilator response', '+' . (int) round($ml) . ' mL (' . round($pct) . '%)', $sig ? 'Significant (≥ 12% and ≥ 200 mL)' : 'Not significant', $sig ? 'warn' : 'normal');
            }
        }
        if ($formKey === 'copd') {
            $mod = (int) (self::n($d, 'exac_moderate') ?? 0); $hosp = (int) (self::n($d, 'exac_hospital') ?? 0);
            if (isset($d['mmrc']) || isset($d['cat'])) {
                $highSymptoms = (self::n($d, 'mmrc') ?? 0) >= 2 || (self::n($d, 'cat') ?? 0) >= 10;
                $group = ($mod >= 2 || $hosp >= 1) ? 'E' : ($highSymptoms ? 'B' : 'A');
                $out[] = self::result('gold_group', 'GOLD group', $group, ['A' => 'Bronchodilator', 'B' => 'LABA + LAMA', 'E' => 'LABA + LAMA (consider ICS if eos ≥ 300)'][$group], $group === 'E' ? 'alert' : ($group === 'B' ? 'warn' : 'normal'));
            }
            if (($s = self::n($d, 'spo2')) !== null && $s <= 92) $out[] = self::result('spo2', 'Resting SpO₂', (int) $s, '≤ 92% — assess for LTOT (ABG)', 'warn', '%');
        }
        if ($formKey === 'asthma') {
            $answered = count(array_filter(['day_symptoms', 'night_waking', 'reliever', 'activity_limit'], fn ($k) => isset($d[$k])));
            if ($answered === 4) {
                $n = $y('day_symptoms') + $y('night_waking') + $y('reliever') + $y('activity_limit');
                $out[] = self::result('gina', 'GINA symptom control', $n === 0 ? 'Well controlled' : ($n <= 2 ? 'Partly controlled' : 'Uncontrolled'), "$n/4 criteria", $n === 0 ? 'normal' : ($n <= 2 ? 'warn' : 'alert'));
            }
            if (($a = self::n($d, 'act')) !== null) $out[] = self::result('act', 'ACT', (int) $a, $a <= 19 ? 'Not well controlled (≤ 19)' : 'Well controlled', $a <= 19 ? 'warn' : 'normal');
            if (($p = self::n($d, 'pef_best')) && ($pb = self::n($d, 'pef_personal_best'))) {
                $pct = $p / $pb * 100;
                $out[] = self::result('pef_pct', 'PEF % personal best', (int) round($pct), $pct < 50 ? 'Severe' : ($pct < 80 ? 'Reduced' : 'Normal'), $pct < 50 ? 'alert' : ($pct < 80 ? 'warn' : 'normal'), '%');
            }
        }
        if ($formKey === 'six_mwt') {
            if (($n = self::n($d, 'spo2_nadir')) !== null && ($p = self::n($d, 'spo2_pre')) !== null && ($p - $n >= 4 || $n < 88)) $out[] = self::result('desat', 'Exertional desaturation', (int) $n . '%', 'Consider ambulatory oxygen assessment', 'warn');
            if (($dist = self::n($d, 'distance_m')) !== null && $dist < 350) $out[] = self::result('dist', '6MWD', (int) $dist, '< 350 m — higher risk', 'warn', 'm');
        }
        if ($formKey === 'sleep') {
            $keys = ['snoring', 'tired', 'observed', 'pressure', 'bmi35', 'age50', 'neck40', 'male'];
            if (count(array_filter($keys, fn ($k) => isset($d[$k])))) {
                $s = array_sum(array_map($y, $keys));
                [$i, $l] = self::band($s, [[3, 'Low risk of OSA', 'normal'], [5, 'Intermediate risk', 'warn'], [null, 'High risk of OSA', 'alert']]);
                $out[] = self::result('stopbang', 'STOP-BANG', $s . '/8', $i, $l);
            }
            if (($e = self::n($d, 'epworth')) !== null && $e > 10) $out[] = self::result('ess', 'Epworth', (int) $e, $e > 15 ? 'Severe excessive sleepiness' : 'Excessive daytime sleepiness', $e > 15 ? 'alert' : 'warn');
            if (($ahi = self::n($d, 'ahi')) !== null) {
                [$i, $l] = self::band($ahi, [[5, 'Normal', 'normal'], [15, 'Mild OSA', 'warn'], [30, 'Moderate OSA', 'warn'], [null, 'Severe OSA', 'alert']]);
                $out[] = self::result('ahi', 'AHI', $ahi, $i, $l, '/h');
            }
            if (($h = self::n($d, 'cpap_hours')) !== null && $h < 4) $out[] = self::result('cpap', 'CPAP adherence', $h, '< 4 h/night', 'warn', 'h');
        }
        return $out;
    }
}
