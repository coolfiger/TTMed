<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Neonatology. Newborn assessment (birth weight categories, Apgar, newborn physical exam, pulse-oximetry CCHD
 * screen per AAP 2020 algorithm), neonatal jaundice bilirubin record charted against age in hours,
 * weight & feeding (percentage change from birth weight), NICU daily review.
 */
class Neonatology extends SpecialtyModule
{
    public function key(): string { return 'neonatology'; }
    public function name(): string { return 'Neonatology'; }
    public function specialties(): array { return ['Neonatology']; }
    public function description(): string { return 'Newborn assessment with Apgar and CCHD screen, bilirubin vs age-in-hours chart, weight change from birth and NICU daily reviews.'; }

    public function forms(): array
    {
        return [
            ['key' => 'newborn', 'title' => 'Newborn assessment', 'date_field' => 'exam_date', 'fields' => [
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::date('birth_date', 'Date of birth'),
                F::integer('ga_weeks', 'Gestation at birth (weeks)', 'w', 22, 44),
                F::integer('ga_days', 'Gestation days', 'd', 0, 6),
                F::integer('birth_weight', 'Birth weight', 'g', 300, 6500),
                F::number('length_cm', 'Length', 'cm', 25, 65), F::number('hc_cm', 'Head circumference', 'cm', 18, 45),
                F::select('delivery', 'Delivery', ['svd' => 'Vaginal', 'assisted' => 'Assisted vaginal', 'cs' => 'Caesarean']),
                F::integer('apgar_1', 'Apgar 1 min', null, 0, 10), F::integer('apgar_5', 'Apgar 5 min', null, 0, 10), F::integer('apgar_10', 'Apgar 10 min', null, 0, 10),
                F::radio('resuscitation', 'Resuscitation needed', ['none' => 'None', 'stimulation' => 'Stimulation / suction', 'ppv' => 'PPV', 'cpr' => 'Chest compressions / drugs']),
                F::section('Newborn examination'),
                F::checks('normal', 'Normal', ['red_reflex' => 'Red reflex both eyes', 'palate' => 'Palate intact', 'heart' => 'Heart sounds normal', 'femoral' => 'Femoral pulses', 'hips' => 'Hips stable (Barlow / Ortolani)', 'testes' => 'Testes descended', 'spine' => 'Spine / sacrum', 'anus' => 'Anus patent', 'fontanelle' => 'Fontanelle normal', 'tone' => 'Tone & reflexes']),
                F::textarea('abnormal', 'Abnormal findings'),
                F::section('CCHD pulse-oximetry screen (≥ 24 h)'),
                F::integer('spo2_hand', 'SpO₂ right hand', '%', 50, 100),
                F::integer('spo2_foot', 'SpO₂ foot', '%', 50, 100),
                F::integer('cchd_attempt', 'Screen attempt', null, 1, 2),
                F::checks('given', 'Given', ['vit_k' => 'Vitamin K', 'hep_b' => 'Hepatitis B vaccine', 'bcg' => 'BCG', 'eye_prophylaxis' => 'Eye prophylaxis']),
            ]],
            ['key' => 'jaundice', 'title' => 'Neonatal jaundice (bilirubin)', 'fields' => [
                F::integer('age_hours', 'Age at sample', 'hours', 0, 720, ['required' => true]),
                F::integer('tsb', 'Total serum bilirubin', 'µmol/L', 0, 1000, ['required' => true]),
                F::select('method', 'Method', ['serum' => 'Serum', 'transcutaneous' => 'Transcutaneous']),
                F::integer('ga_weeks', 'Gestation at birth', 'w', 22, 44),
                F::checks('risk_factors', 'Neurotoxicity risk factors', ['haemolysis' => 'Isoimmune haemolysis / G6PD', 'sepsis' => 'Sepsis', 'acidosis' => 'Acidosis', 'albumin' => 'Albumin < 30 g/L', 'unstable' => 'Clinical instability']),
                F::number('threshold', 'Phototherapy threshold (from chart)', 'µmol/L', 0, 1000, ['help' => 'Enter the threshold from your national / AAP 2022 nomogram for this baby.']),
                F::select('action', 'Action', ['none' => 'No treatment', 'repeat' => 'Repeat level', 'phototherapy' => 'Phototherapy', 'intensive' => 'Intensive phototherapy', 'exchange' => 'Exchange transfusion']),
            ]],
            ['key' => 'weight_feeding', 'title' => 'Weight & feeding', 'date_field' => 'weigh_date', 'fields' => [
                F::date('weigh_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('weight_g', 'Weight', 'g', 300, 8000, ['required' => true]),
                F::integer('birth_weight', 'Birth weight', 'g', 300, 6500, ['default' => 'last:newborn.birth_weight']),
                F::integer('age_days', 'Age', 'days', 0, 365),
                F::select('feeding', 'Feeding', ['breast' => 'Exclusive breastfeeding', 'mixed' => 'Mixed', 'formula' => 'Formula', 'ng' => 'Tube feeding']),
                F::integer('wet_nappies', 'Wet nappies / 24 h', null, 0, 20),
                F::text('notes', 'Notes', ['cols' => 4]),
            ]],
            ['key' => 'nicu_daily', 'title' => 'NICU daily review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('day_of_life', 'Day of life', null, 0, 365),
                F::integer('weight_g', 'Weight', 'g', 300, 8000),
                F::select('resp_support', 'Respiratory support', ['air' => 'Room air', 'lfo' => 'Low-flow O₂', 'hfnc' => 'High-flow', 'cpap' => 'CPAP', 'niv' => 'NIPPV', 'ventilated' => 'Ventilated']),
                F::integer('fio2', 'FiO₂', '%', 21, 100),
                F::integer('feeds_ml_kg', 'Enteral feeds', 'mL/kg/day', 0, 300),
                F::checks('issues', 'Active issues', ['rds' => 'RDS', 'apnoea' => 'Apnoea of prematurity', 'sepsis' => 'Sepsis', 'nec' => 'NEC', 'pda' => 'PDA', 'ivh' => 'IVH', 'jaundice' => 'Jaundice', 'hypoglycaemia' => 'Hypoglycaemia', 'rop' => 'ROP screening due']),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'bili', 'title' => 'Bilirubin vs age in hours', 'form' => 'jaundice', 'x' => ['field' => 'age_hours'], 'x_type' => 'linear', 'x_label' => 'Age (hours)', 'unit' => 'µmol/L', 'series' => [['field' => 'tsb', 'label' => 'TSB'], ['field' => 'threshold', 'label' => 'Phototherapy threshold']]],
            ['key' => 'weight', 'title' => 'Weight', 'form' => 'weight_feeding', 'unit' => 'g', 'series' => [['field' => 'weight_g', 'label' => 'Weight']]],
            ['key' => 'pct', 'title' => '% change from birth weight', 'form' => 'weight_feeding', 'unit' => '%', 'series' => [['computed' => 'pct_change', 'label' => '% change']], 'bands' => [['from' => -30, 'to' => -10, 'label' => '> 10% loss', 'color' => 'rgba(220,38,38,0.06)']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'newborn') {
            if (($w = self::n($d, 'birth_weight')) !== null) {
                [$i, $l] = self::band($w, [[1000, 'Extremely low birth weight', 'alert'], [1500, 'Very low birth weight', 'alert'], [2500, 'Low birth weight', 'warn'], [4000.01, 'Normal birth weight', 'normal'], [null, 'Macrosomia (> 4000 g)', 'warn']]);
                $out[] = self::result('bw', 'Birth weight', (int) $w, $i, $l, 'g');
            }
            if (($ga = self::n($d, 'ga_weeks')) !== null && $ga < 37) $out[] = self::result('preterm', 'Preterm', (int) $ga . '+' . (int) ($d['ga_days'] ?? 0), $ga < 28 ? 'Extremely preterm' : ($ga < 32 ? 'Very preterm' : 'Moderate / late preterm'), $ga < 32 ? 'alert' : 'warn');
            if (($a5 = self::n($d, 'apgar_5')) !== null && $a5 < 7) $out[] = self::result('apgar', 'Apgar 5 min', (int) $a5, $a5 <= 3 ? 'Low' : 'Moderately abnormal', 'alert');
            $h = self::n($d, 'spo2_hand'); $f = self::n($d, 'spo2_foot');
            if ($h !== null && $f !== null) {
                // AAP 2020: pass if ≥ 95% in hand or foot and difference ≤ 3%; fail if < 90% in either; else repeat once
                if ($h < 90 || $f < 90) $out[] = self::result('cchd', 'CCHD screen', 'Fail', 'Echocardiogram / cardiology', 'alert');
                elseif (($h >= 95 || $f >= 95) && abs($h - $f) <= 3) $out[] = self::result('cchd', 'CCHD screen', 'Pass');
                else $out[] = self::result('cchd', 'CCHD screen', ((int) ($d['cchd_attempt'] ?? 1)) >= 2 ? 'Fail' : 'Repeat in 1 hour', ((int) ($d['cchd_attempt'] ?? 1)) >= 2 ? 'Echocardiogram / cardiology' : null, ((int) ($d['cchd_attempt'] ?? 1)) >= 2 ? 'alert' : 'warn');
            }
        }
        if ($formKey === 'jaundice') {
            $age = self::n($d, 'age_hours'); $tsb = self::n($d, 'tsb');
            if ($age !== null && $age < 24 && $tsb !== null && $tsb > 0) $out[] = self::result('early', 'Jaundice < 24 hours', 'Yes', 'Pathological until proven otherwise', 'alert');
            if (($th = self::n($d, 'threshold')) !== null && $tsb !== null) {
                $diff = $tsb - $th;
                $out[] = self::result('vs_threshold', 'TSB vs phototherapy threshold', ($diff >= 0 ? '+' : '') . (int) $diff, $diff >= 0 ? 'At / above threshold — phototherapy' : ($diff > -50 ? 'Within 50 µmol/L of threshold — repeat' : 'Below threshold'), $diff >= 0 ? 'alert' : ($diff > -50 ? 'warn' : 'normal'), 'µmol/L');
            }
        }
        if ($formKey === 'weight_feeding' && ($w = self::n($d, 'weight_g')) && ($b = self::n($d, 'birth_weight'))) {
            $pct = ($w - $b) / $b * 100;
            $out[] = self::result('pct_change', 'Change from birth weight', round($pct, 1), $pct <= -10 ? '> 10% loss — feeding assessment' : null, $pct <= -10 ? 'alert' : ($pct <= -7 ? 'warn' : 'normal'), '%');
            if (($d['age_days'] ?? 99) >= 14 && $w < $b) $out[] = self::result('regain', 'Not back to birth weight by 2 weeks', 'Yes', null, 'warn');
        }
        if ($formKey === 'nicu_daily' && in_array('nec', $d['issues'] ?? [], true)) $out[] = self::result('nec', 'NEC', 'Active', 'Surgical review', 'alert');
        return $out;
    }
}
