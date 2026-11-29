<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Ear, Nose & Throat. ENT examination, pure-tone audiogram (WHO 2021 hearing loss grades on 4-frequency PTA),
 * tympanometry (Jerger types), nasal endoscopy (polyp grade), ENT procedures.
 */
class Ent extends SpecialtyModule
{
    public function key(): string { return 'ent'; }
    public function name(): string { return 'Ear, Nose & Throat (ENT)'; }
    public function specialties(): array { return ['Ear, Nose & Throat (ENT)']; }
    public function description(): string { return 'ENT examination, audiograms with charted thresholds, tympanometry, nasal endoscopy and ENT procedures.'; }

    public const FREQS = [250, 500, 1000, 2000, 4000, 8000];

    public function forms(): array
    {
        $audio = [F::date('test_date', 'Test date', ['required' => true, 'default' => 'today']),
            F::select('reason', 'Reason', ['diagnostic' => 'Diagnostic', 'screening' => 'Screening', 'occupational' => 'Occupational surveillance', 'pre_op' => 'Pre-operative', 'post_op' => 'Post-operative']),
            F::section('Air conduction thresholds (dB HL)', 'Right ear = red O, Left ear = blue X on the chart.')];
        foreach (self::FREQS as $hz) {
            $audio[] = F::integer("r_$hz", "Right $hz Hz", 'dB', -10, 120);
            $audio[] = F::integer("l_$hz", "Left $hz Hz", 'dB', -10, 120);
        }
        $audio[] = F::section('Bone conduction (optional)');
        foreach ([500, 1000, 2000, 4000] as $hz) {
            $audio[] = F::integer("rb_$hz", "Right BC $hz Hz", 'dB', -10, 80);
            $audio[] = F::integer("lb_$hz", "Left BC $hz Hz", 'dB', -10, 80);
        }
        $audio[] = F::section('Speech');
        $audio[] = F::integer('r_srt', 'Right SRT', 'dB', -10, 120);
        $audio[] = F::integer('l_srt', 'Left SRT', 'dB', -10, 120);
        $audio[] = F::textarea('interpretation', 'Interpretation');

        $ear = fn ($p, $n) => [
            F::select("{$p}_canal", "$n ear canal", ['normal' => 'Normal', 'wax' => 'Wax', 'otitis_externa' => 'Otitis externa', 'foreign_body' => 'Foreign body', 'exostoses' => 'Exostoses']),
            F::select("{$p}_tm", "$n tympanic membrane", ['normal' => 'Normal', 'retracted' => 'Retracted', 'effusion' => 'Effusion', 'bulging' => 'Bulging / red', 'perforation' => 'Perforation', 'cholesteatoma' => 'Cholesteatoma / attic retraction', 'grommet' => 'Grommet in situ', 'scarred' => 'Tympanosclerosis']),
        ];
        return [
            ['key' => 'ent_exam', 'title' => 'ENT examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('complaint', 'Presenting complaint', ['cols' => 3]),
                F::section('Ears'),
            ], $ear('r', 'Right'), $ear('l', 'Left'), [
                F::select('rinne_r', 'Rinne right', ['positive' => 'Positive (AC > BC)', 'negative' => 'Negative (BC > AC)']),
                F::select('rinne_l', 'Rinne left', ['positive' => 'Positive (AC > BC)', 'negative' => 'Negative (BC > AC)']),
                F::select('weber', 'Weber', ['central' => 'Central', 'right' => 'Lateralises right', 'left' => 'Lateralises left']),
                F::section('Nose & throat'),
                F::select('septum', 'Septum', ['midline' => 'Midline', 'deviated_r' => 'Deviated right', 'deviated_l' => 'Deviated left', 'perforated' => 'Perforated']),
                F::select('turbinates', 'Turbinates', ['normal' => 'Normal', 'hypertrophic' => 'Hypertrophic', 'pale_boggy' => 'Pale / boggy']),
                F::score('tonsils', 'Tonsil size (Brodsky)', [0 => 'Surgically removed', 1 => '< 25% of airway', 2 => '25–50%', 3 => '50–75%', 4 => '> 75%']),
                F::text('oral_cavity', 'Oral cavity / oropharynx', ['cols' => 2]),
                F::text('larynx', 'Larynx (indirect / flexible)', ['cols' => 2]),
                F::text('neck', 'Neck / lymph nodes / thyroid', ['cols' => 2]),
                F::select('facial_nerve', 'Facial nerve (House–Brackmann)', ['I' => 'I — Normal', 'II' => 'II — Mild', 'III' => 'III — Moderate', 'IV' => 'IV — Moderately severe', 'V' => 'V — Severe', 'VI' => 'VI — Total paralysis']),
            ], self::planFields())],
            ['key' => 'audiogram', 'title' => 'Pure-tone audiogram', 'date_field' => 'test_date', 'fields' => $audio],
            ['key' => 'tympanometry', 'title' => 'Tympanometry', 'date_field' => 'test_date', 'fields' => [
                F::date('test_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('r_type', 'Right type (Jerger)', ['A' => 'A — Normal', 'As' => 'As — Reduced compliance', 'Ad' => 'Ad — Hypercompliant', 'B' => 'B — Flat', 'C' => 'C — Negative pressure']),
                F::number('r_compliance', 'Right compliance', 'mL', 0, 5),
                F::integer('r_pressure', 'Right peak pressure', 'daPa', -600, 200),
                F::number('r_ecv', 'Right ear canal volume', 'mL', 0, 6),
                F::select('l_type', 'Left type (Jerger)', ['A' => 'A — Normal', 'As' => 'As — Reduced compliance', 'Ad' => 'Ad — Hypercompliant', 'B' => 'B — Flat', 'C' => 'C — Negative pressure']),
                F::number('l_compliance', 'Left compliance', 'mL', 0, 5),
                F::integer('l_pressure', 'Left peak pressure', 'daPa', -600, 200),
                F::number('l_ecv', 'Left ear canal volume', 'mL', 0, 6),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'nasendoscopy', 'title' => 'Nasal / flexible endoscopy', 'date_field' => 'scope_date', 'fields' => [
                F::date('scope_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('type', 'Endoscopy', ['rigid_nasal' => 'Rigid nasal', 'flexible_nl' => 'Flexible nasolaryngoscopy']),
                F::radio('decongested', 'Decongested / anaesthetised', ['yes' => 'Yes', 'no' => 'No']),
                F::score('polyps_r', 'Polyps right (Meltzer)', [0 => 'None', 1 => 'Middle meatus only', 2 => 'Beyond middle meatus', 3 => 'Large, not obstructing', 4 => 'Total obstruction']),
                F::score('polyps_l', 'Polyps left (Meltzer)', [0 => 'None', 1 => 'Middle meatus only', 2 => 'Beyond middle meatus', 3 => 'Large, not obstructing', 4 => 'Total obstruction']),
                F::select('discharge', 'Discharge', ['none' => 'None', 'clear' => 'Clear', 'mucopurulent' => 'Mucopurulent']),
                F::text('nasopharynx', 'Nasopharynx', ['cols' => 2]),
                F::text('larynx', 'Larynx / vocal cords', ['cols' => 2]),
                F::textarea('findings', 'Findings', ['required' => true]),
            ]],
            ['key' => 'ent_procedure', 'title' => 'ENT procedure', 'date_field' => 'procedure_date', 'fields' => [
                F::date('procedure_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('procedure', 'Procedure', ['microsuction' => 'Microsuction', 'cautery' => 'Nasal cautery (epistaxis)', 'packing' => 'Nasal packing', 'fb_removal' => 'Foreign body removal', 'grommets' => 'Grommet insertion', 'tonsillectomy' => 'Tonsillectomy', 'adenoidectomy' => 'Adenoidectomy', 'septoplasty' => 'Septoplasty', 'fess' => 'FESS', 'fna' => 'Neck FNA', 'other' => 'Other'], ['required' => true]),
                F::side('side'),
                F::select('anaesthesia', 'Anaesthesia', ['none' => 'None', 'topical' => 'Topical', 'local' => 'Local', 'general' => 'General']),
                F::textarea('findings', 'Findings / details'),
                F::textarea('complications', 'Complications'),
                F::textarea('aftercare', 'Aftercare'),
            ]],
        ];
    }

    public function charts(): array
    {
        $freqs = [];
        foreach (self::FREQS as $hz) $freqs[$hz] = ['r' => "r_$hz", 'l' => "l_$hz"];
        return [
            ['key' => 'audiogram', 'title' => 'Audiogram (air conduction) — latest & previous', 'form' => 'audiogram', 'x_type' => 'audiogram', 'frequencies' => $freqs, 'series' => [],
             'note' => 'Bands: WHO 2021 hearing loss grades. Dashed lines are earlier tests.'],
            ['key' => 'pta', 'title' => 'Pure-tone average (0.5–4 kHz)', 'form' => 'audiogram', 'reverse_y' => true, 'unit' => 'dB HL', 'series' => [['computed' => 'r_pta', 'label' => 'Right'], ['computed' => 'l_pta', 'label' => 'Left']]],
        ];
    }

    /** WHO 2021 grades of hearing loss by better/each-ear PTA. */
    public static function whoGrade(float $pta): array
    {
        return self::band($pta, [[20, 'Normal', 'normal'], [35, 'Mild', 'normal'], [50, 'Moderate', 'warn'], [65, 'Moderately severe', 'warn'], [80, 'Severe', 'alert'], [95, 'Profound', 'alert'], [null, 'Complete / total', 'alert']]);
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'audiogram') {
            $ptas = [];
            foreach (['r' => 'Right', 'l' => 'Left'] as $e => $n) {
                $pta = self::sum($d, ["{$e}_500", "{$e}_1000", "{$e}_2000", "{$e}_4000"]);
                if ($pta === null) continue;
                $pta /= 4; $ptas[$e] = $pta;
                [$i, $l] = self::whoGrade($pta);
                $out[] = self::result("{$e}_pta", "$n PTA", round($pta, 1), $i, $l, 'dB HL');
                $gaps = [];
                foreach ([500, 1000, 2000, 4000] as $hz) {
                    $ac = self::n($d, "{$e}_$hz"); $bc = self::n($d, "{$e}b_$hz");
                    if ($ac !== null && $bc !== null) $gaps[] = $ac - $bc;
                }
                if ($gaps && array_sum($gaps) / count($gaps) >= 15) $out[] = self::result("{$e}_abg", "$n air-bone gap", round(array_sum($gaps) / count($gaps)), 'Conductive component', 'warn', 'dB');
            }
            if (count($ptas) === 2 && abs($ptas['r'] - $ptas['l']) >= 15) $out[] = self::result('asym', 'Asymmetry', round(abs($ptas['r'] - $ptas['l'])), 'Asymmetric loss — consider MRI IAMs', 'alert', 'dB');
            foreach (['r' => 'Right', 'l' => 'Left'] as $e => $n) {
                $h = self::n($d, "{$e}_4000"); $m = self::n($d, "{$e}_2000"); $hi = self::n($d, "{$e}_8000");
                if ($h !== null && $m !== null && $hi !== null && $h - $m >= 15 && $h - $hi >= 10) $out[] = self::result("{$e}_notch", "$n 4 kHz notch", 'Present', 'Consistent with noise exposure', 'warn');
            }
        }
        if ($formKey === 'tympanometry') {
            foreach (['r' => 'Right', 'l' => 'Left'] as $e => $n) {
                $t = $d["{$e}_type"] ?? null;
                if (!$t) continue;
                $ecv = self::n($d, "{$e}_ecv");
                $msg = ['A' => ['Normal middle ear', 'normal'], 'As' => ['Stiff system (e.g. otosclerosis)', 'warn'], 'Ad' => ['Ossicular discontinuity / flaccid TM', 'warn'], 'C' => ['Eustachian tube dysfunction', 'warn'],
                        'B' => $ecv !== null && $ecv > 2.0 ? ['Flat with large volume — perforation / patent grommet', 'warn'] : ['Flat — middle ear effusion likely', 'warn']][$t];
                $out[] = self::result("{$e}_tymp", "$n type $t", $t, $msg[0], $msg[1]);
            }
        }
        if ($formKey === 'ent_exam') {
            if (in_array('cholesteatoma', [$d['r_tm'] ?? null, $d['l_tm'] ?? null], true)) $out[] = self::result('chole', 'Possible cholesteatoma', 'Yes', 'Refer for otology / imaging', 'alert');
            if (in_array($d['facial_nerve'] ?? null, ['III', 'IV', 'V', 'VI'], true)) $out[] = self::result('facial', 'Facial weakness', 'HB ' . $d['facial_nerve'], null, 'warn');
        }
        if ($formKey === 'nasendoscopy') {
            $t = self::sum($d, ['polyps_r', 'polyps_l'], true);
            if ($t !== null) $out[] = self::result('polyp_score', 'Total polyp score', (int) $t . '/8', null, $t >= 5 ? 'warn' : 'normal');
        }
        return $out;
    }
}
