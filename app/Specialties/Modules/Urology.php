<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Urology. IPSS with QoL item (AUA/IPSS bands 0–7 / 8–19 / 20–35), uroflowmetry with PVR, PSA with PSA density,
 * stone record, cystoscopy, continence assessment.
 */
class Urology extends SpecialtyModule
{
    public function key(): string { return 'urology'; }
    public function name(): string { return 'Urology'; }
    public function specialties(): array { return ['Urology']; }
    public function description(): string { return 'IPSS symptom scoring, uroflowmetry and residuals, PSA trend with PSA density, stones, cystoscopy and continence.'; }

    public function forms(): array
    {
        $q = [[0 => 'Not at all', 1 => 'Less than 1 in 5 times', 2 => 'Less than half the time', 3 => 'About half the time', 4 => 'More than half the time', 5 => 'Almost always']];
        $items = ['Incomplete emptying', 'Frequency (again within 2 hours)', 'Intermittency', 'Urgency', 'Weak stream', 'Straining'];
        $ipss = [];
        foreach ($items as $i => $t) $ipss[] = F::score('q' . ($i + 1), ($i + 1) . '. ' . $t, $q[0], ['cols' => 2]);
        $ipss[] = F::score('q7', '7. Nocturia (times per night)', [0 => 'None', 1 => '1 time', 2 => '2 times', 3 => '3 times', 4 => '4 times', 5 => '5 or more'], ['cols' => 2]);
        $ipss[] = F::score('qol', 'Quality of life due to urinary symptoms', [0 => 'Delighted', 1 => 'Pleased', 2 => 'Mostly satisfied', 3 => 'Mixed', 4 => 'Mostly dissatisfied', 5 => 'Unhappy', 6 => 'Terrible'], ['cols' => 2]);
        return [
            ['key' => 'ipss', 'title' => 'IPSS (prostate symptoms)', 'description' => 'Over the past month…', 'fields' => $ipss],
            ['key' => 'uroflow', 'title' => 'Uroflowmetry & bladder scan', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::number('qmax', 'Qmax', 'mL/s', 0, 80), F::number('qave', 'Qave', 'mL/s', 0, 60),
                F::integer('voided', 'Voided volume', 'mL', 0, 1500), F::integer('pvr', 'Post-void residual', 'mL', 0, 3000),
                F::select('curve', 'Flow curve', ['bell' => 'Bell (normal)', 'plateau' => 'Plateau (stricture)', 'intermittent' => 'Intermittent / straining', 'prolonged' => 'Prolonged, low (obstruction / underactivity)']),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'psa', 'title' => 'PSA & prostate assessment', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::number('psa', 'Total PSA', 'ng/mL', 0, 10000, ['required' => true]),
                F::number('free_psa_pct', 'Free PSA', '%', 0, 100),
                F::integer('prostate_vol', 'Prostate volume (TRUS / MRI)', 'mL', 5, 500),
                F::select('dre', 'DRE', ['benign' => 'Benign / smooth', 'enlarged' => 'Enlarged, benign', 'nodule' => 'Nodule', 'hard' => 'Hard / irregular', 'nd' => 'Not done']),
                F::score('pirads', 'MRI PI-RADS', [1 => 'Very low', 2 => 'Low', 3 => 'Intermediate', 4 => 'High', 5 => 'Very high']),
                F::text('biopsy', 'Biopsy result (ISUP grade group)', ['cols' => 2]),
                F::radio('on_5ari', 'On 5-alpha-reductase inhibitor', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'stone', 'title' => 'Urinary stone record', 'date_field' => 'event_date', 'fields' => [
                F::date('event_date', 'Date', ['required' => true, 'default' => 'today']),
                F::side('side'),
                F::select('location', 'Location', ['kidney_upper' => 'Kidney — upper pole', 'kidney_mid' => 'Kidney — mid', 'kidney_lower' => 'Kidney — lower pole', 'pelvis' => 'Renal pelvis', 'puj' => 'PUJ', 'prox_ureter' => 'Proximal ureter', 'mid_ureter' => 'Mid ureter', 'distal_ureter' => 'Distal ureter', 'vuj' => 'VUJ', 'bladder' => 'Bladder']),
                F::number('size_mm', 'Size', 'mm', 1, 100), F::integer('hu', 'Density', 'HU', 0, 2500),
                F::select('hydronephrosis', 'Hydronephrosis', ['none' => 'None', 'mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe']),
                F::radio('infection', 'Signs of infection / sepsis', ['no' => 'No', 'yes' => 'Yes']),
                F::select('management', 'Management', ['conservative' => 'Watchful / MET', 'eswl' => 'ESWL', 'urs' => 'Ureteroscopy', 'pcnl' => 'PCNL', 'stent' => 'JJ stent', 'nephrostomy' => 'Nephrostomy']),
                F::text('analysis', 'Stone analysis'),
            ]],
            ['key' => 'cystoscopy', 'title' => 'Cystoscopy', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Type', ['flexible' => 'Flexible', 'rigid' => 'Rigid']),
                F::text('indication', 'Indication', ['cols' => 2]),
                F::text('urethra', 'Urethra', ['cols' => 2]), F::text('prostate', 'Prostate'),
                F::select('bladder', 'Bladder', ['normal' => 'Normal', 'trabeculated' => 'Trabeculated', 'tumour' => 'Tumour', 'stone' => 'Stone', 'inflamed' => 'Inflamed', 'diverticulum' => 'Diverticulum']),
                F::textarea('findings', 'Findings', ['required' => true]),
                F::radio('biopsy', 'Biopsy', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'continence', 'title' => 'Continence assessment', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Incontinence type', ['stress' => 'Stress', 'urge' => 'Urge / OAB', 'mixed' => 'Mixed', 'overflow' => 'Overflow', 'functional' => 'Functional', 'continuous' => 'Continuous']),
                F::integer('pads', 'Pads per day', null, 0, 30),
                F::integer('frequency_day', 'Daytime frequency', null, 0, 50), F::integer('nocturia', 'Nocturia', null, 0, 20),
                F::integer('iciq', 'ICIQ-UI SF total', null, 0, 21),
                F::textarea('plan', 'Plan (pelvic floor, bladder training, medication)'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'ipss', 'title' => 'IPSS', 'form' => 'ipss', 'y_min' => 0, 'y_max' => 35, 'series' => [['computed' => 'ipss', 'label' => 'IPSS']], 'bands' => [['from' => 20, 'to' => 35, 'label' => 'Severe', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'psa', 'title' => 'PSA', 'form' => 'psa', 'unit' => 'ng/mL', 'series' => [['field' => 'psa', 'label' => 'PSA']]],
            ['key' => 'flow', 'title' => 'Qmax & residual', 'form' => 'uroflow', 'series' => [['field' => 'qmax', 'label' => 'Qmax (mL/s)'], ['field' => 'pvr', 'label' => 'PVR (mL)']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'ipss' && ($t = self::sum($d, ['q1', 'q2', 'q3', 'q4', 'q5', 'q6', 'q7'])) !== null) {
            [$i, $l] = self::band($t, [[8, 'Mild', 'normal'], [20, 'Moderate', 'warn'], [null, 'Severe', 'alert']]);
            $out[] = self::result('ipss', 'IPSS', (int) $t, $i, $l);
            $storage = self::sum($d, ['q2', 'q4', 'q7']); $voiding = self::sum($d, ['q1', 'q3', 'q5', 'q6']);
            $out[] = self::result('split', 'Voiding / storage', (int) $voiding . ' / ' . (int) $storage);
            if (isset($d['qol'])) $out[] = self::result('qol', 'QoL score', (int) $d['qol'], null, $d['qol'] >= 4 ? 'warn' : 'normal');
        }
        if ($formKey === 'uroflow') {
            $v = self::n($d, 'voided'); $q = self::n($d, 'qmax');
            if ($q !== null) {
                if ($v !== null && $v < 150) $out[] = self::result('vol', 'Voided volume < 150 mL', (int) $v, 'Flow may be unreliable — repeat', 'warn', 'mL');
                [$i, $l] = self::band($q, [[10, 'Low — obstruction likely', 'alert'], [15, 'Equivocal', 'warn'], [null, 'Normal', 'normal']]);
                $out[] = self::result('qmax', 'Qmax', $q, $i, $l, 'mL/s');
            }
            if (($p = self::n($d, 'pvr')) !== null && $p > 200) $out[] = self::result('pvr', 'Post-void residual', (int) $p, $p > 400 ? 'Chronic retention range' : 'Significant residual', $p > 400 ? 'alert' : 'warn', 'mL');
        }
        if ($formKey === 'psa' && ($psa = self::n($d, 'psa')) !== null) {
            if (($vol = self::n($d, 'prostate_vol'))) {
                $dens = $psa / $vol;
                $out[] = self::result('psad', 'PSA density', round($dens, 3), $dens > 0.15 ? '> 0.15 — higher risk of significant cancer' : null, $dens > 0.15 ? 'warn' : 'normal', 'ng/mL/mL');
            }
            if (($d['on_5ari'] ?? null) === 'yes') $out[] = self::result('psa_adj', 'PSA adjusted for 5-ARI (×2)', round($psa * 2, 2), 'Finasteride / dutasteride halve PSA', 'normal', 'ng/mL');
            if (($f = self::n($d, 'free_psa_pct')) !== null && $f < 10) $out[] = self::result('fpsa', 'Free PSA', $f, '< 10% — higher cancer probability', 'warn', '%');
            if (in_array($d['dre'] ?? null, ['nodule', 'hard'], true) || (self::n($d, 'pirads') ?? 0) >= 4) $out[] = self::result('suspicious', 'Suspicious for cancer', 'Yes', 'Biopsy / MDT pathway', 'alert');
        }
        if ($formKey === 'stone') {
            if (($d['infection'] ?? null) === 'yes' && ($d['hydronephrosis'] ?? 'none') !== 'none') $out[] = self::result('obstructed_infected', 'Obstructed infected system', 'Yes', 'Emergency decompression', 'alert');
            if (($s = self::n($d, 'size_mm')) !== null) $out[] = self::result('size', 'Stone size', $s, $s <= 5 ? 'High chance of spontaneous passage' : ($s <= 10 ? 'Consider MET / intervention' : 'Intervention likely'), $s > 10 ? 'warn' : 'normal', 'mm');
        }
        return $out;
    }
}
