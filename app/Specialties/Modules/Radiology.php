<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Radiology. Structured imaging report with ACR reporting systems (BI-RADS, TI-RADS, LI-RADS, Lung-RADS, O-RADS,
 * PI-RADS), critical result communication, contrast reaction record, radiation dose record.
 */
class Radiology extends SpecialtyModule
{
    public function key(): string { return 'radiology'; }
    public function name(): string { return 'Radiology'; }
    public function specialties(): array { return ['Radiology']; }
    public function description(): string { return 'Structured imaging reports with RADS categories, critical result communication, contrast reactions and radiation dose records.'; }

    public function forms(): array
    {
        return [
            ['key' => 'report', 'title' => 'Structured imaging report', 'date_field' => 'study_date', 'fields' => [
                F::date('study_date', 'Study date', ['required' => true, 'default' => 'today']),
                F::select('modality', 'Modality', ['xr' => 'X-ray', 'us' => 'Ultrasound', 'ct' => 'CT', 'mri' => 'MRI', 'mammo' => 'Mammography', 'fluoro' => 'Fluoroscopy', 'nm' => 'Nuclear medicine', 'dexa' => 'DXA'], ['required' => true]),
                F::text('body_part', 'Examination', ['required' => true, 'cols' => 2]),
                F::text('accession', 'Accession number'),
                F::text('clinical_info', 'Clinical information', ['cols' => 4]),
                F::text('technique', 'Technique', ['cols' => 2]),
                F::select('contrast', 'Contrast', ['none' => 'None', 'iv' => 'IV iodinated', 'gad' => 'Gadolinium', 'oral' => 'Oral', 'us' => 'Ultrasound contrast']),
                F::text('comparison', 'Comparison', ['cols' => 2]),
                F::textarea('findings', 'Findings', ['required' => true]),
                F::textarea('impression', 'Impression', ['required' => true]),
                F::section('Reporting system category (if applicable)'),
                F::select('rads_system', 'System', ['none' => 'None', 'birads' => 'BI-RADS (breast)', 'tirads' => 'TI-RADS (thyroid)', 'lirads' => 'LI-RADS (liver)', 'lungrads' => 'Lung-RADS', 'orads' => 'O-RADS (adnexa)', 'pirads' => 'PI-RADS (prostate)']),
                F::select('rads_category', 'Category', ['0' => '0', '1' => '1', '2' => '2', '3' => '3', '4' => '4', '4A' => '4A', '4B' => '4B', '4C' => '4C', '4X' => '4X', '5' => '5', '6' => '6', 'LR-M' => 'LR-M', 'LR-TIV' => 'LR-TIV'], ['show_if' => ['rads_system' => ['birads', 'tirads', 'lirads', 'lungrads', 'orads', 'pirads']]]),
                F::select('breast_density', 'Breast density', ['a' => 'a — Almost entirely fatty', 'b' => 'b — Scattered fibroglandular', 'c' => 'c — Heterogeneously dense', 'd' => 'd — Extremely dense'], ['show_if' => ['rads_system' => ['birads']]]),
                F::textarea('recommendation', 'Recommendation'),
                F::section('Critical / urgent result'),
                F::radio('critical', 'Critical or unexpected significant finding', ['no' => 'No', 'yes' => 'Yes']),
                F::text('communicated_to', 'Communicated to', ['show_if' => ['critical' => ['yes']]]),
                F::time('communicated_at', 'Time communicated', ['show_if' => ['critical' => ['yes']]]),
                F::select('communication_method', 'Method', ['phone' => 'Telephone', 'in_person' => 'In person', 'secure_message' => 'Secure message'], ['show_if' => ['critical' => ['yes']]]),
            ]],
            ['key' => 'contrast_reaction', 'title' => 'Contrast reaction', 'date_field' => 'event_date', 'fields' => [
                F::date('event_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('agent', 'Agent', ['iodinated' => 'Iodinated', 'gadolinium' => 'Gadolinium', 'other' => 'Other']),
                F::text('product', 'Product & volume'),
                F::select('severity', 'Severity (ACR)', ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe / life-threatening'], ['required' => true]),
                F::checks('features', 'Features', ['urticaria' => 'Urticaria', 'itch' => 'Pruritus', 'nausea' => 'Nausea / vomiting', 'bronchospasm' => 'Bronchospasm', 'laryngeal' => 'Laryngeal oedema', 'hypotension' => 'Hypotension', 'vasovagal' => 'Vasovagal', 'extravasation' => 'Extravasation']),
                F::textarea('treatment', 'Treatment given'),
                F::radio('allergy_recorded', 'Added to allergy list', ['yes' => 'Yes', 'no' => 'No']),
            ]],
            ['key' => 'dose', 'title' => 'Radiation dose record', 'date_field' => 'study_date', 'fields' => [
                F::date('study_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('exam', 'Examination', ['required' => true, 'cols' => 2]),
                F::number('ctdi_vol', 'CTDIvol', 'mGy', 0, 500), F::number('dlp', 'DLP', 'mGy·cm', 0, 20000),
                F::number('dap', 'Dose-area product', 'Gy·cm²', 0, 2000), F::number('fluoro_min', 'Fluoroscopy time', 'min', 0, 600),
                F::number('effective_dose', 'Effective dose (estimated)', 'mSv', 0, 200),
                F::radio('pregnancy_checked', 'Pregnancy status checked', ['yes' => 'Yes', 'na' => 'N/A']),
            ]],
        ];
    }

    public function charts(): array
    {
        return [['key' => 'dose', 'title' => 'Cumulative effective dose per study', 'form' => 'dose', 'unit' => 'mSv', 'series' => [['field' => 'effective_dose', 'label' => 'Effective dose']]]];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'report') {
            $sys = $d['rads_system'] ?? 'none'; $cat = (string) ($d['rads_category'] ?? '');
            if ($sys !== 'none' && $cat !== '') {
                $high = in_array($cat, ['4', '4A', '4B', '4C', '4X', '5', '6', 'LR-M', 'LR-TIV'], true);
                $mid = $cat === '3' || $cat === '0';
                $out[] = self::result('rads', strtoupper(str_replace('rads', '-RADS', $sys)), $cat, $high ? 'Suspicious — ensure follow-up / tissue diagnosis' : ($mid ? 'Short-interval follow-up or further imaging' : 'Benign / negative'), $high ? 'alert' : ($mid ? 'warn' : 'normal'));
            }
            if (($d['critical'] ?? null) === 'yes') {
                $out[] = empty($d['communicated_to'])
                    ? self::result('critical', 'Critical finding not yet communicated', 'Yes', 'Communicate and document', 'alert')
                    : self::result('critical', 'Critical finding communicated', $d['communicated_to'] . (!empty($d['communicated_at']) ? ' at ' . $d['communicated_at'] : ''), null, 'warn');
            }
        }
        if ($formKey === 'contrast_reaction' && ($d['severity'] ?? null) === 'severe') $out[] = self::result('severe', 'Severe contrast reaction', 'Yes', 'Premedication / alternative imaging in future', 'alert');
        if ($formKey === 'dose' && ($e = self::n($d, 'effective_dose')) !== null && $e >= 10) $out[] = self::result('dose', 'High effective dose', $e, '≥ 10 mSv', 'warn', 'mSv');
        return $out;
    }
}
