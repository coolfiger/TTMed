<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Neurology. Neurological examination (MRC power 0–5, GCS), NIH Stroke Scale (NINDS), modified Rankin Scale,
 * epilepsy review with ILAE 2017 seizure types, headache review.
 */
class Neurology extends SpecialtyModule
{
    public function key(): string { return 'neurology'; }
    public function name(): string { return 'Neurology'; }
    public function specialties(): array { return ['Neurology']; }
    public function description(): string { return 'Neurological examination, NIH Stroke Scale, modified Rankin, epilepsy and headache reviews.'; }

    private static function mrc(): array
    {
        return [5 => 'Normal', 4 => 'Against resistance', 3 => 'Against gravity', 2 => 'Gravity eliminated', 1 => 'Flicker', 0 => 'None'];
    }

    public function forms(): array
    {
        $limbs = [];
        foreach (['rue' => 'Right arm', 'lue' => 'Left arm', 'rle' => 'Right leg', 'lle' => 'Left leg'] as $k => $l) {
            $limbs[] = F::score("power_$k", "$l power (MRC)", self::mrc());
        }
        return [
            ['key' => 'neuro_exam', 'title' => 'Neurological examination', 'date_field' => 'exam_date', 'fields' => array_merge([
                F::date('exam_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('presenting', 'Presenting complaint', ['cols' => 4]),
                F::section('Conscious level'),
            ], self::gcsFields(), [
                F::section('Cranial nerves'),
                F::select('pupils', 'Pupils', ['perl' => 'Equal & reactive', 'anisocoria' => 'Anisocoria', 'rapd' => 'RAPD', 'fixed' => 'Fixed / dilated']),
                F::select('visual_fields', 'Visual fields', ['full' => 'Full', 'hemianopia' => 'Hemianopia', 'quadrantanopia' => 'Quadrantanopia', 'other' => 'Other defect']),
                F::select('facial', 'Facial nerve', ['normal' => 'Normal', 'umn' => 'UMN weakness (forehead spared)', 'lmn' => 'LMN weakness']),
                F::text('cn_other', 'Other cranial nerve findings', ['cols' => 2]),
                F::section('Motor'),
            ], $limbs, [
                F::select('tone', 'Tone', ['normal' => 'Normal', 'increased' => 'Increased (spasticity)', 'rigid' => 'Rigidity', 'reduced' => 'Reduced']),
                F::select('reflexes', 'Reflexes', ['normal' => 'Normal', 'brisk' => 'Brisk', 'reduced' => 'Reduced', 'absent' => 'Absent', 'asymmetric' => 'Asymmetric']),
                F::select('plantar_r', 'Right plantar', ['flexor' => 'Flexor', 'extensor' => 'Extensor', 'equivocal' => 'Equivocal']),
                F::select('plantar_l', 'Left plantar', ['flexor' => 'Flexor', 'extensor' => 'Extensor', 'equivocal' => 'Equivocal']),
                F::section('Sensory, coordination & gait'),
                F::text('sensory', 'Sensation', ['cols' => 2]),
                F::select('coordination', 'Coordination', ['normal' => 'Normal', 'ataxia_r' => 'Right ataxia', 'ataxia_l' => 'Left ataxia', 'truncal' => 'Truncal ataxia']),
                F::select('gait', 'Gait', ['normal' => 'Normal', 'hemiplegic' => 'Hemiplegic', 'parkinsonian' => 'Parkinsonian', 'ataxic' => 'Ataxic', 'steppage' => 'Steppage', 'antalgic' => 'Antalgic', 'unable' => 'Unable to walk']),
                F::select('speech', 'Speech', ['normal' => 'Normal', 'dysarthria' => 'Dysarthria', 'expressive' => 'Expressive dysphasia', 'receptive' => 'Receptive dysphasia', 'global' => 'Global dysphasia']),
            ], self::planFields())],
            ['key' => 'nihss', 'title' => 'NIH Stroke Scale', 'date_field' => 'assessed_on', 'fields' => [
                F::date('assessed_on', 'Date', ['required' => true, 'default' => 'today']),
                F::time('assessed_time', 'Time'),
                F::select('timepoint', 'Time point', ['baseline' => 'Baseline', 'post_lysis' => 'Post-thrombolysis', '24h' => '24 hours', 'discharge' => 'Discharge', 'follow_up' => 'Follow-up']),
                F::score('n1a', '1a Level of consciousness', [0 => 'Alert', 1 => 'Not alert, rousable by minor stimulation', 2 => 'Requires repeated stimulation', 3 => 'Unresponsive / reflex only'], ['cols' => 2]),
                F::score('n1b', '1b LOC questions (month, age)', [0 => 'Both correct', 1 => 'One correct', 2 => 'Neither correct'], ['cols' => 2]),
                F::score('n1c', '1c LOC commands (eyes, grip)', [0 => 'Both correct', 1 => 'One correct', 2 => 'Neither correct'], ['cols' => 2]),
                F::score('n2', '2 Best gaze', [0 => 'Normal', 1 => 'Partial gaze palsy', 2 => 'Forced deviation'], ['cols' => 2]),
                F::score('n3', '3 Visual fields', [0 => 'No loss', 1 => 'Partial hemianopia', 2 => 'Complete hemianopia', 3 => 'Bilateral hemianopia'], ['cols' => 2]),
                F::score('n4', '4 Facial palsy', [0 => 'Normal', 1 => 'Minor', 2 => 'Partial', 3 => 'Complete'], ['cols' => 2]),
                F::score('n5a', '5a Motor — left arm', self::nihMotor(true), ['cols' => 2]),
                F::score('n5b', '5b Motor — right arm', self::nihMotor(true), ['cols' => 2]),
                F::score('n6a', '6a Motor — left leg', self::nihMotor(false), ['cols' => 2]),
                F::score('n6b', '6b Motor — right leg', self::nihMotor(false), ['cols' => 2]),
                F::score('n7', '7 Limb ataxia', [0 => 'Absent', 1 => 'One limb', 2 => 'Two limbs'], ['cols' => 2]),
                F::score('n8', '8 Sensory', [0 => 'Normal', 1 => 'Mild–moderate loss', 2 => 'Severe / total loss'], ['cols' => 2]),
                F::score('n9', '9 Best language', [0 => 'No aphasia', 1 => 'Mild–moderate aphasia', 2 => 'Severe aphasia', 3 => 'Mute / global aphasia'], ['cols' => 2]),
                F::score('n10', '10 Dysarthria', [0 => 'Normal', 1 => 'Mild–moderate', 2 => 'Severe / anarthric'], ['cols' => 2]),
                F::score('n11', '11 Extinction / inattention', [0 => 'None', 1 => 'One modality', 2 => 'Profound / >1 modality'], ['cols' => 2]),
                F::text('untestable', 'Items untestable (UN) & reason', ['cols' => 4]),
            ]],
            ['key' => 'mrs', 'title' => 'Modified Rankin Scale', 'date_field' => 'assessed_on', 'fields' => [
                F::date('assessed_on', 'Date', ['required' => true, 'default' => 'today']),
                F::score('mrs', 'mRS', [0 => 'No symptoms', 1 => 'No significant disability', 2 => 'Slight disability', 3 => 'Moderate disability; walks unassisted', 4 => 'Moderately severe; unable to walk unassisted', 5 => 'Severe; bedridden, constant care', 6 => 'Dead'], ['cols' => 4, 'required' => true]),
            ]],
            ['key' => 'epilepsy', 'title' => 'Epilepsy review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::checks('seizure_types', 'Seizure types (ILAE 2017)', ['focal_aware' => 'Focal aware', 'focal_impaired' => 'Focal impaired awareness', 'focal_bilateral' => 'Focal to bilateral tonic-clonic', 'gtc' => 'Generalised tonic-clonic', 'absence' => 'Absence', 'myoclonic' => 'Myoclonic', 'atonic' => 'Atonic', 'unknown' => 'Unknown onset']),
                F::integer('seizures_since_last', 'Seizures since last review', null, 0, 10000),
                F::integer('months_since_last', 'Months since last review', null, 0, 120),
                F::date('last_seizure', 'Date of last seizure'),
                F::checks('triggers', 'Triggers', ['sleep' => 'Sleep deprivation', 'missed_meds' => 'Missed medication', 'alcohol' => 'Alcohol', 'illness' => 'Illness / fever', 'stress' => 'Stress', 'menses' => 'Menstruation', 'photic' => 'Photic']),
                F::text('asm', 'Anti-seizure medication(s) & doses', ['cols' => 2]),
                F::select('adherence', 'Adherence', ['good' => 'Good', 'partial' => 'Partial', 'poor' => 'Poor']),
                F::text('side_effects', 'Side effects', ['cols' => 2]),
                F::radio('rescue_plan', 'Rescue medication plan in place', ['yes' => 'Yes', 'no' => 'No']),
                F::checks('counselling', 'Counselling', ['driving' => 'Driving regulations', 'sudep' => 'SUDEP', 'safety' => 'Water / heights safety', 'pregnancy' => 'Contraception & pregnancy (valproate)']),
                F::textarea('plan', 'Plan'),
            ]],
            ['key' => 'headache', 'title' => 'Headache review', 'date_field' => 'review_on', 'fields' => [
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::select('diagnosis', 'Headache type (ICHD-3)', ['migraine_wo' => 'Migraine without aura', 'migraine_w' => 'Migraine with aura', 'chronic_migraine' => 'Chronic migraine', 'tth' => 'Tension-type', 'cluster' => 'Cluster', 'moh' => 'Medication-overuse headache', 'secondary' => 'Secondary headache', 'other' => 'Other']),
                F::integer('headache_days', 'Headache days / month', null, 0, 31),
                F::integer('migraine_days', 'Migraine days / month', null, 0, 31),
                F::integer('acute_med_days', 'Acute medication days / month', null, 0, 31),
                F::integer('severity', 'Typical severity (0–10)', null, 0, 10),
                F::checks('red_flags', 'Red flags', ['thunderclap' => 'Thunderclap onset', 'new_over_50' => 'New headache > 50 years', 'neuro_deficit' => 'Focal neurological deficit', 'papilloedema' => 'Papilloedema', 'fever_meningism' => 'Fever / meningism', 'positional' => 'Positional / Valsalva', 'cancer_immuno' => 'Cancer / immunosuppression', 'jaw_claudication' => 'Jaw claudication / scalp tenderness']),
                F::text('preventive', 'Preventive treatment', ['cols' => 2]),
                F::textarea('plan', 'Plan'),
            ]],
        ];
    }

    private static function nihMotor(bool $arm): array
    {
        return [0 => 'No drift', 1 => 'Drift', 2 => 'Some effort against gravity', 3 => 'No effort against gravity', 4 => 'No movement'];
    }

    public function charts(): array
    {
        return [
            ['key' => 'nihss', 'title' => 'NIHSS', 'form' => 'nihss', 'y_min' => 0, 'y_max' => 42, 'series' => [['computed' => 'nihss', 'label' => 'NIHSS']]],
            ['key' => 'mrs', 'title' => 'Modified Rankin Scale', 'form' => 'mrs', 'y_min' => 0, 'y_max' => 6, 'series' => [['field' => 'mrs', 'label' => 'mRS']]],
            ['key' => 'seizures', 'title' => 'Seizure frequency (per month)', 'form' => 'epilepsy', 'series' => [['computed' => 'seizures_per_month', 'label' => 'Seizures / month']]],
            ['key' => 'headache', 'title' => 'Headache burden', 'form' => 'headache', 'y_min' => 0, 'y_max' => 31, 'unit' => 'days/month', 'series' => [['field' => 'headache_days', 'label' => 'Headache days'], ['field' => 'migraine_days', 'label' => 'Migraine days'], ['field' => 'acute_med_days', 'label' => 'Acute medication days']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'neuro_exam') {
            if ($g = self::gcsResult($d)) $out[] = $g;
            $weak = [];
            foreach (['rue' => 'R arm', 'lue' => 'L arm', 'rle' => 'R leg', 'lle' => 'L leg'] as $k => $l) {
                if (($p = self::n($d, "power_$k")) !== null && $p < 5) $weak[] = "$l $p/5";
            }
            if ($weak) $out[] = self::result('weakness', 'Weakness', implode(', ', $weak), null, 'warn');
            if (in_array('extensor', [$d['plantar_r'] ?? null, $d['plantar_l'] ?? null], true)) $out[] = self::result('babinski', 'Extensor plantar', 'Present', 'Upper motor neuron sign', 'warn');
            if (in_array($d['pupils'] ?? null, ['fixed'], true)) $out[] = self::result('pupils', 'Fixed pupil', 'Yes', 'Emergency', 'alert');
        }
        if ($formKey === 'nihss') {
            $keys = ['n1a', 'n1b', 'n1c', 'n2', 'n3', 'n4', 'n5a', 'n5b', 'n6a', 'n6b', 'n7', 'n8', 'n9', 'n10', 'n11'];
            $t = self::sum($d, $keys, true);
            if ($t !== null) {
                $done = count(array_filter($keys, fn ($k) => isset($d[$k])));
                [$i, $l] = self::band($t, [[1, 'No stroke symptoms', 'normal'], [5, 'Minor stroke', 'warn'], [16, 'Moderate stroke', 'alert'], [21, 'Moderate–severe stroke', 'alert'], [null, 'Severe stroke', 'alert']]);
                $out[] = self::result('nihss', 'NIHSS', (int) $t, $i . ($done < 15 ? " ($done/15 items scored)" : ''), $l);
            }
        }
        if ($formKey === 'mrs' && ($m = self::n($d, 'mrs')) !== null) {
            $out[] = self::result('mrs', 'mRS', (int) $m, $m <= 2 ? 'Functionally independent' : 'Dependent', $m <= 2 ? 'normal' : 'warn');
        }
        if ($formKey === 'epilepsy') {
            $n = self::n($d, 'seizures_since_last'); $mo = self::n($d, 'months_since_last');
            if ($n !== null && $mo) $out[] = self::result('seizures_per_month', 'Seizures per month', round($n / $mo, 1), $n == 0 ? 'Seizure-free since last review' : null, $n > 0 ? 'warn' : 'normal');
            if (($d['adherence'] ?? null) === 'poor') $out[] = self::result('adherence', 'Poor adherence', 'Yes', null, 'warn');
        }
        if ($formKey === 'headache') {
            if (!empty($d['red_flags'])) $out[] = self::result('red_flags', 'Red flags', count($d['red_flags']), 'Consider urgent investigation', 'alert');
            if (($a = self::n($d, 'acute_med_days')) !== null && $a >= 10) $out[] = self::result('moh_risk', 'Acute medication days', (int) $a, 'Risk of medication-overuse headache (≥ 10–15 days)', 'warn');
            if (($h = self::n($d, 'headache_days')) !== null && $h >= 15) $out[] = self::result('chronic', 'Headache days', (int) $h, 'Chronic (≥ 15 days/month)', 'warn');
        }
        return $out;
    }
}
