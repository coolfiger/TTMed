<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Internal Medicine. Problem-oriented review, medication reconciliation, Charlson Comorbidity Index
 * (Charlson 1987, age-adjusted), inpatient-style NEWS2 observations.
 */
class InternalMedicine extends SpecialtyModule
{
    public function key(): string { return 'internal_medicine'; }
    public function name(): string { return 'Internal Medicine'; }
    public function specialties(): array { return ['Internal Medicine']; }
    public function description(): string { return 'Problem-oriented reviews, medication reconciliation, Charlson comorbidity index and NEWS2 observations.'; }

    public function forms(): array
    {
        return [
            ['key' => 'problem_review', 'title' => 'Problem-oriented review', 'date_field' => 'review_date_done', 'fields' => array_merge([
                F::date('review_date_done', 'Date', ['required' => true, 'default' => 'today']),
            ], self::vitalFields(true), [
                F::repeater('problems', 'Active problems', [
                    F::text('problem', 'Problem'),
                    F::select('status', 'Status', ['new' => 'New', 'improving' => 'Improving', 'stable' => 'Stable', 'worsening' => 'Worsening', 'resolved' => 'Resolved']),
                    F::text('plan', 'Plan'),
                ]),
                F::section('Key results'),
                F::number('hb', 'Haemoglobin', 'g/dL', 2, 25), F::number('wbc', 'WBC', '×10⁹/L', 0, 300),
                F::number('sodium', 'Sodium', 'mmol/L', 90, 200), F::number('potassium', 'Potassium', 'mmol/L', 1, 10),
                F::number('creatinine', 'Creatinine', 'µmol/L', 10, 2000), F::number('hba1c', 'HbA1c', '%', 3, 20),
                F::number('crp', 'CRP', 'mg/L', 0, 500), F::number('alt', 'ALT', 'U/L', 0, 5000),
            ], self::planFields())],
            ['key' => 'med_rec', 'title' => 'Medication reconciliation', 'fields' => [
                F::select('source', 'Source', ['patient' => 'Patient / carer', 'pharmacy' => 'Pharmacy record', 'gp_list' => 'GP list', 'discharge' => 'Discharge summary', 'pill_bottles' => 'Medication containers']),
                F::repeater('medications', 'Medications', [
                    F::text('drug', 'Drug'), F::text('dose', 'Dose / frequency'),
                    F::select('action', 'Action', ['continue' => 'Continue', 'change' => 'Change dose', 'stop' => 'Stop', 'start' => 'Start', 'hold' => 'Hold']),
                    F::text('reason', 'Reason'),
                ], ['max_items' => 40]),
                F::checks('flags', 'Flags', ['polypharmacy' => '≥ 10 medicines', 'interaction' => 'Interaction identified', 'renal_dose' => 'Renal dose adjustment', 'high_risk' => 'High-risk drug (anticoagulant / insulin / opioid)', 'adherence' => 'Adherence concern']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'charlson', 'title' => 'Charlson Comorbidity Index', 'fields' => [
                F::integer('age', 'Age', 'years', 0, 120, ['required' => true]),
                F::checks('one', 'Conditions (1 point each)', ['mi' => 'Myocardial infarction', 'chf' => 'Congestive heart failure', 'pvd' => 'Peripheral vascular disease', 'cva' => 'Cerebrovascular disease / TIA', 'dementia' => 'Dementia', 'cpd' => 'Chronic pulmonary disease', 'ctd' => 'Connective tissue disease', 'pud' => 'Peptic ulcer disease', 'liver_mild' => 'Mild liver disease', 'dm' => 'Diabetes (uncomplicated)']),
                F::checks('two', 'Conditions (2 points each)', ['hemiplegia' => 'Hemiplegia', 'renal' => 'Moderate–severe CKD', 'dm_organ' => 'Diabetes with end-organ damage', 'tumour' => 'Solid tumour (localised)', 'leukaemia' => 'Leukaemia', 'lymphoma' => 'Lymphoma']),
                F::checks('three', 'Conditions (3 points)', ['liver_severe' => 'Moderate–severe liver disease']),
                F::checks('six', 'Conditions (6 points each)', ['metastatic' => 'Metastatic solid tumour', 'aids' => 'AIDS']),
            ]],
            ['key' => 'observations', 'title' => 'Observations (NEWS2)', 'fields' => array_merge(self::vitalFields(), [
                F::radio('on_oxygen', 'Supplemental oxygen', ['no' => 'No (air)', 'yes' => 'Yes']),
                F::radio('consciousness', 'Consciousness', ['alert' => 'Alert', 'cvpu' => 'New confusion / voice / pain / unresponsive']),
                F::textarea('response', 'Escalation / response'),
            ])],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'news2', 'title' => 'NEWS2', 'form' => 'observations', 'y_min' => 0, 'y_max' => 20, 'series' => [['computed' => 'news2', 'label' => 'NEWS2']], 'bands' => [['from' => 5, 'to' => 20, 'label' => 'Urgent response', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'bp', 'title' => 'Blood pressure', 'form' => 'problem_review', 'unit' => 'mmHg', 'series' => [['field' => 'sbp', 'label' => 'Systolic'], ['field' => 'dbp', 'label' => 'Diastolic']]],
            ['key' => 'renal', 'title' => 'Creatinine', 'form' => 'problem_review', 'unit' => 'µmol/L', 'series' => [['field' => 'creatinine', 'label' => 'Creatinine']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'problem_review') {
            if ($bp = self::bpResult($d)) $out[] = $bp;
            if (($k = self::n($d, 'potassium')) !== null && ($k < 3.0 || $k > 6.0)) $out[] = self::result('k', 'Potassium', $k, $k < 3 ? 'Severe hypokalaemia' : 'Severe hyperkalaemia', 'alert', 'mmol/L');
            if (($na = self::n($d, 'sodium')) !== null && ($na < 125 || $na > 155)) $out[] = self::result('na', 'Sodium', $na, 'Severely abnormal', 'alert', 'mmol/L');
            $worse = collect($d['problems'] ?? [])->where('status', 'worsening')->count();
            if ($worse) $out[] = self::result('worsening', 'Worsening problems', $worse, null, 'warn');
        }
        if ($formKey === 'med_rec') {
            $n = collect($d['medications'] ?? [])->whereNotIn('action', ['stop'])->count();
            $out[] = self::result('med_count', 'Active medicines after review', $n, $n >= 10 ? 'Polypharmacy' : null, $n >= 10 ? 'warn' : 'normal');
        }
        if ($formKey === 'charlson' && ($age = self::n($d, 'age')) !== null) {
            $score = count($d['one'] ?? []) + 2 * count($d['two'] ?? []) + 3 * count($d['three'] ?? []) + 6 * count($d['six'] ?? []);
            // Mild liver / diabetes are superseded by their severe forms.
            if (in_array('liver_severe', $d['three'] ?? [], true) && in_array('liver_mild', $d['one'] ?? [], true)) $score -= 1;
            if (in_array('dm_organ', $d['two'] ?? [], true) && in_array('dm', $d['one'] ?? [], true)) $score -= 1;
            if (in_array('metastatic', $d['six'] ?? [], true) && in_array('tumour', $d['two'] ?? [], true)) $score -= 2;
            $score += $age >= 80 ? 4 : ($age >= 70 ? 3 : ($age >= 60 ? 2 : ($age >= 50 ? 1 : 0)));
            $survival = 100 * (0.983 ** exp($score * 0.9));
            $out[] = self::result('cci', 'Charlson Comorbidity Index', $score, null, $score >= 5 ? 'warn' : 'normal');
            $out[] = self::result('cci_survival', 'Estimated 10-year survival', round($survival) . '%', null, $survival < 50 ? 'warn' : 'normal');
        }
        if ($formKey === 'observations') {
            if ($n = self::news2($d)) $out[] = $n;
            if ($bp = self::bpResult($d)) $out[] = $bp;
        }
        return $out;
    }
}
