<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Emergency Medicine. Triage (Emergency Severity Index / CTAS-style levels) with NEWS2, primary survey (ABCDE),
 * qSOFA sepsis screen, Wells DVT/PE scores, ED procedure, disposition.
 */
class EmergencyMedicine extends SpecialtyModule
{
    public function key(): string { return 'emergency'; }
    public function name(): string { return 'Emergency Medicine'; }
    public function specialties(): array { return ['Emergency Medicine']; }
    public function description(): string { return 'Triage with NEWS2, ABCDE primary survey, sepsis (qSOFA), Wells scores, ED procedures and disposition.'; }

    public function forms(): array
    {
        return [
            ['key' => 'triage', 'title' => 'Triage', 'fields' => array_merge([
                F::text('complaint', 'Chief complaint', ['required' => true, 'cols' => 3]),
                F::time('arrival', 'Arrival time'),
                F::select('arrival_mode', 'Arrival', ['walk_in' => 'Walk-in', 'ambulance' => 'Ambulance', 'police' => 'Police', 'referral' => 'Referred']),
            ], self::vitalFields(), [
                F::radio('on_oxygen', 'On oxygen', ['no' => 'No', 'yes' => 'Yes']),
                F::radio('consciousness', 'Consciousness (ACVPU)', ['alert' => 'Alert', 'cvpu' => 'New confusion / voice / pain / unresponsive']),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
                F::number('glucose', 'Capillary glucose', 'mmol/L', 0.5, 50),
                F::score('esi', 'Triage level (ESI)', [1 => 'Resuscitation', 2 => 'Emergent', 3 => 'Urgent', 4 => 'Less urgent', 5 => 'Non-urgent'], ['required' => true]),
            ])],
            ['key' => 'primary_survey', 'title' => 'Primary survey (ABCDE)', 'fields' => array_merge([
                F::select('airway', 'Airway', ['patent' => 'Patent', 'at_risk' => 'At risk', 'obstructed' => 'Obstructed', 'secured' => 'Secured (adjunct / ETT)']),
                F::radio('c_spine', 'C-spine precautions', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A']),
                F::select('breathing', 'Breathing', ['normal' => 'Normal', 'distress' => 'Respiratory distress', 'tension_ptx' => 'Suspected tension pneumothorax', 'inadequate' => 'Inadequate — ventilating']),
                F::select('circulation', 'Circulation', ['normal' => 'Normal', 'shock_compensated' => 'Compensated shock', 'shock' => 'Decompensated shock', 'arrest' => 'Cardiac arrest']),
                F::text('haemorrhage', 'Haemorrhage control', ['cols' => 2]),
            ], self::gcsFields(), [
                F::select('pupils', 'Pupils', ['perl' => 'Equal & reactive', 'unequal' => 'Unequal', 'fixed' => 'Fixed']),
                F::number('glucose', 'Glucose', 'mmol/L', 0.5, 50),
                F::text('exposure', 'Exposure findings', ['cols' => 2]),
                F::text('fast', 'eFAST', ['cols' => 2]),
                F::textarea('interventions', 'Immediate interventions'),
            ])],
            ['key' => 'sepsis', 'title' => 'Sepsis screen (qSOFA)', 'fields' => [
                F::integer('rr', 'Respiratory rate', '/min', 4, 80, ['required' => true]),
                F::integer('sbp', 'Systolic BP', 'mmHg', 30, 280, ['required' => true]),
                F::radio('altered_mentation', 'Altered mentation (GCS < 15)', ['no' => 'No', 'yes' => 'Yes'], ['required' => true]),
                F::number('lactate', 'Lactate', 'mmol/L', 0, 30),
                F::text('source', 'Suspected source', ['cols' => 2]),
                F::checks('bundle', 'Sepsis bundle', ['cultures' => 'Blood cultures', 'lactate' => 'Lactate measured', 'antibiotics' => 'IV antibiotics within 1 h', 'fluids' => '30 mL/kg crystalloid if hypotensive', 'vasopressors' => 'Vasopressors if MAP < 65']),
                F::time('antibiotic_time', 'Antibiotic time'),
            ]],
            ['key' => 'wells', 'title' => 'Wells scores (DVT / PE)', 'fields' => [
                F::radio('which', 'Score', ['dvt' => 'DVT', 'pe' => 'PE'], ['required' => true]),
                F::checks('dvt_items', 'DVT criteria (+1 each)', ['cancer' => 'Active cancer', 'paralysis' => 'Paralysis / recent cast', 'bedridden' => 'Bedridden ≥ 3 days / surgery < 12 weeks', 'tenderness' => 'Tenderness along deep veins', 'leg_swollen' => 'Entire leg swollen', 'calf_3cm' => 'Calf swelling ≥ 3 cm', 'pitting' => 'Pitting oedema (symptomatic leg)', 'collaterals' => 'Collateral superficial veins', 'previous_dvt' => 'Previous DVT'], ['show_if' => ['which' => ['dvt']]]),
                F::radio('alt_dx_dvt', 'Alternative diagnosis at least as likely (−2)', ['no' => 'No', 'yes' => 'Yes'], ['show_if' => ['which' => ['dvt']]]),
                F::checks('pe_items', 'PE criteria', ['dvt_signs' => 'Clinical signs of DVT (3)', 'pe_likely' => 'PE most likely diagnosis (3)', 'hr100' => 'Heart rate > 100 (1.5)', 'immobile' => 'Immobilisation / surgery < 4 weeks (1.5)', 'previous' => 'Previous DVT/PE (1.5)', 'haemoptysis' => 'Haemoptysis (1)', 'cancer' => 'Malignancy (1)'], ['show_if' => ['which' => ['pe']]]),
                F::number('d_dimer', 'D-dimer', 'µg/L FEU', 0, 100000),
            ]],
            ['key' => 'ed_procedure', 'title' => 'ED procedure', 'fields' => [
                F::select('procedure', 'Procedure', ['laceration' => 'Laceration repair', 'reduction' => 'Fracture / dislocation reduction', 'sedation' => 'Procedural sedation', 'chest_drain' => 'Chest drain', 'lp' => 'Lumbar puncture', 'central_line' => 'Central line', 'intubation' => 'Intubation', 'cardioversion' => 'Cardioversion', 'i_and_d' => 'Incision & drainage', 'splint' => 'Splint / cast', 'other' => 'Other'], ['required' => true]),
                F::text('site', 'Site / side'),
                F::radio('consent', 'Consent', ['written' => 'Written', 'verbal' => 'Verbal', 'emergency' => 'Emergency — implied']),
                F::text('anaesthesia', 'Anaesthesia / sedation agents & doses', ['cols' => 2]),
                F::textarea('details', 'Details', ['required' => true]),
                F::textarea('complications', 'Complications'),
                F::radio('post_xray', 'Post-procedure imaging', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A']),
            ]],
            ['key' => 'disposition', 'title' => 'ED disposition', 'fields' => [
                F::select('disposition', 'Disposition', ['discharged' => 'Discharged home', 'admitted_ward' => 'Admitted — ward', 'admitted_icu' => 'Admitted — ICU / HDU', 'theatre' => 'To theatre', 'transfer' => 'Transferred', 'lama' => 'Left against medical advice', 'died' => 'Died'], ['required' => true]),
                F::text('diagnosis', 'ED diagnosis', ['required' => true, 'cols' => 2]),
                F::text('admitting_team', 'Admitting team / receiving facility'),
                F::time('departure', 'Departure time'),
                F::textarea('instructions', 'Discharge instructions / safety-netting'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [['key' => 'news2', 'title' => 'NEWS2 at triage', 'form' => 'triage', 'y_min' => 0, 'y_max' => 20, 'series' => [['computed' => 'news2', 'label' => 'NEWS2']]]];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'triage') {
            if ($n = self::news2($d)) $out[] = $n;
            if (($e = self::n($d, 'esi')) !== null && $e <= 2) $out[] = self::result('esi', 'Triage level', 'ESI ' . (int) $e, 'Immediate physician assessment', 'alert');
            if (($g = self::n($d, 'glucose')) !== null && $g < 4) $out[] = self::result('hypo', 'Hypoglycaemia', $g, 'Treat now', 'alert', 'mmol/L');
        }
        if ($formKey === 'primary_survey') {
            if ($g = self::gcsResult($d)) $out[] = $g;
            if (in_array($d['airway'] ?? null, ['obstructed', 'at_risk'], true) || in_array($d['circulation'] ?? null, ['shock', 'arrest'], true) || ($d['breathing'] ?? null) === 'tension_ptx') {
                $out[] = self::result('critical', 'Critical ABC finding', 'Yes', 'Resuscitation', 'alert');
            }
        }
        if ($formKey === 'sepsis' && ($rr = self::n($d, 'rr')) !== null && ($sbp = self::n($d, 'sbp')) !== null && isset($d['altered_mentation'])) {
            $q = ($rr >= 22 ? 1 : 0) + ($sbp <= 100 ? 1 : 0) + ($d['altered_mentation'] === 'yes' ? 1 : 0);
            $out[] = self::result('qsofa', 'qSOFA', "$q/3", $q >= 2 ? 'High risk of poor outcome — assess organ dysfunction' : 'Not high risk on qSOFA (does not exclude sepsis)', $q >= 2 ? 'alert' : 'normal');
            if (($l = self::n($d, 'lactate')) !== null && $l >= 2) $out[] = self::result('lactate', 'Lactate', $l, $l >= 4 ? 'Septic shock range' : 'Raised', $l >= 4 ? 'alert' : 'warn', 'mmol/L');
        }
        if ($formKey === 'wells') {
            if (($d['which'] ?? null) === 'dvt') {
                $s = count($d['dvt_items'] ?? []) - (($d['alt_dx_dvt'] ?? 'no') === 'yes' ? 2 : 0);
                $out[] = self::result('wells_dvt', 'Wells DVT', $s, $s >= 2 ? 'DVT likely — ultrasound' : 'DVT unlikely — D-dimer', $s >= 2 ? 'warn' : 'normal');
            }
            if (($d['which'] ?? null) === 'pe') {
                $w = ['dvt_signs' => 3, 'pe_likely' => 3, 'hr100' => 1.5, 'immobile' => 1.5, 'previous' => 1.5, 'haemoptysis' => 1, 'cancer' => 1];
                $s = array_sum(array_map(fn ($k) => $w[$k] ?? 0, $d['pe_items'] ?? []));
                $out[] = self::result('wells_pe', 'Wells PE', $s, $s > 4 ? 'PE likely — CTPA' : 'PE unlikely — D-dimer', $s > 4 ? 'alert' : 'normal');
            }
        }
        return $out;
    }
}
