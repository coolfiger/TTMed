<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Gastroenterology. Endoscopy report (Boston Bowel Preparation Scale, withdrawal time, polyps with Paris class,
 * LA oesophagitis grade, Forrest classification), liver assessment (Child–Pugh, MELD), IBD activity
 * (Harvey–Bradshaw Index for Crohn's, partial Mayo for UC).
 */
class Gastroenterology extends SpecialtyModule
{
    public function key(): string { return 'gastroenterology'; }
    public function name(): string { return 'Gastroenterology'; }
    public function specialties(): array { return ['Gastroenterology']; }
    public function description(): string { return 'Endoscopy reports with bowel-prep and polyp detail, Child–Pugh & MELD liver scoring, and IBD activity indices.'; }

    public function forms(): array
    {
        $bbps = [0 => 'Unprepared, mucosa not seen', 1 => 'Portions not seen', 2 => 'Minor residue, mucosa seen well', 3 => 'Entire mucosa seen well'];
        return [
            ['key' => 'endoscopy', 'title' => 'Endoscopy report', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('procedure', 'Procedure', ['ogd' => 'Gastroscopy (OGD)', 'colonoscopy' => 'Colonoscopy', 'flexi' => 'Flexible sigmoidoscopy', 'ercp' => 'ERCP', 'eus' => 'EUS', 'peg' => 'PEG insertion'], ['required' => true]),
                F::text('indication', 'Indication', ['cols' => 2]),
                F::select('sedation', 'Sedation', ['none' => 'None / throat spray', 'conscious' => 'Conscious sedation', 'propofol' => 'Propofol', 'ga' => 'General anaesthesia']),
                F::radio('consent', 'Consent', ['written' => 'Written', 'verbal' => 'Verbal']),
                F::section('Colonoscopy quality', 'Boston Bowel Preparation Scale per segment.'),
                F::select('extent', 'Extent reached', ['caecum' => 'Caecum (appendix orifice / ICV)', 'ti' => 'Terminal ileum', 'ascending' => 'Ascending colon', 'transverse' => 'Transverse colon', 'descending' => 'Descending colon', 'sigmoid' => 'Sigmoid', 'rectum' => 'Rectum'], ['show_if' => ['procedure' => ['colonoscopy', 'flexi']]]),
                F::score('bbps_right', 'BBPS right colon', $bbps, ['show_if' => ['procedure' => ['colonoscopy']]]),
                F::score('bbps_transverse', 'BBPS transverse', $bbps, ['show_if' => ['procedure' => ['colonoscopy']]]),
                F::score('bbps_left', 'BBPS left colon', $bbps, ['show_if' => ['procedure' => ['colonoscopy', 'flexi']]]),
                F::integer('withdrawal_min', 'Withdrawal time', 'min', 0, 120, ['show_if' => ['procedure' => ['colonoscopy']]]),
                F::section('Upper GI'),
                F::select('la_grade', 'Oesophagitis (LA grade)', ['none' => 'None', 'A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D'], ['show_if' => ['procedure' => ['ogd']]]),
                F::radio('barretts', "Barrett's oesophagus", ['no' => 'No', 'yes' => 'Yes'], ['show_if' => ['procedure' => ['ogd']]]),
                F::text('prague', 'Prague C/M', ['show_if' => ['barretts' => ['yes']]]),
                F::select('varices', 'Varices', ['none' => 'None', 'small' => 'Small', 'large' => 'Large', 'red_signs' => 'With red signs'], ['show_if' => ['procedure' => ['ogd']]]),
                F::select('forrest', 'Ulcer (Forrest)', ['none' => 'No ulcer', 'Ia' => 'Ia Spurting', 'Ib' => 'Ib Oozing', 'IIa' => 'IIa Visible vessel', 'IIb' => 'IIb Adherent clot', 'IIc' => 'IIc Pigmented spot', 'III' => 'III Clean base'], ['show_if' => ['procedure' => ['ogd']]]),
                F::radio('h_pylori', 'H. pylori test (CLO)', ['pos' => 'Positive', 'neg' => 'Negative', 'nd' => 'Not done'], ['show_if' => ['procedure' => ['ogd']]]),
                F::section('Findings'),
                F::repeater('polyps', 'Polyps', [
                    F::text('location', 'Location'),
                    F::integer('size_mm', 'Size', 'mm', 1, 100),
                    F::select('paris', 'Paris class', ['0-Ip' => '0-Ip Pedunculated', '0-Isp' => '0-Isp Subpedunculated', '0-Is' => '0-Is Sessile', '0-IIa' => '0-IIa Slightly elevated', '0-IIb' => '0-IIb Flat', '0-IIc' => '0-IIc Depressed']),
                    F::select('removal', 'Removal', ['cold_snare' => 'Cold snare', 'hot_snare' => 'Hot snare', 'emr' => 'EMR', 'biopsy_forceps' => 'Forceps', 'not_removed' => 'Not removed']),
                    F::radio('retrieved', 'Retrieved', ['yes' => 'Yes', 'no' => 'No']),
                ]),
                F::textarea('findings', 'Other findings', ['required' => true]),
                F::text('biopsies', 'Biopsies taken', ['cols' => 2]),
                F::textarea('complications', 'Complications'),
                F::textarea('recommendation', 'Recommendation / surveillance'),
            ]],
            ['key' => 'liver', 'title' => 'Liver assessment (Child–Pugh / MELD)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('aetiology', 'Aetiology', ['cols' => 2]),
                F::number('bilirubin', 'Bilirubin', 'µmol/L', 1, 1000, ['required' => true]),
                F::number('albumin', 'Albumin', 'g/L', 5, 60),
                F::number('inr', 'INR', null, 0.5, 15, ['required' => true]),
                F::number('creatinine', 'Creatinine', 'µmol/L', 10, 2000, ['required' => true]),
                F::number('sodium', 'Sodium', 'mmol/L', 100, 170),
                F::radio('dialysis', 'Dialysis ≥ 2× in past week', ['no' => 'No', 'yes' => 'Yes']),
                F::score('ascites', 'Ascites', [1 => 'None', 2 => 'Mild / controlled', 3 => 'Moderate–severe / refractory']),
                F::score('encephalopathy', 'Encephalopathy', [1 => 'None', 2 => 'Grade 1–2', 3 => 'Grade 3–4']),
                F::number('fibroscan', 'Transient elastography', 'kPa', 1, 75),
                F::number('afp', 'AFP', 'kU/L', 0, 100000),
                F::date('last_hcc_us', 'Last HCC surveillance ultrasound'),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'crohns', 'title' => "Crohn's activity (Harvey–Bradshaw)", 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('wellbeing', 'General wellbeing (yesterday)', [0 => 'Very well', 1 => 'Slightly below par', 2 => 'Poor', 3 => 'Very poor', 4 => 'Terrible']),
                F::score('pain', 'Abdominal pain', [0 => 'None', 1 => 'Mild', 2 => 'Moderate', 3 => 'Severe']),
                F::integer('liquid_stools', 'Liquid / soft stools yesterday', null, 0, 50),
                F::score('mass', 'Abdominal mass', [0 => 'None', 1 => 'Dubious', 2 => 'Definite', 3 => 'Definite & tender']),
                F::checks('complications', 'Complications (1 each)', ['arthralgia' => 'Arthralgia', 'uveitis' => 'Uveitis', 'erythema_nodosum' => 'Erythema nodosum', 'aphthous' => 'Aphthous ulcers', 'pyoderma' => 'Pyoderma gangrenosum', 'fissure' => 'Anal fissure', 'fistula' => 'New fistula', 'abscess' => 'Abscess']),
                F::integer('calprotectin', 'Faecal calprotectin', 'µg/g', 0, 10000),
                F::number('crp', 'CRP', 'mg/L', 0, 500),
                F::text('therapy', 'Current therapy', ['cols' => 2]),
            ]],
            ['key' => 'uc', 'title' => 'Ulcerative colitis activity (partial Mayo)', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::score('stool_freq', 'Stool frequency', [0 => 'Normal', 1 => '1–2 more than normal', 2 => '3–4 more than normal', 3 => '≥ 5 more than normal'], ['cols' => 2]),
                F::score('bleeding', 'Rectal bleeding', [0 => 'None', 1 => 'Streaks < half the time', 2 => 'Obvious most of the time', 3 => 'Blood alone passed'], ['cols' => 2]),
                F::score('pga', 'Physician global assessment', [0 => 'Normal', 1 => 'Mild', 2 => 'Moderate', 3 => 'Severe'], ['cols' => 2]),
                F::score('endoscopy', 'Endoscopic subscore (if scoped)', [0 => 'Normal / inactive', 1 => 'Mild (erythema, decreased vascular pattern)', 2 => 'Moderate (marked erythema, erosions)', 3 => 'Severe (spontaneous bleeding, ulceration)'], ['cols' => 2]),
                F::integer('calprotectin', 'Faecal calprotectin', 'µg/g', 0, 10000),
                F::text('therapy', 'Current therapy', ['cols' => 2]),
            ]],
        ];
    }

    public function charts(): array
    {
        return [
            ['key' => 'meld', 'title' => 'MELD & Child–Pugh', 'form' => 'liver', 'series' => [['computed' => 'meld', 'label' => 'MELD'], ['computed' => 'child_pugh_score', 'label' => 'Child–Pugh points']]],
            ['key' => 'hbi', 'title' => 'Harvey–Bradshaw Index', 'form' => 'crohns', 'y_min' => 0, 'series' => [['computed' => 'hbi', 'label' => 'HBI']], 'bands' => [['from' => 0, 'to' => 4.5, 'label' => 'Remission', 'color' => 'rgba(34,197,94,0.07)']]],
            ['key' => 'mayo', 'title' => 'Partial Mayo score', 'form' => 'uc', 'y_min' => 0, 'y_max' => 9, 'series' => [['computed' => 'partial_mayo', 'label' => 'Partial Mayo']]],
            ['key' => 'calpro', 'title' => 'Faecal calprotectin', 'form' => 'crohns', 'unit' => 'µg/g', 'series' => [['field' => 'calprotectin', 'label' => 'Calprotectin']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'endoscopy') {
            $b = self::sum($d, ['bbps_right', 'bbps_transverse', 'bbps_left']);
            if ($b !== null) {
                $adequate = $b >= 6 && min($d['bbps_right'], $d['bbps_transverse'], $d['bbps_left']) >= 2;
                $out[] = self::result('bbps', 'Boston Bowel Prep Score', (int) $b . '/9', $adequate ? 'Adequate' : 'Inadequate — consider repeat', $adequate ? 'normal' : 'warn');
            }
            if (($w = self::n($d, 'withdrawal_min')) !== null && $w < 6) $out[] = self::result('withdrawal', 'Withdrawal time', (int) $w, 'Below 6-minute quality standard', 'warn', 'min');
            if (($d['procedure'] ?? null) === 'colonoscopy' && isset($d['extent']) && !in_array($d['extent'], ['caecum', 'ti'], true)) $out[] = self::result('incomplete', 'Incomplete colonoscopy', $d['extent'], 'Consider CT colonography / repeat', 'warn');
            $polyps = $d['polyps'] ?? [];
            if ($polyps) {
                $big = collect($polyps)->filter(fn ($p) => ($p['size_mm'] ?? 0) >= 10)->count();
                $out[] = self::result('polyps', 'Polyps', count($polyps), $big ? "$big ≥ 10 mm" : null, $big || count($polyps) >= 5 ? 'warn' : 'normal');
            }
            if (in_array($d['forrest'] ?? null, ['Ia', 'Ib', 'IIa', 'IIb'], true)) $out[] = self::result('forrest', 'High-risk ulcer stigmata', 'Forrest ' . $d['forrest'], 'Endoscopic therapy + PPI infusion', 'alert');
            if (in_array($d['varices'] ?? null, ['large', 'red_signs'], true)) $out[] = self::result('varices', 'High-risk varices', 'Yes', 'Band ligation / NSBB', 'alert');
            if (in_array($d['la_grade'] ?? null, ['C', 'D'], true)) $out[] = self::result('la', 'Severe oesophagitis', 'LA ' . $d['la_grade'], 'Repeat OGD after PPI to exclude Barrett\'s', 'warn');
        }
        if ($formKey === 'liver') {
            $bili = self::n($d, 'bilirubin'); $alb = self::n($d, 'albumin'); $inr = self::n($d, 'inr'); $cr = self::n($d, 'creatinine');
            if ($bili !== null && $alb !== null && $inr !== null && isset($d['ascites'], $d['encephalopathy'])) {
                $pts = ($bili < 34 ? 1 : ($bili <= 50 ? 2 : 3)) + ($alb > 35 ? 1 : ($alb >= 28 ? 2 : 3)) + ($inr < 1.7 ? 1 : ($inr <= 2.3 ? 2 : 3)) + (int) $d['ascites'] + (int) $d['encephalopathy'];
                $cls = $pts <= 6 ? 'A' : ($pts <= 9 ? 'B' : 'C');
                $out[] = self::result('child_pugh', 'Child–Pugh', "Class $cls ($pts)", ['A' => 'Well-compensated', 'B' => 'Significant functional compromise', 'C' => 'Decompensated'][$cls], ['A' => 'normal', 'B' => 'warn', 'C' => 'alert'][$cls]);
                $out[] = ['key' => 'child_pugh_score', 'label' => 'Child–Pugh points', 'value' => $pts, 'hidden' => true, 'level' => 'normal'];
            }
            if ($bili !== null && $inr !== null && $cr !== null) {
                // MELD (UNOS, pre-2016): 3.78 ln(bili mg/dL) + 11.2 ln(INR) + 9.57 ln(creat mg/dL) + 6.43; values < 1 set to 1; creat capped at 4 (or 4 if dialysed)
                $bMg = max($bili / 17.1, 1); $i = max($inr, 1);
                $cMg = ($d['dialysis'] ?? 'no') === 'yes' ? 4.0 : min(max($cr / 88.4, 1), 4);
                $meld = (int) round(3.78 * log($bMg) + 11.2 * log($i) + 9.57 * log($cMg) + 6.43);
                $out[] = self::result('meld', 'MELD', $meld, $meld >= 15 ? 'Consider transplant assessment' : null, $meld >= 20 ? 'alert' : ($meld >= 15 ? 'warn' : 'normal'));
                if (($na = self::n($d, 'sodium')) !== null && $meld > 11) {
                    $na = min(max($na, 125), 137);
                    $meldNa = (int) round($meld + 1.32 * (137 - $na) - 0.033 * $meld * (137 - $na));
                    $out[] = self::result('meld_na', 'MELD-Na', $meldNa, null, $meldNa >= 20 ? 'alert' : ($meldNa >= 15 ? 'warn' : 'normal'));
                }
            }
            if (($k = self::n($d, 'fibroscan')) !== null) {
                [$i, $l] = self::band($k, [[8, 'No significant fibrosis likely', 'normal'], [12.5, 'Significant fibrosis possible', 'warn'], [null, 'Cirrhosis likely (≥ 12.5 kPa)', 'alert']]);
                $out[] = self::result('fibroscan', 'Elastography', $k, $i, $l, 'kPa');
            }
        }
        if ($formKey === 'crohns' && isset($d['wellbeing'], $d['pain'], $d['mass']) && isset($d['liquid_stools'])) {
            $hbi = (int) $d['wellbeing'] + (int) $d['pain'] + (int) $d['liquid_stools'] + (int) $d['mass'] + count($d['complications'] ?? []);
            [$i, $l] = self::band($hbi, [[5, 'Remission', 'normal'], [8, 'Mild', 'warn'], [17, 'Moderate', 'alert'], [null, 'Severe', 'alert']]);
            $out[] = self::result('hbi', 'Harvey–Bradshaw Index', $hbi, $i, $l);
        }
        if ($formKey === 'uc' && ($t = self::sum($d, ['stool_freq', 'bleeding', 'pga'])) !== null) {
            $remission = $t <= 2 && max($d['stool_freq'], $d['bleeding'], $d['pga']) <= 1;
            [$i, $l] = $remission ? ['Remission', 'normal'] : self::band($t, [[5, 'Mild', 'warn'], [7, 'Moderate', 'alert'], [null, 'Severe', 'alert']]);
            $out[] = self::result('partial_mayo', 'Partial Mayo', (int) $t . '/9', $i, $l);
            if (isset($d['endoscopy'])) $out[] = self::result('full_mayo', 'Full Mayo', (int) ($t + $d['endoscopy']) . '/12');
        }
        return $out;
    }
}
