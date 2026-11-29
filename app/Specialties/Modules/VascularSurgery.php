<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Vascular Surgery. Ankle-brachial pressure index (AHA/ACC 2016 thresholds), Rutherford classification,
 * venous assessment (CEAP 2020), diabetic foot (Wagner grade, monofilament), AAA surveillance, leg ulcer wound.
 */
class VascularSurgery extends SpecialtyModule
{
    public function key(): string { return 'vascular'; }
    public function name(): string { return 'Vascular Surgery'; }
    public function specialties(): array { return ['Vascular Surgery']; }
    public function description(): string { return 'ABPI, Rutherford PAD class, CEAP venous assessment, diabetic foot (Wagner), AAA surveillance and ulcer measurement.'; }

    public function forms(): array
    {
        return [
            ['key' => 'abpi', 'title' => 'Ankle-brachial pressure index', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::section('Brachial systolic (mmHg)'),
                F::integer('brachial_r', 'Right brachial', 'mmHg', 30, 300), F::integer('brachial_l', 'Left brachial', 'mmHg', 30, 300),
                F::section('Right ankle (mmHg)'),
                F::integer('dp_r', 'Dorsalis pedis', 'mmHg', 0, 350), F::integer('pt_r', 'Posterior tibial', 'mmHg', 0, 350),
                F::section('Left ankle (mmHg)'),
                F::integer('dp_l', 'Dorsalis pedis', 'mmHg', 0, 350), F::integer('pt_l', 'Posterior tibial', 'mmHg', 0, 350),
                F::number('tbi_r', 'Toe-brachial index right', null, 0, 1.5), F::number('tbi_l', 'Toe-brachial index left', null, 0, 1.5),
                F::textarea('notes', 'Waveforms / notes'),
            ]],
            ['key' => 'pad', 'title' => 'Peripheral arterial disease assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::side('side', 'Affected limb'),
                F::score('rutherford', 'Rutherford category', [0 => 'Asymptomatic', 1 => 'Mild claudication', 2 => 'Moderate claudication', 3 => 'Severe claudication', 4 => 'Ischaemic rest pain', 5 => 'Minor tissue loss', 6 => 'Major tissue loss'], ['cols' => 2]),
                F::integer('claudication_m', 'Claudication distance', 'm', 0, 5000),
                F::section('Pulses (R / L)'),
                F::select('femoral', 'Femoral', self::pulses()), F::select('popliteal', 'Popliteal', self::pulses()),
                F::select('dp', 'Dorsalis pedis', self::pulses()), F::select('pt', 'Posterior tibial', self::pulses()),
                F::checks('risk_factors', 'Risk factors', ['smoking' => 'Smoking', 'diabetes' => 'Diabetes', 'htn' => 'Hypertension', 'lipids' => 'Dyslipidaemia', 'ckd' => 'CKD']),
                F::checks('bmt', 'Best medical therapy', ['antiplatelet' => 'Antiplatelet', 'statin' => 'High-intensity statin', 'smoking_cessation' => 'Smoking cessation', 'exercise' => 'Supervised exercise']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'venous', 'title' => 'Venous assessment (CEAP)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::side('side'),
                F::select('ceap_c', 'CEAP clinical class', ['C0' => 'C0 No visible signs', 'C1' => 'C1 Telangiectasia / reticular', 'C2' => 'C2 Varicose veins', 'C3' => 'C3 Oedema', 'C4a' => 'C4a Pigmentation / eczema', 'C4b' => 'C4b Lipodermatosclerosis', 'C4c' => 'C4c Corona phlebectatica', 'C5' => 'C5 Healed ulcer', 'C6' => 'C6 Active ulcer', 'C6r' => 'C6r Recurrent active ulcer'], ['required' => true]),
                F::checks('reflux', 'Duplex reflux', ['gsv' => 'Great saphenous', 'ssv' => 'Small saphenous', 'perforator' => 'Perforator', 'deep' => 'Deep venous', 'obstruction' => 'Deep obstruction / post-thrombotic']),
                F::select('compression', 'Compression', ['none' => 'None', 'class1' => 'Class 1', 'class2' => 'Class 2', 'class3' => 'Class 3', 'bandaging' => 'Multilayer bandaging']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'diabetic_foot', 'title' => 'Diabetic foot assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::side('side'),
                F::score('wagner', 'Wagner grade', [0 => 'No ulcer (high-risk foot)', 1 => 'Superficial ulcer', 2 => 'Deep ulcer to tendon / capsule', 3 => 'Deep with abscess / osteomyelitis', 4 => 'Forefoot gangrene', 5 => 'Whole-foot gangrene'], ['cols' => 2]),
                F::select('monofilament', 'Monofilament (10 g)', ['intact' => 'Sensation intact', 'reduced' => 'Reduced', 'absent' => 'Absent']),
                F::select('pulses', 'Foot pulses', ['present' => 'Present', 'reduced' => 'Reduced', 'absent' => 'Absent']),
                F::checks('deformity', 'Deformity', ['charcot' => 'Charcot', 'hallux_valgus' => 'Hallux valgus', 'claw' => 'Claw toes', 'callus' => 'Callus', 'amputation' => 'Previous amputation']),
                F::radio('probe_to_bone', 'Probe-to-bone', ['negative' => 'Negative', 'positive' => 'Positive']),
                F::textarea('plan', 'Plan / offloading'),
            ]],
            ['key' => 'aaa', 'title' => 'AAA surveillance', 'date_field' => 'scan_date', 'fields' => [
                F::date('scan_date', 'Scan date', ['required' => true, 'default' => 'today']),
                F::select('modality', 'Modality', ['us' => 'Ultrasound', 'ct' => 'CT angiography']),
                F::number('diameter_mm', 'Maximum AP diameter', 'mm', 10, 150, ['required' => true]),
                F::radio('symptomatic', 'Symptomatic (pain / tenderness)', ['no' => 'No', 'yes' => 'Yes']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'ulcer', 'title' => 'Leg / foot ulcer measurement', 'date_field' => 'assess_date', 'fields' => PlasticSurgery::woundFields()],
        ];
    }

    private static function pulses(): array { return ['pp' => 'R + / L +', 'pa' => 'R + / L absent', 'ap' => 'R absent / L +', 'aa' => 'Both absent', 'reduced' => 'Reduced']; }

    public function charts(): array
    {
        return [
            ['key' => 'abpi', 'title' => 'ABPI', 'form' => 'abpi', 'y_min' => 0, 'y_max' => 1.6, 'series' => [['computed' => 'abpi_r', 'label' => 'Right'], ['computed' => 'abpi_l', 'label' => 'Left']], 'bands' => [['from' => 1.0, 'to' => 1.4, 'label' => 'Normal 1.0–1.4', 'color' => 'rgba(34,197,94,0.07)'], ['from' => 0, 'to' => 0.9, 'label' => 'PAD ≤ 0.90', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'aaa', 'title' => 'AAA diameter', 'form' => 'aaa', 'unit' => 'mm', 'series' => [['field' => 'diameter_mm', 'label' => 'Diameter']], 'bands' => [['from' => 55, 'to' => 150, 'label' => '≥ 55 mm repair threshold', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'ulcer', 'title' => 'Ulcer area', 'form' => 'ulcer', 'unit' => 'cm²', 'y_min' => 0, 'series' => [['computed' => 'area', 'label' => 'Area']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'abpi') {
            $brachial = max(self::n($d, 'brachial_r') ?? 0, self::n($d, 'brachial_l') ?? 0);
            foreach (['r' => 'Right', 'l' => 'Left'] as $s => $n) {
                $ankle = max(self::n($d, "dp_$s") ?? 0, self::n($d, "pt_$s") ?? 0);
                if (!$brachial || !$ankle) continue;
                $abpi = $ankle / $brachial;
                [$i, $l] = self::band($abpi, [[0.4, 'Severe ischaemia (< 0.40)', 'alert'], [0.91, 'PAD (0.40–0.90)', 'alert'], [1.0, 'Borderline (0.91–0.99)', 'warn'], [1.41, 'Normal (1.00–1.40)', 'normal'], [null, 'Non-compressible (> 1.40) — use TBI', 'warn']]);
                $out[] = self::result("abpi_$s", "$n ABPI", round($abpi, 2), $i, $l);
                if ($abpi < 0.8) $out[] = self::result("compression_$s", "$n leg", 'Avoid full compression', 'ABPI < 0.8', 'warn');
            }
        }
        if ($formKey === 'pad' && ($r = self::n($d, 'rutherford')) !== null && $r >= 4) $out[] = self::result('clti', 'Chronic limb-threatening ischaemia', 'Rutherford ' . (int) $r, 'Urgent vascular assessment', 'alert');
        if ($formKey === 'venous' && in_array($d['ceap_c'] ?? null, ['C5', 'C6', 'C6r'], true)) $out[] = self::result('ulcer', 'Venous ulcer (current / healed)', $d['ceap_c'], 'Check ABPI before compression', 'warn');
        if ($formKey === 'diabetic_foot') {
            if (($w = self::n($d, 'wagner')) !== null && $w >= 3) $out[] = self::result('wagner', 'Wagner grade', (int) $w, 'Urgent MDT foot / vascular review', 'alert');
            if (($d['probe_to_bone'] ?? null) === 'positive') $out[] = self::result('ptb', 'Probe-to-bone positive', 'Yes', 'Osteomyelitis likely — imaging', 'alert');
            if (($d['monofilament'] ?? null) === 'absent') $out[] = self::result('neuropathy', 'Loss of protective sensation', 'Yes', null, 'warn');
        }
        if ($formKey === 'aaa' && ($dia = self::n($d, 'diameter_mm')) !== null) {
            [$i, $l] = self::band($dia, [[30, 'Normal aorta', 'normal'], [45, 'Small AAA — surveillance', 'warn'], [55, 'Medium AAA — 3-monthly surveillance', 'warn'], [null, 'Large AAA (≥ 55 mm) — refer for repair', 'alert']]);
            $out[] = self::result('aaa', 'AAA', $dia, $i, $l, 'mm');
            if (($d['symptomatic'] ?? null) === 'yes') $out[] = self::result('symptomatic', 'Symptomatic aneurysm', 'Yes', 'Emergency vascular review', 'alert');
        }
        if ($formKey === 'ulcer') $out = array_merge($out, PlasticSurgery::woundCompute($d));
        return $out;
    }
}
