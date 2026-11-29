<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Oncology. Cancer diagnosis & TNM staging (AJCC 8th), ECOG performance status, chemotherapy cycle record
 * (BSA by Mosteller, CTCAE v5 toxicity grades), RECIST 1.1 response assessment, palliative symptom review.
 */
class Oncology extends SpecialtyModule
{
    public function key(): string { return 'oncology'; }
    public function name(): string { return 'Oncology'; }
    public function specialties(): array { return ['Oncology']; }
    public function description(): string { return 'Cancer staging (TNM), ECOG, chemotherapy cycles with BSA and CTCAE toxicity, RECIST response and symptom reviews.'; }

    private static function ctcae(): array { return [0 => 'None', 1 => 'Grade 1', 2 => 'Grade 2', 3 => 'Grade 3', 4 => 'Grade 4']; }

    public function forms(): array
    {
        return [
            ['key' => 'diagnosis', 'title' => 'Cancer diagnosis & staging', 'date_field' => 'diagnosis_date', 'fields' => [
                F::date('diagnosis_date', 'Date of diagnosis', ['required' => true]),
                F::text('primary_site', 'Primary site', ['required' => true]),
                F::text('histology', 'Histology'),
                F::select('grade', 'Grade', ['G1' => 'G1 Well differentiated', 'G2' => 'G2 Moderately', 'G3' => 'G3 Poorly', 'G4' => 'G4 Undifferentiated', 'GX' => 'GX Cannot be assessed']),
                F::section('TNM (AJCC 8th edition)'),
                F::select('t', 'T', ['TX', 'T0', 'Tis', 'T1', 'T1a', 'T1b', 'T1c', 'T2', 'T2a', 'T2b', 'T3', 'T4', 'T4a', 'T4b']),
                F::select('n', 'N', ['NX', 'N0', 'N1', 'N1a', 'N1b', 'N2', 'N2a', 'N2b', 'N3']),
                F::select('m', 'M', ['M0', 'M1', 'M1a', 'M1b', 'M1c']),
                F::select('stage', 'Stage group', ['0' => 'Stage 0', 'I' => 'Stage I', 'IA' => 'Stage IA', 'IB' => 'Stage IB', 'II' => 'Stage II', 'IIA' => 'Stage IIA', 'IIB' => 'Stage IIB', 'III' => 'Stage III', 'IIIA' => 'Stage IIIA', 'IIIB' => 'Stage IIIB', 'IIIC' => 'Stage IIIC', 'IV' => 'Stage IV', 'IVA' => 'Stage IVA', 'IVB' => 'Stage IVB']),
                F::text('biomarkers', 'Biomarkers (ER/PR/HER2, EGFR, ALK, PD-L1, MSI…)', ['cols' => 4]),
                F::select('intent', 'Treatment intent', ['curative' => 'Curative', 'adjuvant' => 'Adjuvant', 'neoadjuvant' => 'Neoadjuvant', 'palliative' => 'Palliative']),
                F::radio('mdt', 'Discussed at MDT', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Treatment plan'),
            ]],
            ['key' => 'chemo_cycle', 'title' => 'Systemic therapy cycle', 'date_field' => 'cycle_date', 'fields' => [
                F::date('cycle_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('regimen', 'Regimen', ['required' => true]),
                F::integer('cycle', 'Cycle', null, 1, 100), F::integer('day', 'Day', null, 1, 60),
                F::number('weight_kg', 'Weight', 'kg', 10, 300, ['required' => true]), F::number('height_cm', 'Height', 'cm', 50, 230, ['required' => true]),
                F::score('ecog', 'ECOG', [0 => 'Fully active', 1 => 'Restricted strenuous activity', 2 => 'Ambulatory, self-care, up > 50%', 3 => 'Limited self-care, in bed > 50%', 4 => 'Completely disabled']),
                F::section('Pre-treatment bloods'),
                F::number('neutrophils', 'Neutrophils', '×10⁹/L', 0, 100), F::integer('platelets', 'Platelets', '×10⁹/L', 0, 2000),
                F::number('hb', 'Haemoglobin', 'g/dL', 2, 25), F::integer('creatinine', 'Creatinine', 'µmol/L', 10, 2000), F::number('bilirubin', 'Bilirubin', 'µmol/L', 1, 1000),
                F::section('Toxicity since last cycle (CTCAE v5)'),
                F::score('tox_nausea', 'Nausea', self::ctcae()), F::score('tox_diarrhoea', 'Diarrhoea', self::ctcae()),
                F::score('tox_mucositis', 'Mucositis', self::ctcae()), F::score('tox_neuropathy', 'Peripheral neuropathy', self::ctcae()),
                F::score('tox_fatigue', 'Fatigue', self::ctcae()), F::score('tox_skin', 'Rash / hand-foot', self::ctcae()),
                F::radio('febrile_neutropenia', 'Febrile neutropenia since last cycle', ['no' => 'No', 'yes' => 'Yes']),
                F::select('decision', 'Decision', ['proceed' => 'Proceed full dose', 'reduce' => 'Proceed with dose reduction', 'delay' => 'Delay', 'stop' => 'Stop']),
                F::integer('dose_pct', 'Dose intensity', '%', 0, 100),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'recist', 'title' => 'Response assessment (RECIST 1.1)', 'date_field' => 'scan_date', 'fields' => [
                F::date('scan_date', 'Scan date', ['required' => true, 'default' => 'today']),
                F::select('modality', 'Modality', ['ct' => 'CT', 'mri' => 'MRI', 'pet' => 'PET-CT']),
                F::repeater('targets', 'Target lesions (max 5, ≤ 2 per organ)', [
                    F::text('site', 'Site'),
                    F::number('diameter_mm', 'Diameter (short axis for nodes)', 'mm', 0, 500),
                ], ['max_items' => 5]),
                F::number('baseline_sum', 'Baseline sum of diameters', 'mm', 0, 2500, ['default' => 'last:recist.baseline_sum']),
                F::number('nadir_sum', 'Nadir (smallest previous) sum', 'mm', 0, 2500),
                F::radio('new_lesions', 'New lesions', ['no' => 'No', 'yes' => 'Yes']),
                F::select('non_target', 'Non-target lesions', ['cr' => 'Complete response', 'non_cr_non_pd' => 'Non-CR / non-PD', 'pd' => 'Unequivocal progression', 'na' => 'None']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'symptom_review', 'title' => 'Symptom review (ESAS)', 'description' => 'Edmonton Symptom Assessment System, 0 (none) to 10 (worst).', 'fields' => array_map(
                fn ($k, $l) => F::integer($k, $l, null, 0, 10),
                ['pain', 'tiredness', 'drowsiness', 'nausea', 'appetite', 'breathlessness', 'depression', 'anxiety', 'wellbeing'],
                ['Pain', 'Tiredness', 'Drowsiness', 'Nausea', 'Lack of appetite', 'Shortness of breath', 'Depression', 'Anxiety', 'Wellbeing (worse)']
            )],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'recist', 'title' => 'Sum of target lesion diameters', 'form' => 'recist', 'unit' => 'mm', 'y_min' => 0, 'series' => [['computed' => 'sld', 'label' => 'Sum of diameters']]],
            ['key' => 'weight', 'title' => 'Weight during treatment', 'form' => 'chemo_cycle', 'unit' => 'kg', 'series' => [['field' => 'weight_kg', 'label' => 'Weight']]],
            ['key' => 'ecog', 'title' => 'ECOG performance status', 'form' => 'chemo_cycle', 'y_min' => 0, 'y_max' => 4, 'series' => [['field' => 'ecog', 'label' => 'ECOG']]],
            ['key' => 'esas', 'title' => 'ESAS total', 'form' => 'symptom_review', 'y_min' => 0, 'y_max' => 90, 'series' => [['computed' => 'esas', 'label' => 'ESAS']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'diagnosis' && str_starts_with($d['m'] ?? '', 'M1')) $out[] = self::result('metastatic', 'Metastatic disease', $d['m'], null, 'alert');
        if ($formKey === 'chemo_cycle') {
            if (($w = self::n($d, 'weight_kg')) && ($h = self::n($d, 'height_cm'))) {
                $out[] = self::result('bsa', 'BSA (Mosteller)', round(sqrt($w * $h / 3600), 2), null, 'normal', 'm²');
            }
            if (($n = self::n($d, 'neutrophils')) !== null && $n < 1.0) $out[] = self::result('neut', 'Neutrophils', $n, '< 1.0 — usually delay', 'alert', '×10⁹/L');
            if (($p = self::n($d, 'platelets')) !== null && $p < 100) $out[] = self::result('plt', 'Platelets', (int) $p, '< 100 — usually delay', 'alert', '×10⁹/L');
            $maxTox = 0; foreach ($d as $k => $v) if (str_starts_with($k, 'tox_')) $maxTox = max($maxTox, (int) $v);
            if ($maxTox >= 3) $out[] = self::result('tox', 'Grade ≥ 3 toxicity', "Grade $maxTox", 'Dose modification per protocol', 'alert');
            if (($d['febrile_neutropenia'] ?? null) === 'yes') $out[] = self::result('fn', 'Febrile neutropenia', 'Yes', 'Consider G-CSF / dose reduction', 'alert');
        }
        if ($formKey === 'recist') {
            $sum = collect($d['targets'] ?? [])->sum(fn ($t) => (float) ($t['diameter_mm'] ?? 0));
            if ($sum || !empty($d['targets'])) {
                $out[] = self::result('sld', 'Sum of diameters', $sum, null, 'normal', 'mm');
                $base = self::n($d, 'baseline_sum'); $nadir = self::n($d, 'nadir_sum') ?? $base;
                $resp = null;
                if (($d['new_lesions'] ?? null) === 'yes' || ($d['non_target'] ?? null) === 'pd') $resp = ['PD', 'Progressive disease (new lesion / non-target progression)', 'alert'];
                elseif ($nadir !== null && $sum >= $nadir * 1.2 && $sum - $nadir >= 5) $resp = ['PD', 'Progressive disease (≥ 20% and ≥ 5 mm above nadir)', 'alert'];
                elseif ($sum == 0 && in_array($d['non_target'] ?? 'na', ['cr', 'na'], true)) $resp = ['CR', 'Complete response', 'normal'];
                elseif ($base && $sum <= $base * 0.7) $resp = ['PR', 'Partial response (≥ 30% decrease from baseline)', 'normal'];
                elseif ($base) $resp = ['SD', 'Stable disease', 'normal'];
                if ($resp) $out[] = self::result('recist', 'RECIST response', $resp[0], $resp[1], $resp[2]);
            }
        }
        if ($formKey === 'symptom_review' && ($t = self::sum($d, ['pain', 'tiredness', 'drowsiness', 'nausea', 'appetite', 'breathlessness', 'depression', 'anxiety', 'wellbeing'], true)) !== null) {
            $out[] = self::result('esas', 'ESAS total', (int) $t);
            foreach (['pain' => 'Pain', 'breathlessness' => 'Breathlessness', 'depression' => 'Depression'] as $k => $l) {
                if ((self::n($d, $k) ?? 0) >= 7) $out[] = self::result("severe_$k", "Severe $l", (int) $d[$k], 'Address today', 'alert');
            }
        }
        return $out;
    }
}
