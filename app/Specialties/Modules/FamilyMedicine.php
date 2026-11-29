<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Family Medicine. Well-person examination, Family APGAR (Smilkstein 1978), HITS intimate-partner
 * violence screen (Sherin 1998), family/genogram assessment, home visits.
 */
class FamilyMedicine extends SpecialtyModule
{
    public function key(): string { return 'family_medicine'; }
    public function name(): string { return 'Family Medicine'; }
    public function specialties(): array { return ['Family Medicine']; }
    public function description(): string { return 'Well-person exams, family function (Family APGAR), IPV screening (HITS), genogram and home visits.'; }

    public function forms(): array
    {
        return [
            ['key' => 'well_person', 'title' => 'Well-person examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
            ], self::vitalFields(true), [
                F::number('waist_cm', 'Waist', 'cm', 40, 250),
                F::section('Systems examined'),
                F::checks('normal_systems', 'Normal on examination', ['general' => 'General', 'cvs' => 'Cardiovascular', 'resp' => 'Respiratory', 'abdo' => 'Abdomen', 'neuro' => 'Neurological', 'msk' => 'Musculoskeletal', 'skin' => 'Skin', 'ent' => 'ENT', 'eyes' => 'Eyes', 'breast' => 'Breast', 'gu' => 'Genitourinary']),
                F::textarea('abnormal_findings', 'Abnormal findings'),
                F::select('vision', 'Vision screen', ['normal' => 'Normal', 'abnormal' => 'Abnormal — refer', 'nd' => 'Not done']),
                F::select('hearing', 'Hearing screen', ['normal' => 'Normal', 'abnormal' => 'Abnormal — refer', 'nd' => 'Not done']),
                F::checks('counselling', 'Counselling', ['diet' => 'Diet', 'exercise' => 'Exercise', 'smoking' => 'Smoking cessation', 'alcohol' => 'Alcohol', 'safe_sex' => 'Sexual health', 'injury' => 'Injury prevention / seatbelts', 'mental' => 'Mental wellbeing']),
            ], self::planFields())],
            ['key' => 'family_apgar', 'title' => 'Family APGAR', 'description' => 'Patient satisfaction with family function.', 'fields' => [
                F::score('adaptation', 'I can turn to my family for help when something is troubling me', self::apgar(), ['cols' => 4]),
                F::score('partnership', 'My family talks over things with me and shares problems', self::apgar(), ['cols' => 4]),
                F::score('growth', 'My family accepts and supports my wishes to take on new activities', self::apgar(), ['cols' => 4]),
                F::score('affection', 'My family expresses affection and responds to my emotions', self::apgar(), ['cols' => 4]),
                F::score('resolve', 'I am satisfied with the time my family and I spend together', self::apgar(), ['cols' => 4]),
            ]],
            ['key' => 'hits', 'title' => 'HITS intimate partner violence screen', 'description' => 'How often does your partner…  Ask privately.', 'fields' => [
                F::score('hurt', 'Physically Hurt you', self::hitsScale(), ['cols' => 2]),
                F::score('insult', 'Insult or talk down to you', self::hitsScale(), ['cols' => 2]),
                F::score('threaten', 'Threaten you with harm', self::hitsScale(), ['cols' => 2]),
                F::score('scream', 'Scream or curse at you', self::hitsScale(), ['cols' => 2]),
                F::radio('safe_now', 'Safe to go home today?', ['yes' => 'Yes', 'no' => 'No', 'unsure' => 'Unsure']),
                F::textarea('safety_plan', 'Safety plan / referrals'),
            ]],
            ['key' => 'family_assessment', 'title' => 'Family & social assessment (genogram)', 'fields' => [
                F::select('household', 'Household', ['alone' => 'Lives alone', 'partner' => 'With partner', 'family' => 'With family', 'extended' => 'Extended family', 'institution' => 'Institution / care home']),
                F::integer('household_size', 'People in household', null, 1, 30),
                F::text('dependants', 'Dependants / caring responsibilities'),
                F::text('main_caregiver', 'Main caregiver / next of kin'),
                F::select('employment', 'Employment', ['employed' => 'Employed', 'self' => 'Self-employed', 'unemployed' => 'Unemployed', 'student' => 'Student', 'retired' => 'Retired', 'unable' => 'Unable to work']),
                F::checks('social_needs', 'Social needs identified', ['housing' => 'Housing', 'food' => 'Food insecurity', 'finance' => 'Financial', 'transport' => 'Transport', 'isolation' => 'Social isolation', 'carer_strain' => 'Carer strain']),
                F::textarea('genogram', 'Genogram / three-generation family history', ['help' => 'Relatives, ages, health conditions, causes and ages of death.']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'home_visit', 'title' => 'Home visit', 'date_field' => 'visit_date', 'fields' => array_merge([
                F::date('visit_date', 'Visit date', ['required' => true, 'default' => 'today']),
                F::text('reason', 'Reason for visit', ['required' => true]),
            ], self::vitalFields(), [
                F::select('home_safety', 'Home safety', ['safe' => 'Safe', 'concerns' => 'Concerns noted']),
                F::textarea('findings', 'Findings'),
            ], self::planFields())],
        ];
    }

    private static function apgar(): array { return [2 => 'Almost always', 1 => 'Some of the time', 0 => 'Hardly ever']; }
    private static function hitsScale(): array { return [1 => 'Never', 2 => 'Rarely', 3 => 'Sometimes', 4 => 'Fairly often', 5 => 'Frequently']; }

    public function charts(): array
    {
        return [
            ['key' => 'apgar', 'title' => 'Family APGAR', 'form' => 'family_apgar', 'y_min' => 0, 'y_max' => 10, 'series' => [['computed' => 'family_apgar', 'label' => 'Score']]],
            ['key' => 'bp', 'title' => 'Blood pressure', 'form' => 'well_person', 'unit' => 'mmHg', 'series' => [['field' => 'sbp', 'label' => 'Systolic'], ['field' => 'dbp', 'label' => 'Diastolic']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if (in_array($formKey, ['well_person', 'home_visit'], true)) {
            if ($bp = self::bpResult($d)) $out[] = $bp;
            if ($b = self::bmi($d)) $out[] = $b;
        }
        if ($formKey === 'family_apgar' && ($t = self::sum($d, ['adaptation', 'partnership', 'growth', 'affection', 'resolve'])) !== null) {
            [$i, $l] = self::band($t, [[4, 'Severely dysfunctional', 'alert'], [7, 'Moderately dysfunctional', 'warn'], [null, 'Highly functional', 'normal']]);
            $out[] = self::result('family_apgar', 'Family APGAR', (int) $t, $i, $l);
        }
        if ($formKey === 'hits' && ($t = self::sum($d, ['hurt', 'insult', 'threaten', 'scream'])) !== null) {
            $out[] = self::result('hits', 'HITS', (int) $t, $t > 10 ? 'Positive — IPV likely' : 'Negative', $t > 10 ? 'alert' : 'normal');
        }
        if ($formKey === 'hits' && ($d['safe_now'] ?? null) === 'no') $out[] = self::result('unsafe', 'Not safe to go home', 'Yes', 'Immediate safety planning', 'alert');
        return $out;
    }
}
