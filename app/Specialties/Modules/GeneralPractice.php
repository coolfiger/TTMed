<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * General Practice. Chronic disease review (hypertension/diabetes/asthma/COPD), preventive health,
 * AUDIT-C alcohol screen (WHO), PHQ-2/GAD-2 mood screen, minor procedures.
 */
class GeneralPractice extends SpecialtyModule
{
    public function key(): string { return 'general_practice'; }
    public function name(): string { return 'General Practice'; }
    public function specialties(): array { return ['General Practice']; }
    public function description(): string { return 'Chronic disease reviews, preventive health checks, alcohol and mood screening, minor procedures.'; }

    public function forms(): array
    {
        return [
            ['key' => 'chronic_review', 'title' => 'Chronic disease review', 'date_field' => 'review_date_done', 'fields' => array_merge([
                F::date('review_date_done', 'Review date', ['required' => true, 'default' => 'today']),
                F::checks('conditions', 'Conditions reviewed', ['htn' => 'Hypertension', 'dm2' => 'Type 2 diabetes', 'dm1' => 'Type 1 diabetes', 'asthma' => 'Asthma', 'copd' => 'COPD', 'chd' => 'Coronary heart disease', 'ckd' => 'CKD', 'hypothyroid' => 'Hypothyroidism', 'dyslipid' => 'Dyslipidaemia', 'obesity' => 'Obesity']),
                F::section('Measurements'),
                F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280), F::integer('dbp', 'Diastolic BP', 'mmHg', 20, 180),
                F::integer('hr', 'Heart rate', 'bpm', 20, 250),
                F::number('weight_kg', 'Weight', 'kg', 20, 350), F::number('height_cm', 'Height', 'cm', 100, 230),
                F::number('waist_cm', 'Waist circumference', 'cm', 40, 250),
                F::section('Results'),
                F::number('hba1c', 'HbA1c', '%', 3, 20), F::number('fbg', 'Fasting glucose', 'mmol/L', 1, 40),
                F::number('total_chol', 'Total cholesterol', 'mmol/L', 1, 20), F::number('ldl', 'LDL', 'mmol/L', 0.2, 15),
                F::number('creatinine', 'Creatinine', 'µmol/L', 10, 2000), F::number('uacr', 'Urine albumin:creatinine', 'mg/mmol', 0, 1000),
                F::number('peak_flow', 'Peak flow', 'L/min', 50, 900),
                F::section('Checks'),
                F::select('foot_check', 'Diabetic foot check', ['low' => 'Low risk', 'moderate' => 'Moderate risk', 'high' => 'High risk', 'active' => 'Active ulcer', 'nd' => 'Not done']),
                F::date('retinal_screen', 'Last retinal screen'),
                F::select('smoking', 'Smoking', ['never' => 'Never', 'ex' => 'Ex-smoker', 'current' => 'Current']),
                F::select('inhaler_technique', 'Inhaler technique', ['good' => 'Good', 'needs_work' => 'Needs improvement', 'na' => 'N/A']),
                F::select('adherence', 'Medication adherence', ['good' => 'Good', 'partial' => 'Partial', 'poor' => 'Poor']),
            ], self::planFields())],
            ['key' => 'preventive', 'title' => 'Preventive health check', 'date_field' => 'check_date', 'fields' => [
                F::date('check_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('Screening status'),
                F::select('cervical', 'Cervical screening', ['up_to_date' => 'Up to date', 'due' => 'Due', 'done_today' => 'Done today', 'na' => 'N/A']),
                F::select('breast', 'Mammography', ['up_to_date' => 'Up to date', 'due' => 'Due', 'referred' => 'Referred', 'na' => 'N/A']),
                F::select('colorectal', 'Colorectal (FIT / colonoscopy)', ['up_to_date' => 'Up to date', 'due' => 'Due', 'referred' => 'Referred', 'na' => 'N/A']),
                F::select('prostate', 'Prostate (PSA shared decision)', ['discussed' => 'Discussed', 'tested' => 'PSA requested', 'declined' => 'Declined', 'na' => 'N/A']),
                F::select('lipids', 'Lipid screen', ['up_to_date' => 'Up to date', 'due' => 'Due', 'requested' => 'Requested']),
                F::select('diabetes', 'Diabetes screen', ['up_to_date' => 'Up to date', 'due' => 'Due', 'requested' => 'Requested']),
                F::select('hiv_sti', 'HIV / STI screen', ['offered' => 'Offered', 'done' => 'Done', 'declined' => 'Declined']),
                F::checks('vaccines_due', 'Vaccines due / given', ['flu' => 'Influenza', 'tdap' => 'Tdap/Td', 'pneumo' => 'Pneumococcal', 'hpv' => 'HPV', 'hepb' => 'Hepatitis B', 'zoster' => 'Zoster', 'covid' => 'COVID-19']),
                F::section('Lifestyle'),
                F::select('activity', 'Physical activity', ['active' => '≥150 min/week', 'some' => 'Some', 'inactive' => 'Inactive']),
                F::select('diet', 'Diet', ['good' => 'Healthy', 'fair' => 'Fair', 'poor' => 'Poor']),
                F::textarea('advice', 'Advice given'),
            ]],
            ['key' => 'audit_c', 'title' => 'AUDIT-C alcohol screen', 'fields' => [
                F::score('q1', 'How often do you have a drink containing alcohol?', [0 => 'Never', 1 => 'Monthly or less', 2 => '2–4 times a month', 3 => '2–3 times a week', 4 => '4+ times a week'], ['cols' => 4]),
                F::score('q2', 'How many standard drinks on a typical drinking day?', [0 => '1–2', 1 => '3–4', 2 => '5–6', 3 => '7–9', 4 => '10+'], ['cols' => 4]),
                F::score('q3', 'How often 6 or more drinks on one occasion?', [0 => 'Never', 1 => 'Less than monthly', 2 => 'Monthly', 3 => 'Weekly', 4 => 'Daily or almost daily'], ['cols' => 4]),
                F::select('sex', 'Sex (for cut-off)', ['m' => 'Male', 'f' => 'Female']),
                F::textarea('brief_intervention', 'Brief intervention / advice'),
            ]],
            ['key' => 'mood_screen', 'title' => 'PHQ-2 / GAD-2 screen', 'description' => 'Over the last 2 weeks, how often have you been bothered by…', 'fields' => [
                F::score('phq1', 'Little interest or pleasure in doing things', self::freq(), ['cols' => 2]),
                F::score('phq2', 'Feeling down, depressed, or hopeless', self::freq(), ['cols' => 2]),
                F::score('gad1', 'Feeling nervous, anxious or on edge', self::freq(), ['cols' => 2]),
                F::score('gad2', 'Not being able to stop or control worrying', self::freq(), ['cols' => 2]),
                F::textarea('action', 'Action'),
            ]],
            ['key' => 'minor_procedure', 'title' => 'Minor procedure', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('procedure', 'Procedure', ['excision' => 'Excision of lesion', 'incision_drainage' => 'Incision & drainage', 'cryo' => 'Cryotherapy', 'suturing' => 'Wound suturing', 'joint_injection' => 'Joint / soft-tissue injection', 'ear_irrigation' => 'Ear irrigation', 'nail' => 'Nail avulsion / wedge resection', 'other' => 'Other'], ['required' => true]),
                F::text('site', 'Site', ['required' => true]),
                F::radio('consent', 'Consent', ['verbal' => 'Verbal', 'written' => 'Written']),
                F::text('anaesthetic', 'Local anaesthetic (drug / volume)'),
                F::textarea('details', 'Procedure details'),
                F::radio('histology', 'Specimen sent for histology', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('complications', 'Complications'),
                F::textarea('aftercare', 'Aftercare / suture removal'),
            ]],
        ];
    }

    private static function freq(): array
    {
        return [0 => 'Not at all', 1 => 'Several days', 2 => 'More than half the days', 3 => 'Nearly every day'];
    }

    public function charts(): array
    {
        return [
            ['key' => 'bp', 'title' => 'Blood pressure', 'form' => 'chronic_review', 'unit' => 'mmHg', 'series' => [['field' => 'sbp', 'label' => 'Systolic'], ['field' => 'dbp', 'label' => 'Diastolic']], 'bands' => [['from' => 90, 'to' => 130, 'label' => 'Target', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'hba1c', 'title' => 'HbA1c', 'form' => 'chronic_review', 'unit' => '%', 'series' => [['field' => 'hba1c', 'label' => 'HbA1c']], 'bands' => [['from' => 4, 'to' => 7, 'label' => 'Typical target < 7%', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'weight', 'title' => 'Weight & BMI', 'form' => 'chronic_review', 'unit' => '', 'series' => [['field' => 'weight_kg', 'label' => 'Weight (kg)'], ['computed' => 'bmi', 'label' => 'BMI']]],
            ['key' => 'audit', 'title' => 'AUDIT-C score', 'form' => 'audit_c', 'y_min' => 0, 'y_max' => 12, 'series' => [['computed' => 'audit_c', 'label' => 'AUDIT-C']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'chronic_review') {
            if ($bp = self::bpResult($d)) $out[] = $bp;
            if ($b = self::bmi($d)) $out[] = $b;
            if (($a = self::n($d, 'hba1c')) !== null) {
                [$i, $l] = self::band($a, [[5.7, 'Normal', 'normal'], [6.5, 'Prediabetes range', 'warn'], [7.01, 'Diabetes — at typical target', 'normal'], [9, 'Above target', 'warn'], [null, 'Well above target', 'alert']]);
                $out[] = self::result('hba1c', 'HbA1c', $a, $i, $l, '%');
            }
            if (($w = self::n($d, 'waist_cm')) !== null && $w >= 102) $out[] = self::result('waist', 'Waist', $w, 'Increased cardiometabolic risk', 'warn', 'cm');
            if (in_array($d['foot_check'] ?? null, ['high', 'active'], true)) $out[] = self::result('foot', 'Foot risk', $d['foot_check'] === 'active' ? 'Active ulcer' : 'High', 'Refer to foot protection', 'alert');
        }
        if ($formKey === 'audit_c' && ($t = self::sum($d, ['q1', 'q2', 'q3'])) !== null) {
            $cut = ($d['sex'] ?? 'm') === 'f' ? 3 : 4;
            $out[] = self::result('audit_c', 'AUDIT-C', (int) $t, $t >= $cut ? 'Positive (≥ ' . $cut . ') — brief intervention / full AUDIT' : 'Negative', $t >= $cut ? 'warn' : 'normal');
        }
        if ($formKey === 'mood_screen') {
            if (($p = self::sum($d, ['phq1', 'phq2'])) !== null) $out[] = self::result('phq2', 'PHQ-2', (int) $p, $p >= 3 ? 'Positive — complete PHQ-9' : 'Negative', $p >= 3 ? 'warn' : 'normal');
            if (($g = self::sum($d, ['gad1', 'gad2'])) !== null) $out[] = self::result('gad2', 'GAD-2', (int) $g, $g >= 3 ? 'Positive — complete GAD-7' : 'Negative', $g >= 3 ? 'warn' : 'normal');
        }
        return $out;
    }
}
