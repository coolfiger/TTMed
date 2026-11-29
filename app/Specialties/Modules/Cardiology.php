<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Cardiology. Cardiac assessment (NYHA / CCS), 12-lead ECG with QTc (Bazett & Fridericia),
 * echocardiogram (LVEF categories per ESC/ACC HF universal definition), CHA₂DS₂-VASc & HAS-BLED,
 * heart-failure review.
 */
class Cardiology extends SpecialtyModule
{
    public function key(): string { return 'cardiology'; }
    public function name(): string { return 'Cardiology'; }
    public function specialties(): array { return ['Cardiology']; }
    public function description(): string { return 'Cardiac assessment (NYHA/CCS), ECG with QTc, echocardiography, CHA₂DS₂-VASc / HAS-BLED and heart-failure reviews.'; }

    public function forms(): array
    {
        return [
            ['key' => 'assessment', 'title' => 'Cardiac assessment', 'date_field' => 'assess_date', 'fields' => array_merge([
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::checks('symptoms', 'Symptoms', ['chest_pain' => 'Chest pain', 'dyspnoea' => 'Dyspnoea', 'orthopnoea' => 'Orthopnoea', 'pnd' => 'PND', 'palpitations' => 'Palpitations', 'syncope' => 'Syncope / presyncope', 'oedema' => 'Ankle oedema', 'claudication' => 'Claudication']),
                F::score('nyha', 'NYHA functional class', [1 => 'I — No limitation', 2 => 'II — Slight limitation', 3 => 'III — Marked limitation', 4 => 'IV — Symptoms at rest']),
                F::score('ccs', 'CCS angina class', [0 => 'No angina', 1 => 'I — Strenuous exertion only', 2 => 'II — Slight limitation', 3 => 'III — Marked limitation', 4 => 'IV — At rest']),
            ], self::vitalFields(true), [
                F::select('rhythm', 'Rhythm (clinical)', ['regular' => 'Regular', 'irregular' => 'Irregularly irregular', 'other' => 'Other irregular']),
                F::text('heart_sounds', 'Heart sounds / murmurs'),
                F::integer('jvp_cm', 'JVP', 'cm', 0, 20),
                F::select('oedema_grade', 'Peripheral oedema', ['none' => 'None', 'ankle' => 'Ankle', 'shin' => 'To shin', 'knee' => 'To knee', 'sacral' => 'Sacral / generalised']),
            ], self::planFields())],
            ['key' => 'ecg', 'title' => '12-lead ECG', 'date_field' => 'ecg_date', 'fields' => [
                F::date('ecg_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('rhythm', 'Rhythm', ['sinus' => 'Sinus rhythm', 'af' => 'Atrial fibrillation', 'flutter' => 'Atrial flutter', 'svt' => 'SVT', 'vt' => 'VT', 'paced' => 'Paced', 'junctional' => 'Junctional', 'other' => 'Other'], ['required' => true]),
                F::integer('rate', 'Ventricular rate', 'bpm', 15, 300),
                F::integer('pr', 'PR interval', 'ms', 40, 500),
                F::integer('qrs', 'QRS duration', 'ms', 40, 300),
                F::integer('qt', 'QT interval', 'ms', 150, 800),
                F::integer('axis', 'QRS axis', '°', -180, 180),
                F::checks('findings', 'Findings', ['lvh' => 'LVH', 'lbbb' => 'LBBB', 'rbbb' => 'RBBB', 'ste' => 'ST elevation', 'std' => 'ST depression', 'twi' => 'T-wave inversion', 'q_waves' => 'Pathological Q waves', 'avb1' => '1st-degree AV block', 'avb2' => '2nd-degree AV block', 'avb3' => 'Complete heart block', 'ectopics' => 'Ectopics']),
                F::textarea('interpretation', 'Interpretation', ['required' => true]),
            ]],
            ['key' => 'echo', 'title' => 'Echocardiogram', 'date_field' => 'echo_date', 'fields' => [
                F::date('echo_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Type', ['tte' => 'Transthoracic', 'tee' => 'Transoesophageal', 'stress' => 'Stress echo']),
                F::integer('lvef', 'LVEF', '%', 5, 85),
                F::number('lvedd', 'LVEDD', 'mm', 20, 100),
                F::number('ivsd', 'IVSd', 'mm', 3, 40),
                F::select('wall_motion', 'Regional wall motion', ['normal' => 'Normal', 'rwma' => 'Regional abnormality', 'global' => 'Global hypokinesia']),
                F::select('diastolic', 'Diastolic function', ['normal' => 'Normal', 'g1' => 'Grade I', 'g2' => 'Grade II', 'g3' => 'Grade III', 'indeterminate' => 'Indeterminate']),
                F::number('tapse', 'TAPSE', 'mm', 3, 40),
                F::integer('pasp', 'PA systolic pressure', 'mmHg', 5, 150),
                F::repeater('valves', 'Valve lesions', [
                    F::select('valve', 'Valve', ['aortic' => 'Aortic', 'mitral' => 'Mitral', 'tricuspid' => 'Tricuspid', 'pulmonary' => 'Pulmonary', 'prosthetic' => 'Prosthetic']),
                    F::select('lesion', 'Lesion', ['stenosis' => 'Stenosis', 'regurgitation' => 'Regurgitation', 'mixed' => 'Mixed']),
                    F::select('severity', 'Severity', ['trivial' => 'Trivial', 'mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe']),
                ]),
                F::select('pericardium', 'Pericardium', ['normal' => 'Normal', 'small' => 'Small effusion', 'moderate' => 'Moderate effusion', 'large' => 'Large effusion', 'tamponade' => 'Tamponade physiology']),
                F::textarea('conclusion', 'Conclusion', ['required' => true]),
            ]],
            ['key' => 'af_risk', 'title' => 'AF stroke & bleeding risk', 'description' => 'CHA₂DS₂-VASc and HAS-BLED.', 'fields' => [
                F::section('CHA₂DS₂-VASc'),
                F::yesno('chf', 'Congestive heart failure / LV dysfunction'), F::yesno('htn', 'Hypertension'),
                F::select('age_band', 'Age', ['lt65' => '< 65', '65_74' => '65–74', 'ge75' => '≥ 75'], ['required' => true]),
                F::yesno('dm', 'Diabetes'), F::yesno('stroke', 'Prior stroke / TIA / thromboembolism'),
                F::yesno('vascular', 'Vascular disease (MI, PAD, aortic plaque)'), F::select('sex', 'Sex', ['m' => 'Male', 'f' => 'Female'], ['required' => true]),
                F::section('HAS-BLED'),
                F::yesno('hb_htn', 'Uncontrolled hypertension (SBP > 160)'), F::yesno('hb_renal', 'Abnormal renal function'), F::yesno('hb_liver', 'Abnormal liver function'),
                F::yesno('hb_stroke', 'Stroke'), F::yesno('hb_bleed', 'Bleeding history / predisposition'), F::yesno('hb_inr', 'Labile INR'),
                F::yesno('hb_elderly', 'Elderly (> 65)'), F::yesno('hb_drugs', 'Antiplatelet / NSAID'), F::yesno('hb_alcohol', 'Alcohol ≥ 8 drinks/week'),
                F::select('decision', 'Anticoagulation decision', ['doac' => 'DOAC started / continued', 'warfarin' => 'Warfarin', 'none' => 'Not anticoagulated', 'declined' => 'Declined']),
            ]],
            ['key' => 'hf_review', 'title' => 'Heart failure review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::number('weight_kg', 'Weight', 'kg', 20, 300), F::number('dry_weight', 'Target dry weight', 'kg', 20, 300),
                F::score('nyha', 'NYHA class', [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV']),
                F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280), F::integer('hr', 'Heart rate', 'bpm', 20, 250),
                F::number('potassium', 'Potassium', 'mmol/L', 1, 10), F::number('creatinine', 'Creatinine', 'µmol/L', 10, 2000),
                F::integer('ntprobnp', 'NT-proBNP', 'pg/mL', 0, 100000),
                F::checks('gdmt', 'Guideline-directed therapy', ['arni_acei_arb' => 'ARNI / ACEi / ARB', 'beta_blocker' => 'Beta-blocker', 'mra' => 'MRA', 'sglt2i' => 'SGLT2 inhibitor', 'diuretic' => 'Loop diuretic', 'icd_crt' => 'ICD / CRT']),
                F::textarea('plan', 'Plan / titration'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'lvef', 'title' => 'LVEF', 'form' => 'echo', 'unit' => '%', 'y_min' => 0, 'y_max' => 80, 'series' => [['field' => 'lvef', 'label' => 'LVEF']], 'bands' => [['from' => 0, 'to' => 40, 'label' => 'Reduced (≤ 40%)', 'color' => 'rgba(220,38,38,0.06)'], ['from' => 50, 'to' => 80, 'label' => 'Preserved', 'color' => 'rgba(34,197,94,0.06)']]],
            ['key' => 'hf_weight', 'title' => 'Heart failure weight', 'form' => 'hf_review', 'unit' => 'kg', 'series' => [['field' => 'weight_kg', 'label' => 'Weight'], ['field' => 'dry_weight', 'label' => 'Dry weight']]],
            ['key' => 'bnp', 'title' => 'NT-proBNP', 'form' => 'hf_review', 'unit' => 'pg/mL', 'series' => [['field' => 'ntprobnp', 'label' => 'NT-proBNP']]],
            ['key' => 'qtc', 'title' => 'QTc (Bazett)', 'form' => 'ecg', 'unit' => 'ms', 'series' => [['computed' => 'qtc_bazett', 'label' => 'QTc']], 'bands' => [['from' => 500, 'to' => 700, 'label' => '> 500 ms', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'bp', 'title' => 'Blood pressure', 'form' => 'assessment', 'unit' => 'mmHg', 'series' => [['field' => 'sbp', 'label' => 'Systolic'], ['field' => 'dbp', 'label' => 'Diastolic']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        $yes = fn ($k) => ($d[$k] ?? null) === 'yes' ? 1 : 0;
        switch ($formKey) {
            case 'assessment':
                if ($bp = self::bpResult($d)) $out[] = $bp;
                if (($c = self::n($d, 'nyha')) !== null && $c >= 3) $out[] = self::result('nyha', 'NYHA class', (int) $c, 'Advanced symptoms', 'warn');
                if ($b = self::bmi($d)) $out[] = $b;
                break;
            case 'ecg':
                if (($qt = self::n($d, 'qt')) && ($hr = self::n($d, 'rate'))) {
                    $rr = 60 / $hr;
                    $bazett = $qt / sqrt($rr);
                    $frid = $qt / ($rr ** (1 / 3));
                    [$i, $l] = self::band($bazett, [[350, 'Short', 'warn'], [460, 'Normal', 'normal'], [500, 'Prolonged', 'warn'], [null, 'Markedly prolonged (> 500 ms)', 'alert']]);
                    $out[] = self::result('qtc_bazett', 'QTc (Bazett)', (int) round($bazett), $i, $l, 'ms');
                    $out[] = self::result('qtc_frid', 'QTc (Fridericia)', (int) round($frid), null, 'normal', 'ms');
                }
                if (($pr = self::n($d, 'pr')) !== null && $pr > 200) $out[] = self::result('pr', 'PR', (int) $pr, 'Prolonged (> 200 ms)', 'warn', 'ms');
                if (($qrs = self::n($d, 'qrs')) !== null && $qrs >= 120) $out[] = self::result('qrs', 'QRS', (int) $qrs, 'Broad (≥ 120 ms)', 'warn', 'ms');
                if (array_intersect($d['findings'] ?? [], ['ste', 'avb3'])) $out[] = self::result('urgent', 'Urgent ECG finding', 'Yes', 'ST elevation / complete heart block', 'alert');
                break;
            case 'echo':
                if (($ef = self::n($d, 'lvef')) !== null) {
                    [$i, $l] = self::band($ef, [[41, 'Reduced (HFrEF range)', 'alert'], [50, 'Mildly reduced', 'warn'], [null, 'Preserved', 'normal']]);
                    $out[] = self::result('lvef', 'LVEF', (int) $ef, $i, $l, '%');
                }
                $severe = collect($d['valves'] ?? [])->where('severity', 'severe')->count();
                if ($severe) $out[] = self::result('severe_valve', 'Severe valve lesions', $severe, 'Consider intervention referral', 'alert');
                if (($p = self::n($d, 'pasp')) !== null && $p > 35) $out[] = self::result('pasp', 'PASP', (int) $p, 'Possible pulmonary hypertension', 'warn', 'mmHg');
                if (($d['pericardium'] ?? null) === 'tamponade') $out[] = self::result('tamponade', 'Tamponade physiology', 'Yes', 'Emergency', 'alert');
                break;
            case 'af_risk':
                if (!empty($d['age_band']) && !empty($d['sex'])) {
                    $cha = $yes('chf') + $yes('htn') + $yes('dm') + 2 * $yes('stroke') + $yes('vascular')
                        + ($d['age_band'] === 'ge75' ? 2 : ($d['age_band'] === '65_74' ? 1 : 0)) + ($d['sex'] === 'f' ? 1 : 0);
                    $nonSex = $cha - ($d['sex'] === 'f' ? 1 : 0);
                    $rec = $nonSex >= 2 ? 'Oral anticoagulation recommended' : ($nonSex === 1 ? 'Consider oral anticoagulation' : 'Anticoagulation not indicated on score');
                    $out[] = self::result('cha2ds2vasc', 'CHA₂DS₂-VASc', $cha, $rec, $nonSex >= 2 ? 'alert' : ($nonSex === 1 ? 'warn' : 'normal'));
                }
                $hb = $yes('hb_htn') + $yes('hb_renal') + $yes('hb_liver') + $yes('hb_stroke') + $yes('hb_bleed') + $yes('hb_inr') + $yes('hb_elderly') + $yes('hb_drugs') + $yes('hb_alcohol');
                $out[] = self::result('hasbled', 'HAS-BLED', $hb, $hb >= 3 ? 'High bleeding risk — address modifiable factors' : 'Lower bleeding risk', $hb >= 3 ? 'warn' : 'normal');
                break;
            case 'hf_review':
                if (($w = self::n($d, 'weight_kg')) !== null && ($dw = self::n($d, 'dry_weight')) !== null && $w - $dw >= 2) {
                    $out[] = self::result('fluid', 'Above dry weight', round($w - $dw, 1), 'Possible fluid overload', 'warn', 'kg');
                }
                if (($k = self::n($d, 'potassium')) !== null && $k > 5.5) $out[] = self::result('k', 'Potassium', $k, 'Hyperkalaemia — review MRA/ACEi', 'alert', 'mmol/L');
                $gdmt = count(array_intersect($d['gdmt'] ?? [], ['arni_acei_arb', 'beta_blocker', 'mra', 'sglt2i']));
                $out[] = self::result('gdmt', 'Foundational HFrEF therapies', $gdmt . '/4', null, $gdmt < 4 ? 'warn' : 'normal');
                break;
        }
        return $out;
    }
}
