<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Sports Medicine. Pre-participation cardiovascular screen (AHA 14-element), sports injury record,
 * concussion symptom evaluation, graduated return-to-sport (Amsterdam 2022 consensus, 6 stages).
 */
class SportsMedicine extends SpecialtyModule
{
    public function key(): string { return 'sports_medicine'; }
    public function name(): string { return 'Sports Medicine'; }
    public function specialties(): array { return ['Sports Medicine']; }
    public function description(): string { return 'Pre-participation screening (AHA 14-element), injury records, concussion symptom tracking and graduated return-to-sport.'; }

    public function forms(): array
    {
        $symptoms = ['headache' => 'Headache', 'pressure' => 'Pressure in head', 'neck' => 'Neck pain', 'nausea' => 'Nausea / vomiting', 'dizziness' => 'Dizziness', 'vision' => 'Blurred vision', 'balance' => 'Balance problems', 'light' => 'Sensitivity to light', 'noise' => 'Sensitivity to noise', 'slowed' => 'Feeling slowed down', 'fog' => 'Feeling "in a fog"', 'dont_feel_right' => '"Don\'t feel right"', 'concentrating' => 'Difficulty concentrating', 'remembering' => 'Difficulty remembering', 'fatigue' => 'Fatigue / low energy', 'confusion' => 'Confusion', 'drowsiness' => 'Drowsiness', 'emotional' => 'More emotional', 'irritable' => 'Irritability', 'sadness' => 'Sadness', 'anxious' => 'Nervous / anxious', 'sleep' => 'Trouble falling asleep'];
        $conc = [F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']), F::date('injury_date', 'Date of injury'),
            F::section('Symptoms (0 none – 6 severe)')];
        foreach ($symptoms as $k => $l) $conc[] = F::integer("s_$k", $l, null, 0, 6);
        $conc[] = F::radio('loc', 'Loss of consciousness', ['no' => 'No', 'yes' => 'Yes']);
        $conc[] = F::checks('red_flags', 'Red flags', ['neck_pain' => 'Severe neck pain', 'seizure' => 'Seizure', 'deteriorating' => 'Deteriorating consciousness', 'vomiting' => 'Repeated vomiting', 'weakness' => 'Limb weakness / tingling', 'double_vision' => 'Double vision', 'severe_headache' => 'Severe / increasing headache']);
        $conc[] = F::integer('balance_errors', 'Balance errors (mBESS)', null, 0, 30);

        return [
            ['key' => 'ppe', 'title' => 'Pre-participation evaluation', 'date_field' => 'exam_date', 'fields' => [
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('sport', 'Sport / level', ['cols' => 2]),
                F::section('Personal history (AHA)'),
                F::checks('personal', 'Positive items', ['chest_pain' => 'Exertional chest pain', 'syncope' => 'Unexplained syncope', 'dyspnoea' => 'Excessive exertional dyspnoea / fatigue', 'murmur_hx' => 'Prior heart murmur', 'htn' => 'Elevated BP', 'restricted' => 'Prior restriction from sport', 'tests' => 'Prior cardiac testing']),
                F::section('Family history'),
                F::checks('family', 'Positive items', ['scd' => 'Premature death < 50 from heart disease', 'disability' => 'Disability from heart disease < 50', 'conditions' => 'HCM / DCM / long QT / Marfan / arrhythmia']),
                F::section('Examination'),
                F::integer('sbp', 'Systolic BP', 'mmHg', 60, 250), F::integer('dbp', 'Diastolic BP', 'mmHg', 30, 160),
                F::checks('exam_findings', 'Positive findings', ['murmur' => 'Heart murmur (supine & standing)', 'femoral' => 'Diminished femoral pulses', 'marfan' => 'Marfan stigmata']),
                F::select('clearance', 'Clearance', ['cleared' => 'Cleared without restriction', 'cleared_followup' => 'Cleared with follow-up', 'pending' => 'Pending further evaluation', 'not_cleared' => 'Not cleared']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'injury', 'title' => 'Sports injury record', 'date_field' => 'injury_date', 'fields' => [
                F::date('injury_date', 'Date of injury', ['required' => true, 'default' => 'today']),
                F::text('sport', 'Sport / activity'),
                F::select('body_part', 'Body part', ['head' => 'Head', 'neck' => 'Neck', 'shoulder' => 'Shoulder', 'elbow' => 'Elbow', 'wrist_hand' => 'Wrist / hand', 'back' => 'Back', 'groin_hip' => 'Groin / hip', 'thigh' => 'Thigh', 'knee' => 'Knee', 'lower_leg' => 'Lower leg', 'ankle' => 'Ankle', 'foot' => 'Foot']),
                F::side('side'),
                F::select('tissue', 'Tissue', ['muscle' => 'Muscle', 'tendon' => 'Tendon', 'ligament' => 'Ligament', 'bone' => 'Bone', 'cartilage' => 'Cartilage / meniscus', 'nerve' => 'Nerve', 'skin' => 'Skin']),
                F::select('mechanism', 'Mechanism', ['contact' => 'Contact', 'non_contact' => 'Non-contact', 'overuse' => 'Overuse']),
                F::select('grade', 'Severity grade', ['1' => 'Grade 1', '2' => 'Grade 2', '3' => 'Grade 3 / complete']),
                F::integer('time_loss_days', 'Expected / actual time loss', 'days', 0, 730),
                F::textarea('management', 'Management & rehab plan'),
            ]],
            ['key' => 'concussion', 'title' => 'Concussion symptom evaluation', 'date_field' => 'assess_date', 'fields' => $conc],
            ['key' => 'return_to_sport', 'title' => 'Graduated return to sport', 'date_field' => 'stage_date', 'fields' => [
                F::date('stage_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('stage', 'Stage', [1 => 'Symptom-limited activity', 2 => 'Aerobic exercise', 3 => 'Individual sport-specific exercise', 4 => 'Non-contact training drills', 5 => 'Full-contact practice (after medical clearance)', 6 => 'Return to sport'], ['required' => true, 'cols' => 2]),
                F::radio('symptoms', 'Symptoms with this stage', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('medical_clearance', 'Medical clearance for contact', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('notes', 'Notes'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'symptoms', 'title' => 'Concussion symptom severity', 'form' => 'concussion', 'y_min' => 0, 'series' => [['computed' => 'severity', 'label' => 'Symptom severity (/132)'], ['computed' => 'count', 'label' => 'Symptom count (/22)']]],
            ['key' => 'rts', 'title' => 'Return-to-sport stage', 'form' => 'return_to_sport', 'y_min' => 0, 'y_max' => 6, 'series' => [['field' => 'stage', 'label' => 'Stage']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'ppe') {
            $pos = count($d['personal'] ?? []) + count($d['family'] ?? []) + count($d['exam_findings'] ?? []);
            $out[] = self::result('aha', 'AHA screen positives', $pos, $pos ? 'Cardiology evaluation before clearance' : 'No positive items', $pos ? 'alert' : 'normal');
            if ($bp = self::bpResult($d)) $out[] = $bp;
        }
        if ($formKey === 'concussion') {
            $vals = []; foreach ($d as $k => $v) if (str_starts_with($k, 's_') && is_numeric($v)) $vals[] = (int) $v;
            if ($vals) {
                $out[] = self::result('count', 'Symptom count', count(array_filter($vals)), null, 'normal', '/22');
                $out[] = self::result('severity', 'Symptom severity', array_sum($vals), null, array_sum($vals) > 0 ? 'warn' : 'normal', '/132');
            }
            if (!empty($d['red_flags'])) $out[] = self::result('red_flags', 'Red flags', count($d['red_flags']), 'Emergency assessment / CT', 'alert');
        }
        if ($formKey === 'return_to_sport') {
            if (($d['symptoms'] ?? null) === 'yes') $out[] = self::result('symptomatic', 'Symptoms at this stage', 'Yes', 'Return to previous stage', 'warn');
            if ((self::n($d, 'stage') ?? 0) >= 5 && ($d['medical_clearance'] ?? null) !== 'yes') $out[] = self::result('clearance', 'Contact without medical clearance', 'Yes', 'Clearance required before stage 5', 'alert');
        }
        return $out;
    }
}
