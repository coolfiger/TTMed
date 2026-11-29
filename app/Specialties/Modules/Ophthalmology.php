<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Ophthalmology. Eye examination per eye (VA Snellen → logMAR, IOP, pupils/RAPD, anterior & posterior segment,
 * cup-to-disc ratio), refraction, diabetic retinopathy grading (International Clinical DR scale, AAO 2003),
 * glaucoma review (IOP, CDR, visual field MD, RNFL).
 */
class Ophthalmology extends SpecialtyModule
{
    public function key(): string { return 'ophthalmology'; }
    public function name(): string { return 'Ophthalmology'; }
    public function specialties(): array { return ['Ophthalmology']; }
    public function description(): string { return 'Eye examination per eye (VA, IOP, slit lamp, fundus), refraction, diabetic retinopathy grading and glaucoma monitoring.'; }

    private const VA = ['6/3', '6/4', '6/5', '6/6', '6/7.5', '6/9', '6/12', '6/18', '6/24', '6/36', '6/60', '3/60', '1/60', 'CF', 'HM', 'PL', 'NPL'];

    private static function eye(string $p, string $name): array
    {
        return [
            F::section($name),
            F::select("{$p}_va_unaided", 'VA unaided', self::VA),
            F::select("{$p}_va_pinhole", 'VA pinhole', self::VA),
            F::select("{$p}_va_best", 'Best-corrected VA', self::VA),
            F::integer("{$p}_iop", 'IOP', 'mmHg', 0, 80),
            F::text("{$p}_lids", 'Lids / adnexa'),
            F::text("{$p}_conj", 'Conjunctiva / sclera'),
            F::text("{$p}_cornea", 'Cornea'),
            F::select("{$p}_ac", 'Anterior chamber', ['deep_quiet' => 'Deep & quiet', 'shallow' => 'Shallow', 'cells' => 'Cells / flare', 'hyphaema' => 'Hyphaema', 'hypopyon' => 'Hypopyon']),
            F::select("{$p}_lens", 'Lens', ['clear' => 'Clear', 'early_cataract' => 'Early cataract', 'moderate_cataract' => 'Moderate cataract', 'dense_cataract' => 'Dense cataract', 'pciol' => 'Pseudophakic (PCIOL)', 'aphakic' => 'Aphakic']),
            F::number("{$p}_cdr", 'Cup-to-disc ratio', null, 0, 1, ['step' => 0.05]),
            F::text("{$p}_disc", 'Optic disc'),
            F::text("{$p}_macula", 'Macula'),
            F::text("{$p}_periphery", 'Vessels / periphery'),
        ];
    }

    public function forms(): array
    {
        $refEye = function (string $p, string $n) {
            return [
                F::section($n),
                F::number("{$p}_sph", 'Sphere', 'D', -30, 30, ['step' => 0.25]),
                F::number("{$p}_cyl", 'Cylinder', 'D', -10, 10, ['step' => 0.25]),
                F::integer("{$p}_axis", 'Axis', '°', 0, 180),
                F::number("{$p}_add", 'Near add', 'D', 0, 4, ['step' => 0.25]),
                F::select("{$p}_va", 'VA with correction', self::VA),
            ];
        };
        $drEye = function (string $p, string $n) {
            return [
                F::section($n),
                F::score("{$p}_dr", 'Retinopathy', [0 => 'No apparent DR', 1 => 'Mild NPDR', 2 => 'Moderate NPDR', 3 => 'Severe NPDR', 4 => 'Proliferative DR']),
                F::select("{$p}_dme", 'Diabetic macular oedema', ['none' => 'Absent', 'non_central' => 'Present — not centre-involving', 'central' => 'Present — centre-involving']),
                F::radio("{$p}_treated", 'Previous laser / anti-VEGF', ['yes' => 'Yes', 'no' => 'No']),
            ];
        };
        $glEye = function (string $p, string $n) {
            return [
                F::section($n),
                F::integer("{$p}_iop", 'IOP', 'mmHg', 0, 80),
                F::integer("{$p}_target", 'Target IOP', 'mmHg', 5, 40),
                F::number("{$p}_cdr", 'Cup-to-disc ratio', null, 0, 1, ['step' => 0.05]),
                F::number("{$p}_md", 'Visual field MD', 'dB', -35, 5),
                F::integer("{$p}_rnfl", 'OCT RNFL (average)', 'µm', 20, 150),
                F::integer("{$p}_cct", 'Central corneal thickness', 'µm', 350, 750),
            ];
        };
        return [
            ['key' => 'eye_exam', 'title' => 'Eye examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('complaint', 'Presenting complaint', ['cols' => 3]),
                F::select('iop_method', 'IOP method', ['gat' => 'Goldmann applanation', 'nct' => 'Non-contact', 'icare' => 'Rebound (iCare)', 'tonopen' => 'Tono-Pen']),
                F::select('pupils', 'Pupils', ['normal' => 'PERRLA', 'rapd_r' => 'RAPD right', 'rapd_l' => 'RAPD left', 'other' => 'Other']),
                F::select('motility', 'Ocular motility', ['full' => 'Full', 'restricted' => 'Restricted', 'strabismus' => 'Strabismus']),
                F::radio('dilated', 'Dilated fundoscopy', ['yes' => 'Yes', 'no' => 'No']),
            ], self::eye('od', 'Right eye (OD)'), self::eye('os', 'Left eye (OS)'), self::planFields())],
            ['key' => 'refraction', 'title' => 'Refraction', 'date_field' => 'ref_date', 'fields' => array_merge([
                F::date('ref_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('method', 'Method', ['subjective' => 'Subjective', 'auto' => 'Autorefraction', 'cyclo' => 'Cycloplegic', 'retinoscopy' => 'Retinoscopy']),
            ], $refEye('od', 'Right eye (OD)'), $refEye('os', 'Left eye (OS)'), [
                F::integer('pd', 'Pupillary distance', 'mm', 40, 80),
                F::select('rx_type', 'Prescription', ['distance' => 'Distance', 'near' => 'Reading', 'bifocal' => 'Bifocal', 'varifocal' => 'Varifocal', 'contact' => 'Contact lenses', 'none' => 'No prescription needed']),
            ])],
            ['key' => 'dr_grading', 'title' => 'Diabetic retinopathy grading', 'description' => 'International Clinical Diabetic Retinopathy & DME severity scales.', 'date_field' => 'grade_date', 'fields' => array_merge([
                F::date('grade_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('method', 'Method', ['fundoscopy' => 'Dilated fundoscopy', 'photo' => 'Retinal photography', 'oct' => 'OCT + photography']),
            ], $drEye('od', 'Right eye'), $drEye('os', 'Left eye'), [
                F::textarea('plan', 'Plan / next screening'),
            ])],
            ['key' => 'glaucoma', 'title' => 'Glaucoma review', 'date_field' => 'review_on', 'fields' => array_merge([
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('diagnosis', 'Diagnosis', ['poag' => 'Primary open-angle glaucoma', 'ntg' => 'Normal-tension glaucoma', 'pacg' => 'Primary angle-closure glaucoma', 'ohtn' => 'Ocular hypertension', 'suspect' => 'Glaucoma suspect', 'secondary' => 'Secondary glaucoma']),
                F::select('gonioscopy', 'Gonioscopy', ['open' => 'Open angles', 'narrow' => 'Narrow', 'closed' => 'Closed', 'nd' => 'Not done']),
            ], $glEye('od', 'Right eye'), $glEye('os', 'Left eye'), [
                F::text('drops', 'Current drops', ['cols' => 2]),
                F::select('adherence', 'Adherence', ['good' => 'Good', 'partial' => 'Partial', 'poor' => 'Poor']),
                F::select('progression', 'Progression', ['stable' => 'Stable', 'suspected' => 'Suspected', 'confirmed' => 'Confirmed']),
                F::textarea('plan', 'Plan'),
            ])],
        ];
    }

    public function charts(): array
    {
        $iop = ['bands' => [['from' => 21, 'to' => 80, 'label' => '> 21 mmHg', 'color' => 'rgba(220,38,38,0.06)']], 'unit' => 'mmHg'];
        return [
            ['key' => 'iop', 'title' => 'Intraocular pressure (exam)', 'form' => 'eye_exam', 'series' => [['field' => 'od_iop', 'label' => 'OD (right)'], ['field' => 'os_iop', 'label' => 'OS (left)']]] + $iop,
            ['key' => 'iop_gl', 'title' => 'Intraocular pressure (glaucoma clinic)', 'form' => 'glaucoma', 'series' => [['field' => 'od_iop', 'label' => 'OD'], ['field' => 'os_iop', 'label' => 'OS']]] + $iop,
            ['key' => 'va', 'title' => 'Best-corrected VA (logMAR — lower is better)', 'form' => 'eye_exam', 'reverse_y' => true, 'series' => [['computed' => 'od_logmar', 'label' => 'OD'], ['computed' => 'os_logmar', 'label' => 'OS']]],
            ['key' => 'md', 'title' => 'Visual field mean deviation', 'form' => 'glaucoma', 'unit' => 'dB', 'series' => [['field' => 'od_md', 'label' => 'OD'], ['field' => 'os_md', 'label' => 'OS']]],
            ['key' => 'cdr', 'title' => 'Cup-to-disc ratio', 'form' => 'glaucoma', 'y_min' => 0, 'y_max' => 1, 'series' => [['field' => 'od_cdr', 'label' => 'OD'], ['field' => 'os_cdr', 'label' => 'OS']]],
            ['key' => 'rnfl', 'title' => 'RNFL thickness', 'form' => 'glaucoma', 'unit' => 'µm', 'series' => [['field' => 'od_rnfl', 'label' => 'OD'], ['field' => 'os_rnfl', 'label' => 'OS']]],
        ];
    }

    /** Snellen (metric) → logMAR. CF/HM/PL use common conventions (2.0 / 2.3 / 2.7 / 3.0). */
    public static function logmar(?string $va): ?float
    {
        if (!$va) return null;
        $special = ['CF' => 2.0, 'HM' => 2.3, 'PL' => 2.7, 'NPL' => 3.0];
        if (isset($special[$va])) return $special[$va];
        if (preg_match('#^(\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$#', $va, $m)) return round(log10((float) $m[2] / (float) $m[1]), 2);
        return null;
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        $eyes = ['od' => 'Right', 'os' => 'Left'];
        if ($formKey === 'eye_exam') {
            foreach ($eyes as $p => $n) {
                $va = $d["{$p}_va_best"] ?? $d["{$p}_va_pinhole"] ?? $d["{$p}_va_unaided"] ?? null;
                if (($lm = self::logmar($va)) !== null) {
                    $lvl = $lm >= 1.0 ? 'alert' : ($lm > 0.3 ? 'warn' : 'normal');
                    $out[] = self::result("{$p}_logmar", "$n VA (logMAR)", $lm, $va . ($lm >= 1.0 ? ' — severe impairment / blindness range' : ($lm > 0.3 ? ' — below driving standard (6/12)' : '')), $lvl);
                }
                if (($iop = self::n($d, "{$p}_iop")) !== null && $iop > 21) $out[] = self::result("{$p}_iop", "$n IOP", (int) $iop, $iop >= 30 ? 'Markedly raised' : 'Raised (> 21)', $iop >= 30 ? 'alert' : 'warn', 'mmHg');
                if (($c = self::n($d, "{$p}_cdr")) !== null && $c >= 0.7) $out[] = self::result("{$p}_cdr", "$n CDR", $c, 'Suspicious for glaucoma', 'warn');
                if (in_array($d["{$p}_ac"] ?? null, ['hypopyon', 'hyphaema'], true)) $out[] = self::result("{$p}_ac", "$n anterior chamber", $d["{$p}_ac"], 'Urgent', 'alert');
            }
            if (($c1 = self::n($d, 'od_cdr')) !== null && ($c2 = self::n($d, 'os_cdr')) !== null && abs($c1 - $c2) >= 0.2) $out[] = self::result('cdr_asym', 'CDR asymmetry', abs($c1 - $c2), '≥ 0.2 — suspicious', 'warn');
        }
        if ($formKey === 'refraction') {
            foreach ($eyes as $p => $n) {
                if (($s = self::n($d, "{$p}_sph")) !== null) {
                    $se = $s + (self::n($d, "{$p}_cyl") ?? 0) / 2;
                    $out[] = self::result("{$p}_se", "$n spherical equivalent", round($se, 2), $se <= -6 ? 'High myopia' : ($se <= -0.5 ? 'Myopia' : ($se >= 0.5 ? 'Hyperopia' : 'Emmetropia')), $se <= -6 ? 'warn' : 'normal', 'D');
                }
            }
        }
        if ($formKey === 'dr_grading') {
            foreach ($eyes as $p => $n) {
                $g = self::n($d, "{$p}_dr");
                $dme = $d["{$p}_dme"] ?? null;
                if ($g === null && !$dme) continue;
                $label = ['No apparent DR', 'Mild NPDR', 'Moderate NPDR', 'Severe NPDR', 'Proliferative DR'][(int) ($g ?? 0)];
                $refer = $g >= 3 || $dme === 'central' ? ['Refer urgently to retina service', 'alert'] : ($g == 2 || $dme === 'non_central' ? ['Refer / review in 3–6 months', 'warn'] : ['Annual screening', 'normal']);
                $out[] = self::result("{$p}_dr", "$n eye", $label . ($dme && $dme !== 'none' ? ' + DME' : ''), $refer[0], $refer[1]);
            }
        }
        if ($formKey === 'glaucoma') {
            foreach ($eyes as $p => $n) {
                $iop = self::n($d, "{$p}_iop"); $t = self::n($d, "{$p}_target");
                if ($iop !== null && $t !== null && $iop > $t) $out[] = self::result("{$p}_above_target", "$n IOP above target", (int) $iop . ' > ' . (int) $t, 'Escalate treatment', 'warn', 'mmHg');
                if (($md = self::n($d, "{$p}_md")) !== null) {
                    // Hodapp–Parrish–Anderson severity by MD
                    [$i, $l] = self::band(-$md, [[6.01, 'Early field loss', 'normal'], [12.01, 'Moderate field loss', 'warn'], [null, 'Advanced field loss', 'alert']]);
                    $out[] = self::result("{$p}_md", "$n field MD", $md, $i, $l, 'dB');
                }
            }
            if (($d['progression'] ?? null) === 'confirmed') $out[] = self::result('progression', 'Progression', 'Confirmed', 'Escalate treatment', 'alert');
        }
        return $out;
    }
}
