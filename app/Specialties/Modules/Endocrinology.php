<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Endocrinology. Diabetes review (HbA1c, CGM time-in-range per International Consensus 2019, hypoglycaemia),
 * insulin titration log, thyroid review with ACR TI-RADS nodule FNA thresholds, osteoporosis (WHO T-score),
 * obesity management.
 */
class Endocrinology extends SpecialtyModule
{
    public function key(): string { return 'endocrinology'; }
    public function name(): string { return 'Endocrinology'; }
    public function specialties(): array { return ['Endocrinology']; }
    public function description(): string { return 'Diabetes reviews with CGM metrics, insulin titration, thyroid and TI-RADS nodules, osteoporosis and obesity management.'; }

    public function forms(): array
    {
        return [
            ['key' => 'diabetes', 'title' => 'Diabetes review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Type', ['t1' => 'Type 1', 't2' => 'Type 2', 'gdm' => 'Gestational', 'lada' => 'LADA', 'mody' => 'MODY', 'secondary' => 'Secondary']),
                F::number('hba1c', 'HbA1c', '%', 3, 20), F::number('fbg', 'Fasting glucose', 'mmol/L', 1, 40),
                F::section('CGM (14-day)'),
                F::integer('tir', 'Time in range 3.9–10.0', '%', 0, 100), F::integer('tbr', 'Time below 3.9', '%', 0, 100), F::integer('tar', 'Time above 10.0', '%', 0, 100),
                F::number('cv', 'Glucose variability (CV)', '%', 0, 100),
                F::section('Hypoglycaemia & therapy'),
                F::integer('hypos', 'Hypoglycaemia episodes / month', null, 0, 200),
                F::integer('severe_hypos', 'Severe hypos (needing assistance) since last visit', null, 0, 50),
                F::radio('hypo_awareness', 'Hypoglycaemia awareness', ['normal' => 'Normal', 'impaired' => 'Impaired']),
                F::text('regimen', 'Treatment regimen', ['cols' => 2]),
                F::section('Complication screening'),
                F::number('weight_kg', 'Weight', 'kg', 20, 350), F::number('height_cm', 'Height', 'cm', 100, 230),
                F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280), F::integer('dbp', 'Diastolic BP', 'mmHg', 20, 180),
                F::number('egfr', 'eGFR', 'mL/min/1.73m²', 1, 200), F::number('uacr', 'uACR', 'mg/mmol', 0, 2000), F::number('ldl', 'LDL', 'mmol/L', 0.2, 15),
                F::select('feet', 'Foot risk', ['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High', 'active' => 'Active problem']),
                F::date('retinal', 'Last retinal screen'),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'insulin_titration', 'title' => 'Insulin titration log', 'date_field' => 'log_date', 'fields' => [
                F::date('log_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('basal_insulin', 'Basal insulin'),
                F::integer('basal_dose', 'Basal dose', 'units', 0, 500),
                F::integer('bolus_total', 'Total bolus dose', 'units/day', 0, 500),
                F::number('fbg_avg', 'Average fasting glucose (3 days)', 'mmol/L', 1, 40),
                F::number('fbg_target_high', 'Fasting target upper limit', 'mmol/L', 4, 12, ['default' => 7.0]),
                F::textarea('change', 'Dose change & reason'),
            ]],
            ['key' => 'thyroid', 'title' => 'Thyroid review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('diagnosis', 'Diagnosis', ['hypo' => 'Hypothyroidism', 'hyper_graves' => "Hyperthyroidism — Graves'", 'hyper_mng' => 'Toxic multinodular goitre', 'nodule' => 'Thyroid nodule(s)', 'cancer' => 'Thyroid cancer follow-up', 'subclinical' => 'Subclinical dysfunction']),
                F::number('tsh', 'TSH', 'mIU/L', 0, 200), F::number('ft4', 'Free T4', 'pmol/L', 0, 150), F::number('ft3', 'Free T3', 'pmol/L', 0, 60),
                F::number('trab', 'TRAb', 'IU/L', 0, 100), F::number('thyroglobulin', 'Thyroglobulin', 'µg/L', 0, 10000),
                F::text('medication', 'Medication & dose', ['cols' => 2]),
                F::repeater('nodules', 'Nodules (ACR TI-RADS)', [
                    F::select('lobe', 'Location', ['right' => 'Right lobe', 'left' => 'Left lobe', 'isthmus' => 'Isthmus']),
                    F::number('size_mm', 'Max size', 'mm', 1, 120),
                    F::score('tirads', 'TI-RADS', [1 => 'TR1 Benign', 2 => 'TR2 Not suspicious', 3 => 'TR3 Mildly suspicious', 4 => 'TR4 Moderately suspicious', 5 => 'TR5 Highly suspicious']),
                    F::text('cytology', 'FNA (Bethesda)'),
                ]),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'bone', 'title' => 'Osteoporosis assessment', 'date_field' => 'scan_date', 'fields' => [
                F::date('scan_date', 'DXA date', ['required' => true, 'default' => 'today']),
                F::number('t_spine', 'Lumbar spine T-score', null, -7, 5), F::number('t_hip', 'Total hip T-score', null, -7, 5), F::number('t_neck', 'Femoral neck T-score', null, -7, 5),
                F::number('frax_major', 'FRAX 10-yr major osteoporotic', '%', 0, 100), F::number('frax_hip', 'FRAX 10-yr hip', '%', 0, 100),
                F::radio('fragility_fracture', 'Previous fragility fracture', ['no' => 'No', 'yes' => 'Yes']),
                F::number('vit_d', 'Vitamin D', 'nmol/L', 0, 400),
                F::text('treatment', 'Treatment', ['cols' => 2]),
            ]],
            ['key' => 'obesity', 'title' => 'Weight management', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::number('weight_kg', 'Weight', 'kg', 20, 400, ['required' => true]), F::number('height_cm', 'Height', 'cm', 100, 230),
                F::number('waist_cm', 'Waist', 'cm', 40, 250),
                F::number('baseline_weight', 'Baseline weight', 'kg', 20, 400, ['default' => 'last:obesity.baseline_weight']),
                F::text('therapy', 'Therapy (lifestyle, GLP-1 RA, surgery)', ['cols' => 2]),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'hba1c', 'title' => 'HbA1c', 'form' => 'diabetes', 'unit' => '%', 'series' => [['field' => 'hba1c', 'label' => 'HbA1c']], 'bands' => [['from' => 4, 'to' => 7, 'label' => 'Typical target < 7%', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'tir', 'title' => 'CGM time in range', 'form' => 'diabetes', 'unit' => '%', 'y_min' => 0, 'y_max' => 100, 'series' => [['field' => 'tir', 'label' => 'In range'], ['field' => 'tbr', 'label' => 'Below'], ['field' => 'tar', 'label' => 'Above']]],
            ['key' => 'insulin', 'title' => 'Basal insulin vs fasting glucose', 'form' => 'insulin_titration', 'series' => [['field' => 'basal_dose', 'label' => 'Basal (units)'], ['field' => 'fbg_avg', 'label' => 'FBG (mmol/L)']]],
            ['key' => 'tsh', 'title' => 'TSH & free T4', 'form' => 'thyroid', 'series' => [['field' => 'tsh', 'label' => 'TSH (mIU/L)'], ['field' => 'ft4', 'label' => 'FT4 (pmol/L)']]],
            ['key' => 'weight', 'title' => 'Weight', 'form' => 'obesity', 'unit' => 'kg', 'series' => [['field' => 'weight_kg', 'label' => 'Weight']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'diabetes') {
            if (($a = self::n($d, 'hba1c')) !== null) {
                [$i, $l] = self::band($a, [[7.01, 'At typical target (≤ 7%)', 'normal'], [8.01, 'Above target', 'warn'], [null, 'Well above target', 'alert']]);
                $out[] = self::result('hba1c', 'HbA1c', $a, $i, $l, '%');
            }
            if (($tir = self::n($d, 'tir')) !== null) $out[] = self::result('tir', 'Time in range', (int) $tir, $tir >= 70 ? 'Meets > 70% target' : 'Below 70% target', $tir >= 70 ? 'normal' : 'warn', '%');
            if (($tbr = self::n($d, 'tbr')) !== null && $tbr > 4) $out[] = self::result('tbr', 'Time below range', (int) $tbr, '> 4% — reduce hypoglycaemia risk', 'alert', '%');
            if ((self::n($d, 'severe_hypos') ?? 0) > 0 || ($d['hypo_awareness'] ?? null) === 'impaired') $out[] = self::result('hypo_risk', 'Hypoglycaemia risk', 'High', 'Review regimen; DVLA/driving advice', 'alert');
            if ($b = self::bmi($d)) $out[] = $b;
            if ($bp = self::bpResult($d)) $out[] = $bp;
        }
        if ($formKey === 'insulin_titration' && ($f = self::n($d, 'fbg_avg')) !== null) {
            $hi = self::n($d, 'fbg_target_high') ?? 7.0;
            $out[] = self::result('titrate', 'Suggested direction', $f < 4 ? 'Reduce basal' : ($f > $hi ? 'Increase basal' : 'No change'), 'Clinician to confirm dose', $f < 4 ? 'alert' : ($f > $hi ? 'warn' : 'normal'));
        }
        if ($formKey === 'thyroid') {
            if (($t = self::n($d, 'tsh')) !== null && ($t < 0.1 || $t > 10)) $out[] = self::result('tsh', 'TSH', $t, $t < 0.1 ? 'Suppressed' : 'Markedly raised', 'warn', 'mIU/L');
            foreach ($d['nodules'] ?? [] as $i => $n) {
                $tr = (int) ($n['tirads'] ?? 0); $cm = ($n['size_mm'] ?? 0) / 10;
                if (!$tr || !$cm) continue;
                // ACR TI-RADS 2017: [FNA if ≥, follow-up if ≥] in cm
                $th = [3 => [2.5, 1.5], 4 => [1.5, 1.0], 5 => [1.0, 0.5]][$tr] ?? null;
                $rec = !$th ? ['No FNA', 'normal'] : ($cm >= $th[0] ? ['FNA recommended', 'alert'] : ($cm >= $th[1] ? ['Ultrasound follow-up', 'warn'] : ['No FNA / follow-up', 'normal']));
                $out[] = self::result('nodule_' . $i, 'Nodule ' . ($i + 1) . " (TR$tr, " . ($n['size_mm']) . ' mm)', $rec[0], null, $rec[1]);
            }
        }
        if ($formKey === 'bone') {
            $scores = array_filter([self::n($d, 't_spine'), self::n($d, 't_hip'), self::n($d, 't_neck')], fn ($v) => $v !== null);
            if ($scores) {
                $min = min($scores);
                [$i, $l] = self::band($min, [[-2.5 + 0.0001, 'Osteoporosis (≤ −2.5)', 'alert'], [-1.0, 'Osteopenia', 'warn'], [null, 'Normal', 'normal']]);
                $out[] = self::result('who_bmd', 'Lowest T-score', $min, $i, $l);
            }
            if (($d['fragility_fracture'] ?? null) === 'yes') $out[] = self::result('fracture', 'Fragility fracture', 'Yes', 'Treat regardless of BMD', 'alert');
            if (($v = self::n($d, 'vit_d')) !== null && $v < 50) $out[] = self::result('vitd', 'Vitamin D', $v, $v < 25 ? 'Deficient' : 'Insufficient', 'warn', 'nmol/L');
        }
        if ($formKey === 'obesity') {
            if ($b = self::bmi($d)) $out[] = $b;
            if (($w = self::n($d, 'weight_kg')) && ($b0 = self::n($d, 'baseline_weight'))) {
                $pct = ($b0 - $w) / $b0 * 100;
                $out[] = self::result('loss', 'Weight change from baseline', round(-$pct, 1), $pct >= 5 ? 'Clinically meaningful loss (≥ 5%)' : null, 'normal', '%');
            }
        }
        return $out;
    }
}
