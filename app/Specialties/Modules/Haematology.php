<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Haematology. Full blood count review, anticoagulation (INR) clinic log with target range,
 * transfusion record (product, unit numbers, reactions), sickle cell disease review / crisis, iron studies.
 */
class Haematology extends SpecialtyModule
{
    public function key(): string { return 'haematology'; }
    public function name(): string { return 'Haematology'; }
    public function specialties(): array { return ['Haematology']; }
    public function description(): string { return 'FBC and iron reviews, warfarin INR clinic with target band, transfusion records and sickle cell disease care.'; }

    public function forms(): array
    {
        return [
            ['key' => 'fbc_review', 'title' => 'Blood count & iron review', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::number('hb', 'Haemoglobin', 'g/dL', 1, 25), F::number('mcv', 'MCV', 'fL', 40, 150),
                F::number('wbc', 'WBC', '×10⁹/L', 0, 500), F::number('neutrophils', 'Neutrophils', '×10⁹/L', 0, 300), F::number('lymphocytes', 'Lymphocytes', '×10⁹/L', 0, 400),
                F::integer('platelets', 'Platelets', '×10⁹/L', 0, 3000),
                F::number('ferritin', 'Ferritin', 'µg/L', 0, 50000), F::number('tsat', 'Transferrin saturation', '%', 0, 100),
                F::number('b12', 'Vitamin B12', 'ng/L', 0, 5000), F::number('folate', 'Folate', 'µg/L', 0, 100),
                F::number('retics', 'Reticulocytes', '×10⁹/L', 0, 1000), F::integer('ldh', 'LDH', 'U/L', 0, 20000),
                F::text('film', 'Blood film', ['cols' => 2]),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'inr', 'title' => 'Anticoagulation (INR) clinic', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('indication', 'Indication', ['af' => 'Atrial fibrillation', 'vte' => 'VTE', 'mech_mitral' => 'Mechanical mitral valve', 'mech_aortic' => 'Mechanical aortic valve', 'aps' => 'Antiphospholipid syndrome', 'other' => 'Other']),
                F::number('target_low', 'Target INR low', null, 1, 5, ['default' => 'last:inr.target_low']),
                F::number('target_high', 'Target INR high', null, 1.5, 5, ['default' => 'last:inr.target_high']),
                F::number('inr', 'INR', null, 0.5, 15, ['required' => true]),
                F::number('weekly_dose', 'Weekly warfarin dose', 'mg', 0, 200),
                F::number('new_weekly_dose', 'New weekly dose', 'mg', 0, 200),
                F::checks('factors', 'Contributing factors', ['missed' => 'Missed doses', 'extra' => 'Extra doses', 'new_drug' => 'New medication / antibiotic', 'diet' => 'Diet change', 'alcohol' => 'Alcohol', 'illness' => 'Illness']),
                F::radio('bleeding', 'Bleeding', ['none' => 'None', 'minor' => 'Minor', 'major' => 'Major']),
                F::date('next_test', 'Next INR test'),
            ]],
            ['key' => 'transfusion', 'title' => 'Transfusion record', 'date_field' => 'transfusion_date', 'fields' => [
                F::date('transfusion_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('indication', 'Indication', ['required' => true, 'cols' => 2]),
                F::number('pre_hb', 'Pre-transfusion Hb', 'g/dL', 1, 25),
                F::radio('consent', 'Consent documented', ['yes' => 'Yes', 'no' => 'No (emergency)'], ['required' => true]),
                F::repeater('units', 'Units', [
                    F::select('product', 'Product', ['rbc' => 'Red cells', 'platelets' => 'Platelets', 'ffp' => 'FFP', 'cryo' => 'Cryoprecipitate']),
                    F::text('unit_number', 'Unit / donation number'),
                    F::text('blood_group', 'Group'),
                    F::time('start', 'Start'), F::time('end', 'End'),
                    F::text('checked_by', 'Bedside check by'),
                ], ['max_items' => 12]),
                F::radio('reaction', 'Transfusion reaction', ['none' => 'None', 'febrile' => 'Febrile non-haemolytic', 'allergic' => 'Allergic', 'taco' => 'TACO', 'trali' => 'TRALI', 'haemolytic' => 'Haemolytic', 'other' => 'Other']),
                F::number('post_hb', 'Post-transfusion Hb', 'g/dL', 1, 25),
                F::textarea('notes', 'Notes / haemovigilance report'),
            ]],
            ['key' => 'sickle_cell', 'title' => 'Sickle cell disease review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('genotype', 'Genotype', ['SS' => 'HbSS', 'SC' => 'HbSC', 'Sbeta0' => 'HbSβ⁰', 'Sbeta_plus' => 'HbSβ⁺', 'other' => 'Other']),
                F::radio('event', 'Visit type', ['routine' => 'Routine review', 'crisis' => 'Acute painful crisis', 'acs' => 'Acute chest syndrome', 'other_acute' => 'Other acute complication']),
                F::integer('pain', 'Pain score (0–10)', null, 0, 10),
                F::number('hb', 'Haemoglobin', 'g/dL', 1, 20), F::number('hbf', 'HbF', '%', 0, 100), F::number('retics', 'Reticulocytes', '×10⁹/L', 0, 1000),
                F::integer('spo2', 'SpO₂', '%', 50, 100), F::number('temp', 'Temperature', '°C', 33, 43),
                F::integer('crises_year', 'Painful crises in past 12 months', null, 0, 100),
                F::text('hydroxyurea', 'Hydroxyurea dose', ['cols' => 2]),
                F::checks('prevention', 'Preventive care', ['penicillin' => 'Penicillin prophylaxis', 'folic_acid' => 'Folic acid', 'vaccines' => 'Pneumococcal / meningococcal vaccines', 'tcd' => 'Transcranial Doppler (children)', 'eyes' => 'Retinal screen', 'echo' => 'Echo']),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'inr', 'title' => 'INR', 'form' => 'inr', 'y_min' => 0, 'series' => [['field' => 'inr', 'label' => 'INR'], ['field' => 'target_low', 'label' => 'Target low'], ['field' => 'target_high', 'label' => 'Target high']]],
            ['key' => 'hb', 'title' => 'Haemoglobin', 'form' => 'fbc_review', 'unit' => 'g/dL', 'series' => [['field' => 'hb', 'label' => 'Hb']]],
            ['key' => 'plt', 'title' => 'Platelets & neutrophils', 'form' => 'fbc_review', 'series' => [['field' => 'platelets', 'label' => 'Platelets'], ['field' => 'neutrophils', 'label' => 'Neutrophils']]],
            ['key' => 'scd', 'title' => 'Sickle cell — Hb & HbF', 'form' => 'sickle_cell', 'series' => [['field' => 'hb', 'label' => 'Hb (g/dL)'], ['field' => 'hbf', 'label' => 'HbF (%)']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'fbc_review') {
            if (($hb = self::n($d, 'hb')) !== null && $hb < 10) {
                $type = ($m = self::n($d, 'mcv')) === null ? '' : ($m < 80 ? 'microcytic' : ($m > 100 ? 'macrocytic' : 'normocytic'));
                $out[] = self::result('anaemia', 'Anaemia', $hb, trim("$type anaemia" . ($hb < 7 ? ' — severe' : '')), $hb < 7 ? 'alert' : 'warn', 'g/dL');
            }
            if (($f = self::n($d, 'ferritin')) !== null && $f < 30) $out[] = self::result('iron', 'Iron deficiency', $f, 'Ferritin < 30 µg/L', 'warn', 'µg/L');
            if (($n = self::n($d, 'neutrophils')) !== null && $n < 1.0) $out[] = self::result('neutropenia', 'Neutropenia', $n, $n < 0.5 ? 'Severe — infection risk' : 'Moderate', 'alert', '×10⁹/L');
            if (($p = self::n($d, 'platelets')) !== null && ($p < 50 || $p > 1000)) $out[] = self::result('plt', 'Platelets', (int) $p, $p < 50 ? 'Severe thrombocytopenia' : 'Extreme thrombocytosis', 'alert', '×10⁹/L');
            if (($w = self::n($d, 'wbc')) !== null && $w > 50) $out[] = self::result('wbc', 'Leucocytosis', $w, '> 50 — urgent film / haematology', 'alert', '×10⁹/L');
        }
        if ($formKey === 'inr' && ($inr = self::n($d, 'inr')) !== null) {
            $lo = self::n($d, 'target_low') ?? 2.0; $hi = self::n($d, 'target_high') ?? 3.0;
            if ($inr >= 8) $out[] = self::result('inr', 'INR', $inr, '≥ 8 — stop warfarin, vitamin K per protocol', 'alert');
            elseif ($inr > $hi) $out[] = self::result('inr', 'INR', $inr, "Above target ({$lo}–{$hi})", $inr >= 5 ? 'alert' : 'warn');
            elseif ($inr < $lo) $out[] = self::result('inr', 'INR', $inr, "Below target ({$lo}–{$hi})", 'warn');
            else $out[] = self::result('inr', 'INR', $inr, "In range ({$lo}–{$hi})");
            if (($d['bleeding'] ?? null) === 'major') $out[] = self::result('bleed', 'Major bleeding', 'Yes', 'Emergency reversal', 'alert');
        }
        if ($formKey === 'transfusion') {
            $out[] = self::result('units', 'Units transfused', count($d['units'] ?? []));
            if (!in_array($d['reaction'] ?? 'none', ['none'], true)) $out[] = self::result('reaction', 'Transfusion reaction', $d['reaction'], 'Report to blood bank / haemovigilance', 'alert');
        }
        if ($formKey === 'sickle_cell') {
            if (($d['event'] ?? null) === 'acs' || (($s = self::n($d, 'spo2')) !== null && $s < 94)) $out[] = self::result('acs', 'Acute chest syndrome risk', 'Yes', 'Senior review, CXR, oxygen, antibiotics', 'alert');
            if (($t = self::n($d, 'temp')) !== null && $t >= 38.0) $out[] = self::result('fever', 'Fever', $t, 'Functional asplenia — urgent antibiotics', 'alert', '°C');
            if ((self::n($d, 'crises_year') ?? 0) >= 3) $out[] = self::result('crises', 'Frequent crises', (int) $d['crises_year'], 'Indication for hydroxyurea', 'warn');
        }
        return $out;
    }
}
