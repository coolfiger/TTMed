<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Occupational Medicine. Fitness-for-work assessment (pre-employment / periodic / return to work), workplace
 * injury record, health surveillance (noise audiometry, spirometry, blood lead), return-to-work plan.
 */
class OccupationalMedicine extends SpecialtyModule
{
    public function key(): string { return 'occupational_medicine'; }
    public function name(): string { return 'Occupational Medicine'; }
    public function specialties(): array { return ['Occupational Medicine']; }
    public function description(): string { return 'Fitness-for-work assessments, workplace injury records, health surveillance (noise, spirometry, lead) and return-to-work plans.'; }

    public function forms(): array
    {
        return [
            ['key' => 'fitness', 'title' => 'Fitness for work assessment', 'date_field' => 'assess_date', 'fields' => array_merge([
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Assessment type', ['pre_employment' => 'Pre-employment', 'periodic' => 'Periodic', 'return' => 'Return to work', 'ill_health' => 'Ill-health / capability', 'fitness_task' => 'Fitness for specific task']),
                F::text('employer', 'Employer'), F::text('job_title', 'Job title', ['required' => true]),
                F::checks('hazards', 'Job hazards', ['heights' => 'Working at heights', 'driving' => 'Safety-critical driving', 'machinery' => 'Heavy machinery', 'manual_handling' => 'Manual handling', 'noise' => 'Noise', 'dust' => 'Dust / fumes', 'chemicals' => 'Chemicals', 'night_shift' => 'Night shifts', 'confined' => 'Confined spaces', 'food' => 'Food handling', 'healthcare' => 'Patient contact']),
            ], self::vitalFields(true), [
                F::select('vision', 'Vision', ['meets' => 'Meets job standard', 'corrected' => 'Meets with correction', 'fails' => 'Does not meet']),
                F::select('hearing', 'Hearing', ['normal' => 'Normal', 'impaired' => 'Impaired']),
                F::textarea('relevant_conditions', 'Relevant health conditions (with consent)'),
                F::select('outcome', 'Outcome', ['fit' => 'Fit', 'fit_restrictions' => 'Fit with restrictions / adjustments', 'temp_unfit' => 'Temporarily unfit', 'unfit' => 'Permanently unfit for this role'], ['required' => true]),
                F::textarea('restrictions', 'Restrictions / adjustments', ['show_if' => ['outcome' => ['fit_restrictions', 'temp_unfit']]]),
                F::date('review_date', 'Review date'),
                F::radio('consent_share', 'Consent to share outcome with employer', ['yes' => 'Yes', 'no' => 'No'], ['required' => true]),
            ])],
            ['key' => 'injury', 'title' => 'Workplace injury / illness', 'date_field' => 'injury_date', 'fields' => [
                F::date('injury_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('employer', 'Employer'),
                F::select('mechanism', 'Mechanism', ['slip_trip' => 'Slip / trip', 'fall_height' => 'Fall from height', 'manual_handling' => 'Manual handling', 'struck' => 'Struck by object', 'machinery' => 'Machinery', 'cut' => 'Cut / laceration', 'chemical' => 'Chemical exposure', 'needlestick' => 'Needlestick / sharps', 'vehicle' => 'Vehicle', 'violence' => 'Violence', 'other' => 'Other']),
                F::text('body_part', 'Body part / injury', ['cols' => 2]),
                F::textarea('description', 'Description'),
                F::integer('days_lost', 'Days lost', null, 0, 1000),
                F::radio('reportable', 'Reportable to regulator (e.g. OSH Agency)', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('needlestick_pep', 'Post-exposure prophylaxis offered', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A'], ['show_if' => ['mechanism' => ['needlestick']]]),
                F::textarea('treatment', 'Treatment'),
            ]],
            ['key' => 'surveillance', 'title' => 'Health surveillance', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::checks('exposures', 'Exposures', ['noise' => 'Noise', 'dust' => 'Respirable dust / silica', 'asthmagens' => 'Respiratory sensitisers', 'lead' => 'Lead', 'solvents' => 'Solvents', 'vibration' => 'Hand-arm vibration', 'radiation' => 'Ionising radiation', 'skin' => 'Skin sensitisers']),
                F::section('Audiometry'),
                F::integer('r_4k', 'Right 4 kHz', 'dB HL', -10, 120), F::integer('l_4k', 'Left 4 kHz', 'dB HL', -10, 120),
                F::number('r_pta', 'Right PTA (0.5–4 kHz)', 'dB HL', -10, 120), F::number('l_pta', 'Left PTA (0.5–4 kHz)', 'dB HL', -10, 120),
                F::section('Spirometry'),
                F::number('fev1', 'FEV1', 'L', 0.1, 8), F::number('fvc', 'FVC', 'L', 0.1, 10),
                F::section('Biological monitoring'),
                F::number('blood_lead', 'Blood lead', 'µg/dL', 0, 200),
                F::select('outcome', 'Outcome', ['satisfactory' => 'Satisfactory', 'refer' => 'Refer for assessment', 'restrict' => 'Restrict exposure']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'return_to_work', 'title' => 'Return-to-work plan', 'date_field' => 'plan_date', 'fields' => [
                F::date('plan_date', 'Date', ['required' => true, 'default' => 'today']),
                F::date('return_date', 'Planned return date'),
                F::repeater('phases', 'Phased return', [
                    F::text('week', 'Week(s)'), F::integer('hours', 'Hours / week', null, 0, 80), F::text('duties', 'Duties'),
                ]),
                F::checks('adjustments', 'Adjustments', ['reduced_hours' => 'Reduced hours', 'light_duties' => 'Light duties', 'no_lifting' => 'No heavy lifting', 'no_driving' => 'No driving', 'no_nights' => 'No night shifts', 'workstation' => 'Workstation assessment', 'remote' => 'Remote working', 'breaks' => 'Extra breaks']),
                F::date('review_date', 'Review date'),
                F::textarea('notes', 'Notes'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'hearing', 'title' => 'Surveillance audiometry (4 kHz)', 'form' => 'surveillance', 'reverse_y' => true, 'unit' => 'dB HL', 'series' => [['field' => 'r_4k', 'label' => 'Right 4 kHz'], ['field' => 'l_4k', 'label' => 'Left 4 kHz']]],
            ['key' => 'fev1', 'title' => 'Surveillance FEV1', 'form' => 'surveillance', 'unit' => 'L', 'series' => [['field' => 'fev1', 'label' => 'FEV1'], ['field' => 'fvc', 'label' => 'FVC']]],
            ['key' => 'lead', 'title' => 'Blood lead', 'form' => 'surveillance', 'unit' => 'µg/dL', 'series' => [['field' => 'blood_lead', 'label' => 'Blood lead']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'fitness') {
            $o = $d['outcome'] ?? null;
            if ($o) $out[] = self::result('outcome', 'Fitness outcome', ['fit' => 'Fit', 'fit_restrictions' => 'Fit with restrictions', 'temp_unfit' => 'Temporarily unfit', 'unfit' => 'Unfit'][$o], null, $o === 'fit' ? 'normal' : ($o === 'unfit' ? 'alert' : 'warn'));
            if ($bp = self::bpResult($d)) $out[] = $bp;
            if (($d['consent_share'] ?? null) === 'no') $out[] = self::result('consent', 'No consent to share', 'Outcome not to be released', null, 'warn');
        }
        if ($formKey === 'injury' && ($d['reportable'] ?? null) === 'yes') $out[] = self::result('reportable', 'Reportable incident', 'Yes', 'Notify regulator within statutory timeframe', 'warn');
        if ($formKey === 'surveillance') {
            if (($pb = self::n($d, 'blood_lead')) !== null && $pb >= 20) $out[] = self::result('lead', 'Blood lead', $pb, $pb >= 30 ? 'Remove from exposure' : 'Elevated — reduce exposure', $pb >= 30 ? 'alert' : 'warn', 'µg/dL');
            if (($f1 = self::n($d, 'fev1')) && ($fv = self::n($d, 'fvc')) && $f1 / $fv < 0.7) $out[] = self::result('ratio', 'FEV1/FVC', round($f1 / $fv, 2), 'Obstruction — refer', 'warn');
            foreach (['r' => 'Right', 'l' => 'Left'] as $e => $n) {
                if (($p = self::n($d, "{$e}_pta")) !== null) { [$i, $l] = Ent::whoGrade($p); $out[] = self::result("{$e}_pta", "$n PTA", $p, $i, $l, 'dB HL'); }
            }
        }
        return $out;
    }
}
