<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Geriatrics. Comprehensive geriatric assessment: Katz ADL, Lawton IADL, Clinical Frailty Scale (Rockwood v2),
 * Mini-Cog, 4AT delirium screen, falls risk with orthostatic BP, polypharmacy review.
 */
class Geriatrics extends SpecialtyModule
{
    public function key(): string { return 'geriatrics'; }
    public function name(): string { return 'Geriatrics'; }
    public function specialties(): array { return ['Geriatrics']; }
    public function description(): string { return 'Comprehensive geriatric assessment: ADL/IADL, Clinical Frailty Scale, Mini-Cog, 4AT delirium, falls with orthostatic BP and medicines review.'; }

    public function forms(): array
    {
        $ind = [1 => 'Independent', 0 => 'Needs help / dependent'];
        return [
            ['key' => 'function', 'title' => 'Function & frailty (ADL / IADL / CFS)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('Katz ADL'),
                F::score('adl_bathing', 'Bathing', $ind), F::score('adl_dressing', 'Dressing', $ind), F::score('adl_toileting', 'Toileting', $ind),
                F::score('adl_transferring', 'Transferring', $ind), F::score('adl_continence', 'Continence', $ind), F::score('adl_feeding', 'Feeding', $ind),
                F::section('Lawton IADL'),
                F::score('iadl_phone', 'Telephone', $ind), F::score('iadl_shopping', 'Shopping', $ind), F::score('iadl_food', 'Food preparation', $ind),
                F::score('iadl_housekeeping', 'Housekeeping', $ind), F::score('iadl_laundry', 'Laundry', $ind), F::score('iadl_transport', 'Transport', $ind),
                F::score('iadl_medications', 'Medications', $ind), F::score('iadl_finances', 'Finances', $ind),
                F::section('Clinical Frailty Scale'),
                F::score('cfs', 'CFS', [1 => 'Very fit', 2 => 'Fit', 3 => 'Managing well', 4 => 'Living with very mild frailty', 5 => 'Mild frailty', 6 => 'Moderate frailty', 7 => 'Severe frailty', 8 => 'Very severe frailty', 9 => 'Terminally ill'], ['cols' => 2]),
            ]],
            ['key' => 'cognition', 'title' => 'Cognition & delirium (Mini-Cog / 4AT)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('Mini-Cog'),
                F::score('recall', 'Three-word recall', [0 => '0 words', 1 => '1 word', 2 => '2 words', 3 => '3 words']),
                F::score('clock', 'Clock draw', [2 => 'Normal', 0 => 'Abnormal']),
                F::integer('moca', 'MoCA / MMSE total (if done)', null, 0, 30),
                F::section('4AT delirium screen'),
                F::score('at_alertness', 'Alertness', [0 => 'Normal', 4 => 'Clearly abnormal']),
                F::score('at_amt4', 'AMT4 (age, DOB, place, year)', [0 => 'No mistakes', 1 => '1 mistake', 2 => '≥ 2 mistakes / untestable']),
                F::score('at_attention', 'Attention (months backwards)', [0 => '≥ 7 correct', 1 => 'Starts but < 7 / refuses', 2 => 'Untestable']),
                F::score('at_acute', 'Acute change or fluctuating course', [0 => 'No', 4 => 'Yes']),
            ]],
            ['key' => 'falls', 'title' => 'Falls risk assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('falls_year', 'Falls in past 12 months', null, 0, 100),
                F::radio('injury', 'Injury from a fall', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('fear', 'Fear of falling', ['no' => 'No', 'yes' => 'Yes']),
                F::number('tug_s', 'Timed Up and Go', 's', 1, 300),
                F::integer('lying_sbp', 'Lying SBP', 'mmHg', 50, 280), F::integer('lying_dbp', 'Lying DBP', 'mmHg', 20, 180),
                F::integer('standing_sbp', 'Standing SBP (3 min)', 'mmHg', 40, 280), F::integer('standing_dbp', 'Standing DBP (3 min)', 'mmHg', 20, 180),
                F::checks('risk_factors', 'Risk factors', ['vision' => 'Visual impairment', 'continence' => 'Urgency / nocturia', 'feet' => 'Foot problems / footwear', 'home' => 'Home hazards', 'cognition' => 'Cognitive impairment', 'frid' => 'Fall-risk-increasing drugs', 'vit_d' => 'Low vitamin D']),
                F::checks('interventions', 'Interventions', ['strength_balance' => 'Strength & balance programme', 'home_assessment' => 'OT home assessment', 'med_review' => 'Medication review', 'vision' => 'Optometry', 'alarm' => 'Personal alarm', 'bone_health' => 'Bone health assessment']),
            ]],
            ['key' => 'medicines', 'title' => 'Medicines review (older adult)', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('med_count', 'Number of regular medicines', null, 0, 60),
                F::checks('high_risk', 'Potentially inappropriate (STOPP / Beers)', ['benzo' => 'Benzodiazepine / Z-drug', 'anticholinergic' => 'Strong anticholinergic', 'antipsychotic' => 'Antipsychotic in dementia', 'nsaid' => 'Long-term NSAID', 'ppi_long' => 'PPI > 8 weeks without indication', 'sulfonylurea' => 'Long-acting sulfonylurea', 'opioid' => 'Opioid without laxative', 'duplicate' => 'Duplicate therapy']),
                F::textarea('changes', 'Changes made / deprescribing'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'cfs', 'title' => 'Clinical Frailty Scale', 'form' => 'function', 'y_min' => 1, 'y_max' => 9, 'series' => [['field' => 'cfs', 'label' => 'CFS']]],
            ['key' => 'adl', 'title' => 'ADL & IADL', 'form' => 'function', 'y_min' => 0, 'y_max' => 8, 'series' => [['computed' => 'katz', 'label' => 'Katz ADL (/6)'], ['computed' => 'lawton', 'label' => 'Lawton IADL (/8)']]],
            ['key' => 'minicog', 'title' => 'Mini-Cog', 'form' => 'cognition', 'y_min' => 0, 'y_max' => 5, 'series' => [['computed' => 'minicog', 'label' => 'Mini-Cog']]],
            ['key' => 'tug', 'title' => 'Timed Up and Go', 'form' => 'falls', 'unit' => 's', 'series' => [['field' => 'tug_s', 'label' => 'TUG']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'function') {
            $adl = self::sum($d, ['adl_bathing', 'adl_dressing', 'adl_toileting', 'adl_transferring', 'adl_continence', 'adl_feeding']);
            if ($adl !== null) $out[] = self::result('katz', 'Katz ADL', (int) $adl, $adl <= 2 ? 'Severe functional impairment' : ($adl <= 4 ? 'Moderate impairment' : 'Full function'), $adl <= 2 ? 'alert' : ($adl <= 4 ? 'warn' : 'normal'), '/6');
            $iadl = self::sum($d, ['iadl_phone', 'iadl_shopping', 'iadl_food', 'iadl_housekeeping', 'iadl_laundry', 'iadl_transport', 'iadl_medications', 'iadl_finances']);
            if ($iadl !== null) $out[] = self::result('lawton', 'Lawton IADL', (int) $iadl, null, $iadl <= 4 ? 'warn' : 'normal', '/8');
            if (($c = self::n($d, 'cfs')) !== null) $out[] = self::result('cfs', 'Clinical Frailty Scale', (int) $c, $c >= 5 ? 'Frail' : ($c == 4 ? 'Very mild frailty' : 'Not frail'), $c >= 7 ? 'alert' : ($c >= 5 ? 'warn' : 'normal'));
        }
        if ($formKey === 'cognition') {
            if (isset($d['recall'], $d['clock'])) {
                $mc = (int) $d['recall'] + (int) $d['clock'];
                $out[] = self::result('minicog', 'Mini-Cog', $mc, $mc < 3 ? 'Positive screen — further cognitive assessment' : 'Negative screen', $mc < 3 ? 'warn' : 'normal', '/5');
            }
            if (($t = self::sum($d, ['at_alertness', 'at_amt4', 'at_attention', 'at_acute'])) !== null) {
                [$i, $l] = self::band($t, [[1, 'Delirium / severe impairment unlikely', 'normal'], [4, 'Possible cognitive impairment', 'warn'], [null, 'Possible delirium ± cognitive impairment', 'alert']]);
                $out[] = self::result('4at', '4AT', (int) $t, $i, $l, '/12');
            }
        }
        if ($formKey === 'falls') {
            if ((self::n($d, 'falls_year') ?? 0) >= 2 || ($d['injury'] ?? null) === 'yes' || (self::n($d, 'tug_s') ?? 0) >= 13.5) $out[] = self::result('falls', 'High falls risk', 'Yes', 'Multifactorial intervention', 'alert');
            $ls = self::n($d, 'lying_sbp'); $ss = self::n($d, 'standing_sbp'); $ld = self::n($d, 'lying_dbp'); $sd = self::n($d, 'standing_dbp');
            if ($ls !== null && $ss !== null) {
                $dropS = $ls - $ss; $dropD = ($ld !== null && $sd !== null) ? $ld - $sd : 0;
                $pos = $dropS >= 20 || $dropD >= 10;
                $out[] = self::result('orthostatic', 'Orthostatic BP drop', (int) $dropS . '/' . (int) $dropD, $pos ? 'Orthostatic hypotension (≥ 20/10)' : 'No orthostatic hypotension', $pos ? 'warn' : 'normal', 'mmHg');
            }
        }
        if ($formKey === 'medicines') {
            if (($n = self::n($d, 'med_count')) !== null && $n >= 10) $out[] = self::result('poly', 'Polypharmacy', (int) $n, '≥ 10 medicines', 'warn');
            if (!empty($d['high_risk'])) $out[] = self::result('pims', 'Potentially inappropriate medicines', count($d['high_risk']), 'Consider deprescribing', 'warn');
        }
        return $out;
    }
}
