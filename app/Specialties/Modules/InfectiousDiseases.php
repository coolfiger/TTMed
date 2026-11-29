<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Infectious Diseases. HIV care visit (CD4, viral load, ART, WHO clinical stage, OI prophylaxis),
 * TB treatment card (WHO regimen phases, sputum conversion, weight), viral hepatitis B/C,
 * culture-directed antimicrobial review (stewardship).
 */
class InfectiousDiseases extends SpecialtyModule
{
    public function key(): string { return 'infectious_diseases'; }
    public function name(): string { return 'Infectious Diseases'; }
    public function specialties(): array { return ['Infectious Diseases']; }
    public function description(): string { return 'HIV care with CD4 & viral load trends, TB treatment card, hepatitis B/C and antimicrobial stewardship reviews.'; }

    public function forms(): array
    {
        return [
            ['key' => 'hiv', 'title' => 'HIV care visit', 'date_field' => 'visit_date', 'fields' => [
                F::date('visit_date', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('cd4', 'CD4 count', 'cells/µL', 0, 3000),
                F::integer('viral_load', 'Viral load', 'copies/mL', 0, 100000000, ['help' => 'Enter 0 if undetectable.']),
                F::score('who_stage', 'WHO clinical stage', [1 => 'Stage 1', 2 => 'Stage 2', 3 => 'Stage 3', 4 => 'Stage 4']),
                F::text('art', 'ART regimen', ['cols' => 2]),
                F::date('art_start', 'ART start date'),
                F::select('adherence', 'Adherence', ['good' => '≥ 95%', 'fair' => '85–94%', 'poor' => '< 85%']),
                F::checks('prophylaxis', 'Prophylaxis', ['ctx' => 'Co-trimoxazole', 'tpt' => 'TB preventive therapy', 'fluconazole' => 'Fluconazole']),
                F::select('tb_screen', 'TB symptom screen', ['negative' => 'Negative', 'positive' => 'Positive — investigate']),
                F::number('weight_kg', 'Weight', 'kg', 2, 300),
                F::number('creatinine', 'Creatinine', 'µmol/L', 10, 2000),
                F::text('side_effects', 'Side effects', ['cols' => 2]),
                F::radio('partner_testing', 'Partner notification / testing offered', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'tb', 'title' => 'TB treatment card', 'date_field' => 'visit_date', 'fields' => [
                F::date('visit_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('site', 'Site', ['pulmonary' => 'Pulmonary', 'extrapulmonary' => 'Extrapulmonary', 'both' => 'Both']),
                F::select('category', 'Patient category', ['new' => 'New', 'relapse' => 'Relapse', 'failure' => 'Treatment after failure', 'ltfu' => 'Treatment after loss to follow-up']),
                F::select('resistance', 'Drug susceptibility', ['ds' => 'Drug-susceptible', 'hr' => 'INH-resistant', 'rr' => 'Rifampicin-resistant / MDR', 'unknown' => 'Unknown']),
                F::date('start_date', 'Treatment start date', ['default' => 'last:tb.start_date']),
                F::select('phase', 'Phase', ['intensive' => 'Intensive (2HRZE)', 'continuation' => 'Continuation (4HR)', 'mdr' => 'MDR regimen']),
                F::select('sputum', 'Sputum smear / culture this visit', ['positive' => 'Positive', 'negative' => 'Negative', 'not_done' => 'Not done']),
                F::number('weight_kg', 'Weight', 'kg', 2, 300),
                F::select('dot', 'Directly observed therapy', ['daily' => 'Daily DOT', 'vot' => 'Video-observed', 'self' => 'Self-administered']),
                F::integer('missed_doses', 'Missed doses since last visit', null, 0, 100),
                F::text('adverse_effects', 'Adverse effects (hepatotoxicity, visual, neuropathy)', ['cols' => 2]),
                F::radio('hiv_tested', 'HIV status known', ['pos' => 'Positive', 'neg' => 'Negative', 'unknown' => 'Unknown']),
                F::checks('contacts', 'Contact tracing', ['household' => 'Household contacts screened', 'children' => 'Children < 5 on preventive therapy']),
                F::select('outcome', 'Outcome', ['on_treatment' => 'On treatment', 'cured' => 'Cured', 'completed' => 'Treatment completed', 'failed' => 'Treatment failed', 'died' => 'Died', 'ltfu' => 'Lost to follow-up']),
            ]],
            ['key' => 'hepatitis', 'title' => 'Viral hepatitis review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('virus', 'Virus', ['hbv' => 'Hepatitis B', 'hcv' => 'Hepatitis C', 'coinfection' => 'HBV + HCV', 'hdv' => 'Hepatitis D']),
                F::select('hbeag', 'HBeAg', ['pos' => 'Positive', 'neg' => 'Negative'], ['show_if' => ['virus' => ['hbv', 'coinfection', 'hdv']]]),
                F::integer('hbv_dna', 'HBV DNA', 'IU/mL', 0, 1000000000, ['show_if' => ['virus' => ['hbv', 'coinfection', 'hdv']]]),
                F::integer('hcv_rna', 'HCV RNA', 'IU/mL', 0, 100000000, ['show_if' => ['virus' => ['hcv', 'coinfection']]]),
                F::text('genotype', 'Genotype'),
                F::integer('alt', 'ALT', 'U/L', 0, 5000),
                F::number('fibroscan', 'Elastography', 'kPa', 1, 75),
                F::text('treatment', 'Treatment', ['cols' => 2]),
                F::radio('svr12', 'SVR12 achieved (HCV)', ['yes' => 'Yes', 'no' => 'No', 'pending' => 'Pending'], ['show_if' => ['virus' => ['hcv', 'coinfection']]]),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'antimicrobial', 'title' => 'Culture & antimicrobial review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('specimen', 'Specimen', ['blood' => 'Blood culture', 'urine' => 'Urine', 'sputum' => 'Sputum', 'wound' => 'Wound swab', 'csf' => 'CSF', 'stool' => 'Stool', 'other' => 'Other']),
                F::text('organism', 'Organism', ['cols' => 2]),
                F::text('sensitivities', 'Susceptibilities', ['cols' => 4]),
                F::checks('resistance_flags', 'Resistance flags', ['mrsa' => 'MRSA', 'esbl' => 'ESBL', 'cre' => 'Carbapenemase (CRE)', 'vre' => 'VRE']),
                F::text('current_antimicrobial', 'Current antimicrobial', ['cols' => 2]),
                F::integer('day_of_therapy', 'Day of therapy', null, 0, 365),
                F::select('decision', 'Decision', ['continue' => 'Continue', 'narrow' => 'De-escalate / narrow', 'iv_to_oral' => 'IV to oral switch', 'stop' => 'Stop', 'escalate' => 'Escalate', 'opat' => 'OPAT']),
                F::radio('isolation', 'Isolation / infection control precautions', ['yes' => 'Yes', 'no' => 'No']),
                F::textarea('notes', 'Notes'),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'cd4', 'title' => 'CD4 count', 'form' => 'hiv', 'unit' => 'cells/µL', 'series' => [['field' => 'cd4', 'label' => 'CD4']], 'bands' => [['from' => 0, 'to' => 200, 'label' => '< 200 (OI risk)', 'color' => 'rgba(220,38,38,0.06)']]],
            ['key' => 'vl', 'title' => 'HIV viral load (log₁₀)', 'form' => 'hiv', 'unit' => 'log₁₀ copies/mL', 'series' => [['computed' => 'log_vl', 'label' => 'log₁₀ VL']], 'bands' => [['from' => 0, 'to' => 3, 'label' => 'Suppressed (< 1000)', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'tb_weight', 'title' => 'Weight on TB treatment', 'form' => 'tb', 'unit' => 'kg', 'series' => [['field' => 'weight_kg', 'label' => 'Weight']]],
            ['key' => 'alt', 'title' => 'ALT (hepatitis)', 'form' => 'hepatitis', 'unit' => 'U/L', 'series' => [['field' => 'alt', 'label' => 'ALT']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'hiv') {
            if (($vl = self::n($d, 'viral_load')) !== null) {
                $out[] = ['key' => 'log_vl', 'label' => 'log VL', 'value' => $vl > 0 ? round(log10($vl), 2) : 0, 'hidden' => true, 'level' => 'normal'];
                [$i, $l] = $vl < 50 ? ['Undetectable / suppressed (< 50)', 'normal'] : ($vl < 1000 ? ['Low-level viraemia', 'warn'] : ['Unsuppressed (≥ 1000) — adherence support, repeat in 3 months', 'alert']);
                $out[] = self::result('vl', 'Viral load', (int) $vl, $i, $l, 'copies/mL');
            }
            if (($c = self::n($d, 'cd4')) !== null) {
                [$i, $l] = self::band($c, [[100, 'Advanced disease (< 100) — CrAg screen', 'alert'], [200, 'Advanced HIV disease (< 200) — OI prophylaxis', 'alert'], [350, 'Moderate immunosuppression', 'warn'], [null, 'Not severely immunosuppressed', 'normal']]);
                $out[] = self::result('cd4', 'CD4', (int) $c, $i, $l, 'cells/µL');
            }
            if (($d['tb_screen'] ?? null) === 'positive') $out[] = self::result('tb', 'TB screen positive', 'Yes', 'Sputum Xpert / CXR', 'alert');
            if (($d['adherence'] ?? null) === 'poor') $out[] = self::result('adherence', 'Poor adherence', 'Yes', 'Enhanced adherence counselling', 'warn');
        }
        if ($formKey === 'tb') {
            if (!empty($d['start_date']) && !empty($d['visit_date'])) {
                $months = round(\Carbon\Carbon::parse($d['start_date'])->diffInDays(\Carbon\Carbon::parse($d['visit_date'])) / 30.44, 1);
                $out[] = self::result('months', 'Months on treatment', $months);
                if (($d['sputum'] ?? null) === 'positive' && $months >= 2 && ($d['phase'] ?? null) !== 'mdr') $out[] = self::result('conversion', 'No sputum conversion', 'Positive at ≥ 2 months', 'Check adherence & drug susceptibility', 'alert');
            }
            if (in_array($d['resistance'] ?? null, ['rr'], true)) $out[] = self::result('mdr', 'Rifampicin-resistant TB', 'Yes', 'MDR-TB regimen & specialist care', 'alert');
            if ((self::n($d, 'missed_doses') ?? 0) >= 3) $out[] = self::result('missed', 'Missed doses', (int) $d['missed_doses'], 'Adherence intervention', 'warn');
            if (($d['hiv_tested'] ?? null) === 'unknown') $out[] = self::result('hiv', 'HIV status unknown', 'Yes', 'Offer HIV test', 'warn');
        }
        if ($formKey === 'hepatitis') {
            if (($k = self::n($d, 'fibroscan')) !== null && $k >= 12.5) $out[] = self::result('cirrhosis', 'Elastography', $k, 'Cirrhosis likely — HCC surveillance', 'alert', 'kPa');
            if (($dna = self::n($d, 'hbv_dna')) !== null && $dna > 2000 && (self::n($d, 'alt') ?? 0) > 40) $out[] = self::result('hbv_treat', 'HBV DNA > 2000 with raised ALT', 'Yes', 'Treatment criteria likely met', 'warn');
            if (($r = self::n($d, 'hcv_rna')) !== null && $r > 0) $out[] = self::result('hcv', 'HCV viraemic', 'Yes', 'Offer DAA therapy', 'warn');
        }
        if ($formKey === 'antimicrobial' && array_intersect($d['resistance_flags'] ?? [], ['cre', 'vre', 'mrsa', 'esbl'])) {
            $out[] = self::result('mdro', 'Multidrug-resistant organism', implode(', ', array_map('strtoupper', $d['resistance_flags'])), 'Contact precautions; alert infection control', 'alert');
        }
        return $out;
    }
}
