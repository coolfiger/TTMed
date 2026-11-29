<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Rheumatology. RA disease activity (DAS28-ESR and CDAI), BASDAI for axial spondyloarthritis,
 * gout review (treat-to-target urate < 360 µmol/L), DMARD safety monitoring.
 */
class Rheumatology extends SpecialtyModule
{
    public function key(): string { return 'rheumatology'; }
    public function name(): string { return 'Rheumatology'; }
    public function specialties(): array { return ['Rheumatology']; }
    public function description(): string { return 'RA disease activity (DAS28-ESR, CDAI), BASDAI, gout treat-to-target and DMARD monitoring.'; }

    public function forms(): array
    {
        $basdai = ['Fatigue / tiredness', 'Neck, back or hip pain', 'Pain / swelling in other joints', 'Discomfort from tender areas', 'Morning stiffness severity'];
        $b = [F::date('assess_date', 'Date', ['required' => true, 'default' => 'today'])];
        foreach ($basdai as $i => $t) $b[] = F::integer('b' . ($i + 1), ($i + 1) . '. ' . $t . ' (0–10)', null, 0, 10);
        $b[] = F::score('b6', '6. Morning stiffness duration', [0 => '0 h', 2 => '30 min', 5 => '1 h', 7 => '1.5 h', 10 => '≥ 2 h']);
        return [
            ['key' => 'ra_activity', 'title' => 'RA disease activity (DAS28 / CDAI)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('tjc28', 'Tender joint count (28)', null, 0, 28, ['required' => true]),
                F::integer('sjc28', 'Swollen joint count (28)', null, 0, 28, ['required' => true]),
                F::integer('esr', 'ESR', 'mm/h', 0, 150),
                F::number('crp', 'CRP', 'mg/L', 0, 500),
                F::integer('patient_global', 'Patient global assessment (0–100 mm)', null, 0, 100),
                F::number('evaluator_global', 'Evaluator global assessment (0–10)', null, 0, 10, ['step' => 0.5]),
                F::integer('morning_stiffness', 'Morning stiffness', 'min', 0, 1440),
                F::text('joints_involved', 'Joints involved', ['cols' => 2]),
                F::text('dmards', 'Current DMARDs / biologics', ['cols' => 2]),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'basdai', 'title' => 'BASDAI (axial SpA)', 'date_field' => 'assess_date', 'fields' => $b],
            ['key' => 'gout', 'title' => 'Gout review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('urate', 'Serum urate', 'µmol/L', 50, 1500),
                F::integer('flares', 'Flares since last review', null, 0, 100),
                F::radio('tophi', 'Tophi present', ['no' => 'No', 'yes' => 'Yes']),
                F::text('ult', 'Urate-lowering therapy & dose', ['cols' => 2]),
                F::radio('prophylaxis', 'Flare prophylaxis (colchicine / NSAID)', ['yes' => 'Yes', 'no' => 'No']),
                F::number('egfr', 'eGFR', 'mL/min/1.73m²', 1, 200),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'dmard_monitoring', 'title' => 'DMARD monitoring', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('drug', 'Drug', ['methotrexate' => 'Methotrexate', 'leflunomide' => 'Leflunomide', 'sulfasalazine' => 'Sulfasalazine', 'hcq' => 'Hydroxychloroquine', 'azathioprine' => 'Azathioprine', 'mmf' => 'Mycophenolate', 'biologic' => 'Biologic / JAK inhibitor']),
                F::number('wbc', 'WBC', '×10⁹/L', 0, 100), F::number('neutrophils', 'Neutrophils', '×10⁹/L', 0, 80), F::integer('platelets', 'Platelets', '×10⁹/L', 0, 2000),
                F::integer('alt', 'ALT', 'U/L', 0, 5000), F::number('albumin', 'Albumin', 'g/L', 5, 60), F::integer('creatinine', 'Creatinine', 'µmol/L', 10, 2000),
                F::date('eye_screen', 'Last retinal screen (HCQ)', ['show_if' => ['drug' => ['hcq']]]),
                F::radio('tb_screen', 'TB screening done (biologic)', ['yes' => 'Yes', 'no' => 'No'], ['show_if' => ['drug' => ['biologic']]]),
                F::textarea('action', 'Action'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'das28', 'title' => 'DAS28-ESR', 'form' => 'ra_activity', 'y_min' => 0, 'y_max' => 9, 'series' => [['computed' => 'das28', 'label' => 'DAS28-ESR']], 'bands' => [['from' => 0, 'to' => 2.6, 'label' => 'Remission', 'color' => 'rgba(34,197,94,0.07)'], ['from' => 5.1, 'to' => 9, 'label' => 'High', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'cdai', 'title' => 'CDAI', 'form' => 'ra_activity', 'y_min' => 0, 'y_max' => 76, 'series' => [['computed' => 'cdai', 'label' => 'CDAI']]],
            ['key' => 'basdai', 'title' => 'BASDAI', 'form' => 'basdai', 'y_min' => 0, 'y_max' => 10, 'series' => [['computed' => 'basdai', 'label' => 'BASDAI']], 'bands' => [['from' => 4, 'to' => 10, 'label' => 'Active (≥ 4)', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'urate', 'title' => 'Serum urate', 'form' => 'gout', 'unit' => 'µmol/L', 'series' => [['field' => 'urate', 'label' => 'Urate']], 'bands' => [['from' => 0, 'to' => 360, 'label' => 'Target < 360', 'color' => 'rgba(34,197,94,0.07)']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'ra_activity') {
            $t = self::n($d, 'tjc28'); $s = self::n($d, 'sjc28'); $esr = self::n($d, 'esr'); $gh = self::n($d, 'patient_global');
            if ($t !== null && $s !== null && $esr !== null && $gh !== null) {
                $das = 0.56 * sqrt($t) + 0.28 * sqrt($s) + 0.70 * log(max($esr, 1)) + 0.014 * $gh;
                [$i, $l] = self::band($das, [[2.6, 'Remission', 'normal'], [3.21, 'Low activity', 'normal'], [5.11, 'Moderate activity', 'warn'], [null, 'High activity', 'alert']]);
                $out[] = self::result('das28', 'DAS28-ESR', round($das, 2), $i, $l);
            }
            if ($t !== null && $s !== null && $gh !== null && ($ev = self::n($d, 'evaluator_global')) !== null) {
                $cdai = $t + $s + $gh / 10 + $ev;
                [$i, $l] = self::band($cdai, [[2.81, 'Remission', 'normal'], [10.01, 'Low activity', 'normal'], [22.01, 'Moderate activity', 'warn'], [null, 'High activity', 'alert']]);
                $out[] = self::result('cdai', 'CDAI', round($cdai, 1), $i, $l);
            }
        }
        if ($formKey === 'basdai' && ($q = self::sum($d, ['b1', 'b2', 'b3', 'b4'])) !== null && isset($d['b5'], $d['b6'])) {
            $score = ($q + ((float) $d['b5'] + (float) $d['b6']) / 2) / 5;
            $out[] = self::result('basdai', 'BASDAI', round($score, 1), $score >= 4 ? 'Active disease (≥ 4)' : 'Inactive / low', $score >= 4 ? 'warn' : 'normal');
        }
        if ($formKey === 'gout') {
            if (($u = self::n($d, 'urate')) !== null) {
                $target = ($d['tophi'] ?? 'no') === 'yes' ? 300 : 360;
                $out[] = self::result('urate', 'Urate', (int) $u, $u < $target ? "At target (< $target)" : "Above target (< $target)", $u < $target ? 'normal' : 'warn', 'µmol/L');
            }
            if ((self::n($d, 'flares') ?? 0) >= 2) $out[] = self::result('flares', 'Recurrent flares', (int) $d['flares'], 'Indication for / escalation of ULT', 'warn');
        }
        if ($formKey === 'dmard_monitoring') {
            if (($n = self::n($d, 'neutrophils')) !== null && $n < 1.6) $out[] = self::result('neut', 'Neutrophils', $n, '< 1.6 — withhold & discuss', 'alert', '×10⁹/L');
            if (($w = self::n($d, 'wbc')) !== null && $w < 3.5) $out[] = self::result('wbc', 'WBC', $w, '< 3.5 — withhold & discuss', 'alert', '×10⁹/L');
            if (($p = self::n($d, 'platelets')) !== null && $p < 140) $out[] = self::result('plt', 'Platelets', (int) $p, '< 140 — withhold & discuss', 'alert', '×10⁹/L');
            if (($a = self::n($d, 'alt')) !== null && $a > 100) $out[] = self::result('alt', 'ALT', (int) $a, '> 100 U/L — withhold & discuss', 'alert', 'U/L');
        }
        return $out;
    }
}
