<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Anaesthesiology. Pre-anaesthetic assessment (ASA-PS, Mallampati, airway predictors, STOP-BANG,
 * Revised Cardiac Risk Index (Lee 1999)), anaesthetic record summary, PACU discharge (modified Aldrete),
 * pain service review.
 */
class Anaesthesiology extends SpecialtyModule
{
    public function key(): string { return 'anaesthesiology'; }
    public function name(): string { return 'Anaesthesiology'; }
    public function specialties(): array { return ['Anaesthesiology']; }
    public function description(): string { return 'Pre-anaesthetic assessment (ASA, airway, STOP-BANG, RCRI), anaesthetic record, PACU discharge (Aldrete) and pain reviews.'; }

    public function forms(): array
    {
        return [
            ['key' => 'pre_assessment', 'title' => 'Pre-anaesthetic assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('procedure', 'Planned procedure', ['required' => true, 'cols' => 2]),
                F::date('surgery_date', 'Surgery date'),
                F::score('asa', 'ASA physical status', [1 => 'I Healthy', 2 => 'II Mild systemic disease', 3 => 'III Severe systemic disease', 4 => 'IV Constant threat to life', 5 => 'V Moribund', 6 => 'VI Brain-dead donor'], ['required' => true]),
                F::radio('asa_e', 'Emergency (E)', ['no' => 'No', 'yes' => 'Yes']),
                F::number('weight_kg', 'Weight', 'kg', 1, 350), F::number('height_cm', 'Height', 'cm', 40, 230),
                F::section('Airway'),
                F::score('mallampati', 'Mallampati', [1 => 'Class I', 2 => 'Class II', 3 => 'Class III', 4 => 'Class IV']),
                F::number('mouth_opening_cm', 'Mouth opening', 'cm', 0, 8),
                F::number('tmd_cm', 'Thyromental distance', 'cm', 0, 15),
                F::select('neck_movement', 'Neck movement', ['normal' => 'Normal', 'reduced' => 'Reduced', 'fixed' => 'Fixed']),
                F::select('dentition', 'Dentition', ['normal' => 'Normal', 'loose' => 'Loose teeth', 'dentures' => 'Dentures', 'crowns' => 'Crowns / bridges', 'edentulous' => 'Edentulous']),
                F::radio('previous_difficult', 'Previous difficult airway', ['no' => 'No', 'yes' => 'Yes']),
                F::section('STOP-BANG'),
                F::yesno('sb_snore', 'Snoring'), F::yesno('sb_tired', 'Tired'), F::yesno('sb_observed', 'Observed apnoea'), F::yesno('sb_pressure', 'Hypertension'),
                F::yesno('sb_bmi', 'BMI > 35'), F::yesno('sb_age', 'Age > 50'), F::yesno('sb_neck', 'Neck > 40 cm'), F::yesno('sb_male', 'Male'),
                F::section('Revised Cardiac Risk Index'),
                F::yesno('rcri_surgery', 'High-risk surgery (intraperitoneal, intrathoracic, suprainguinal vascular)'),
                F::yesno('rcri_ihd', 'Ischaemic heart disease'), F::yesno('rcri_hf', 'Congestive heart failure'), F::yesno('rcri_cvd', 'Cerebrovascular disease'),
                F::yesno('rcri_insulin', 'Insulin-treated diabetes'), F::yesno('rcri_creat', 'Creatinine > 177 µmol/L (2 mg/dL)'),
                F::score('mets', 'Functional capacity', [1 => '< 4 METs (cannot climb 2 flights)', 4 => '≥ 4 METs']),
                F::section('Plan'),
                F::radio('fasting_instructions', 'Fasting instructions given', ['yes' => 'Yes', 'no' => 'No']),
                F::text('medication_instructions', 'Medication instructions (anticoagulants, SGLT2i, insulin)', ['cols' => 4]),
                F::select('plan', 'Anaesthetic plan', ['ga_ett' => 'GA — endotracheal tube', 'ga_lma' => 'GA — supraglottic airway', 'spinal' => 'Spinal', 'epidural' => 'Epidural', 'block' => 'Regional block', 'sedation' => 'Sedation', 'combined' => 'Combined GA + regional']),
                F::radio('consent', 'Anaesthetic consent discussed', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'anaesthetic_record', 'title' => 'Anaesthetic record summary', 'date_field' => 'op_date', 'fields' => [
                F::date('op_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('procedure', 'Procedure', ['required' => true, 'cols' => 2]),
                F::select('technique', 'Technique', ['ga_ett' => 'GA — ETT', 'ga_lma' => 'GA — SGA', 'spinal' => 'Spinal', 'epidural' => 'Epidural', 'block' => 'Regional block', 'sedation' => 'Sedation', 'combined' => 'Combined']),
                F::select('cormack_lehane', 'Laryngoscopy (Cormack–Lehane)', ['1' => 'Grade 1', '2a' => 'Grade 2a', '2b' => 'Grade 2b', '3' => 'Grade 3', '4' => 'Grade 4', 'na' => 'N/A']),
                F::text('airway_device', 'Airway device / size'),
                F::text('induction', 'Induction agents & doses', ['cols' => 2]),
                F::text('maintenance', 'Maintenance', ['cols' => 2]),
                F::text('analgesia', 'Analgesia', ['cols' => 2]),
                F::text('lines', 'Lines / monitoring', ['cols' => 2]),
                F::integer('fluids_ml', 'Fluids given', 'mL', 0, 30000), F::integer('ebl_ml', 'Blood loss', 'mL', 0, 30000), F::integer('urine_ml', 'Urine output', 'mL', 0, 20000),
                F::textarea('events', 'Critical events'),
                F::text('ponv', 'PONV prophylaxis'),
            ]],
            ['key' => 'pacu', 'title' => 'PACU discharge (modified Aldrete)', 'fields' => [
                F::score('activity', 'Activity', [2 => 'Moves 4 limbs', 1 => 'Moves 2 limbs', 0 => 'Moves 0 limbs']),
                F::score('respiration', 'Respiration', [2 => 'Breathes deeply & coughs', 1 => 'Dyspnoea / shallow', 0 => 'Apnoeic']),
                F::score('circulation', 'Circulation', [2 => 'BP ± 20% of pre-op', 1 => 'BP ± 20–49%', 0 => 'BP ± ≥ 50%']),
                F::score('consciousness', 'Consciousness', [2 => 'Fully awake', 1 => 'Rousable', 0 => 'Not responding']),
                F::score('spo2', 'Oxygen saturation', [2 => '> 92% on air', 1 => 'Needs O₂ to keep > 90%', 0 => '< 90% with O₂']),
                F::integer('pain', 'Pain (0–10)', null, 0, 10),
                F::radio('ponv', 'Nausea / vomiting', ['none' => 'None', 'controlled' => 'Controlled', 'ongoing' => 'Ongoing']),
                F::select('destination', 'Discharged to', ['ward' => 'Ward', 'hdu' => 'HDU / ICU', 'home' => 'Home (day case)']),
            ]],
            ['key' => 'pain_review', 'title' => 'Acute pain service review', 'fields' => [
                F::select('modality', 'Analgesia modality', ['pca' => 'PCA', 'epidural' => 'Epidural', 'catheter' => 'Peripheral nerve catheter', 'oral' => 'Oral multimodal']),
                F::integer('pain_rest', 'Pain at rest (0–10)', null, 0, 10), F::integer('pain_move', 'Pain on movement (0–10)', null, 0, 10),
                F::score('sedation', 'Sedation score', [0 => 'Awake', 1 => 'Mild — easily roused', 2 => 'Moderate — roused, can\'t stay awake', 3 => 'Severe — difficult to rouse']),
                F::integer('rr', 'Respiratory rate', '/min', 2, 60),
                F::text('block_height', 'Epidural block height', ['show_if' => ['modality' => ['epidural']]]),
                F::radio('motor_block', 'Motor block (Bromage > 0)', ['no' => 'No', 'yes' => 'Yes'], ['show_if' => ['modality' => ['epidural']]]),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        $y = fn ($k) => ($d[$k] ?? null) === 'yes';
        if ($formKey === 'pre_assessment') {
            if (isset($d['asa'])) $out[] = self::result('asa', 'ASA', ['', 'I', 'II', 'III', 'IV', 'V', 'VI'][(int) $d['asa']] . ($y('asa_e') ? 'E' : ''), null, $d['asa'] >= 3 ? 'warn' : 'normal');
            if ($b = self::bmi($d)) $out[] = $b;
            $difficult = (self::n($d, 'mallampati') ?? 0) >= 3 || (($m = self::n($d, 'mouth_opening_cm')) !== null && $m < 3) || (($t = self::n($d, 'tmd_cm')) !== null && $t < 6) || ($d['neck_movement'] ?? null) === 'fixed' || $y('previous_difficult');
            if ($difficult) $out[] = self::result('airway', 'Predicted difficult airway', 'Yes', 'Difficult airway plan / senior anaesthetist', 'alert');
            $sbKeys = ['sb_snore', 'sb_tired', 'sb_observed', 'sb_pressure', 'sb_bmi', 'sb_age', 'sb_neck', 'sb_male'];
            if (count(array_filter($sbKeys, fn ($k) => isset($d[$k])))) {
                $sb = array_sum(array_map($y, $sbKeys));
                [$i, $l] = self::band($sb, [[3, 'Low OSA risk', 'normal'], [5, 'Intermediate OSA risk', 'warn'], [null, 'High OSA risk', 'alert']]);
                $out[] = self::result('stopbang', 'STOP-BANG', "$sb/8", $i, $l);
            }
            $rKeys = ['rcri_surgery', 'rcri_ihd', 'rcri_hf', 'rcri_cvd', 'rcri_insulin', 'rcri_creat'];
            if (count(array_filter($rKeys, fn ($k) => isset($d[$k])))) {
                $r = array_sum(array_map($y, $rKeys));
                $risk = [0 => '3.9%', 1 => '6.0%', 2 => '10.1%'][$r] ?? '15%';
                $out[] = self::result('rcri', 'RCRI', $r, "Major cardiac event risk ≈ $risk (Duceppe 2017)", $r >= 2 ? 'warn' : 'normal');
            }
            if (($m = self::n($d, 'mets')) !== null && $m < 4 && (($r ?? 0) >= 1)) $out[] = self::result('cardio', 'Poor functional capacity + risk factors', 'Yes', 'Consider further cardiac evaluation', 'warn');
        }
        if ($formKey === 'pacu' && ($t = self::sum($d, ['activity', 'respiration', 'circulation', 'consciousness', 'spo2'])) !== null) {
            $out[] = self::result('aldrete', 'Modified Aldrete', (int) $t . '/10', $t >= 9 ? 'Meets discharge criteria (≥ 9)' : 'Not ready for discharge', $t >= 9 ? 'normal' : 'warn');
            if (($p = self::n($d, 'pain')) !== null && $p >= 7) $out[] = self::result('pain', 'Severe pain', (int) $p, 'Treat before discharge', 'warn');
        }
        if ($formKey === 'pain_review') {
            if ((self::n($d, 'sedation') ?? 0) >= 2 || (($rr = self::n($d, 'rr')) !== null && $rr < 8)) $out[] = self::result('opioid', 'Opioid toxicity risk', 'Yes', 'Stop opioid, consider naloxone', 'alert');
            if (($d['motor_block'] ?? null) === 'yes') $out[] = self::result('motor', 'Motor block with epidural', 'Yes', 'Exclude epidural haematoma / abscess', 'alert');
        }
        return $out;
    }
}
