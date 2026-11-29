<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Psychiatry. Psychiatric assessment with Mental State Examination, Columbia Suicide Severity Rating Scale
 * (C-SSRS screener), PHQ-9 (Kroenke 2001), GAD-7 (Spitzer 2006), WHO AUDIT, antipsychotic / lithium monitoring.
 */
class Psychiatry extends SpecialtyModule
{
    public function key(): string { return 'psychiatry'; }
    public function name(): string { return 'Psychiatry'; }
    public function specialties(): array { return ['Psychiatry']; }
    public function description(): string { return 'Psychiatric assessment & mental state exam, suicide risk (C-SSRS), PHQ-9, GAD-7, AUDIT and physical health monitoring.'; }

    private static function freq(): array { return [0 => 'Not at all', 1 => 'Several days', 2 => 'More than half the days', 3 => 'Nearly every day']; }

    public function forms(): array
    {
        $phq = ['Little interest or pleasure in doing things', 'Feeling down, depressed, or hopeless', 'Trouble falling or staying asleep, or sleeping too much', 'Feeling tired or having little energy', 'Poor appetite or overeating', 'Feeling bad about yourself — or that you are a failure', 'Trouble concentrating on things', 'Moving or speaking slowly, or being fidgety or restless', 'Thoughts that you would be better off dead, or of hurting yourself'];
        $gad = ['Feeling nervous, anxious, or on edge', 'Not being able to stop or control worrying', 'Worrying too much about different things', 'Trouble relaxing', 'Being so restless that it is hard to sit still', 'Becoming easily annoyed or irritable', 'Feeling afraid, as if something awful might happen'];
        $phqFields = []; foreach ($phq as $i => $q) $phqFields[] = F::score('q' . ($i + 1), ($i + 1) . '. ' . $q, self::freq(), ['cols' => 2]);
        $gadFields = []; foreach ($gad as $i => $q) $gadFields[] = F::score('q' . ($i + 1), ($i + 1) . '. ' . $q, self::freq(), ['cols' => 2]);
        $auditQ = [
            ['How often do you have a drink containing alcohol?', [0 => 'Never', 1 => 'Monthly or less', 2 => '2–4 times a month', 3 => '2–3 times a week', 4 => '4+ times a week']],
            ['Standard drinks on a typical drinking day?', [0 => '1–2', 1 => '3–4', 2 => '5–6', 3 => '7–9', 4 => '10+']],
            ['How often 6 or more drinks on one occasion?', self::auditFreq()],
            ['Unable to stop drinking once started?', self::auditFreq()],
            ['Failed to do what was expected because of drinking?', self::auditFreq()],
            ['Needed a first drink in the morning?', self::auditFreq()],
            ['Feeling of guilt or remorse after drinking?', self::auditFreq()],
            ['Unable to remember the night before?', self::auditFreq()],
            ['Have you or someone else been injured because of your drinking?', [0 => 'No', 2 => 'Yes, but not in the last year', 4 => 'Yes, during the last year']],
            ['Has anyone been concerned about your drinking or suggested you cut down?', [0 => 'No', 2 => 'Yes, but not in the last year', 4 => 'Yes, during the last year']],
        ];
        $auditFields = []; foreach ($auditQ as $i => [$q, $o]) $auditFields[] = F::score('a' . ($i + 1), ($i + 1) . '. ' . $q, $o, ['cols' => 2]);

        return [
            ['key' => 'assessment', 'title' => 'Psychiatric assessment & MSE', 'date_field' => 'assess_date', 'fields' => [
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::select('setting', 'Setting', ['outpatient' => 'Outpatient', 'emergency' => 'Emergency', 'inpatient' => 'Inpatient', 'home' => 'Home', 'telehealth' => 'Telehealth']),
                F::textarea('presenting', 'Presenting complaint & history'),
                F::textarea('psych_history', 'Past psychiatric history'),
                F::textarea('substance', 'Substance use'),
                F::section('Mental state examination'),
                F::text('appearance', 'Appearance & behaviour', ['cols' => 2]),
                F::select('rapport', 'Rapport', ['good' => 'Good', 'guarded' => 'Guarded', 'hostile' => 'Hostile', 'poor' => 'Poor']),
                F::select('speech', 'Speech', ['normal' => 'Normal', 'pressured' => 'Pressured', 'slowed' => 'Slowed / poverty', 'loud' => 'Loud', 'mute' => 'Mute']),
                F::text('mood', 'Mood (subjective)'),
                F::select('affect', 'Affect', ['euthymic' => 'Euthymic', 'depressed' => 'Depressed', 'elevated' => 'Elevated', 'anxious' => 'Anxious', 'irritable' => 'Irritable', 'blunted' => 'Blunted', 'flat' => 'Flat', 'labile' => 'Labile', 'incongruent' => 'Incongruent']),
                F::select('thought_form', 'Thought form', ['normal' => 'Linear / goal-directed', 'circumstantial' => 'Circumstantial', 'tangential' => 'Tangential', 'flight' => 'Flight of ideas', 'loosening' => 'Loosening of associations', 'blocking' => 'Thought blocking']),
                F::checks('thought_content', 'Thought content', ['suicidal' => 'Suicidal ideation', 'homicidal' => 'Homicidal ideation', 'delusions' => 'Delusions', 'obsessions' => 'Obsessions', 'overvalued' => 'Overvalued ideas', 'preoccupation' => 'Preoccupations', 'none' => 'No abnormality']),
                F::checks('perception', 'Perception', ['auditory' => 'Auditory hallucinations', 'visual' => 'Visual hallucinations', 'other_halluc' => 'Other hallucinations', 'illusions' => 'Illusions', 'none' => 'No abnormality']),
                F::select('orientation', 'Cognition / orientation', ['oriented' => 'Oriented ×3', 'partial' => 'Partially oriented', 'disoriented' => 'Disoriented']),
                F::select('insight', 'Insight', ['good' => 'Good', 'partial' => 'Partial', 'poor' => 'Poor / absent']),
                F::select('judgement', 'Judgement', ['intact' => 'Intact', 'impaired' => 'Impaired']),
                F::section('Formulation'),
                F::text('diagnosis', 'Working diagnosis (ICD-10/11)', ['cols' => 2]),
                F::select('capacity', 'Capacity for treatment decisions', ['has' => 'Has capacity', 'lacks' => 'Lacks capacity', 'not_assessed' => 'Not assessed']),
                F::select('legal_status', 'Legal status', ['voluntary' => 'Voluntary', 'involuntary' => 'Involuntary (Mental Health Act)']),
                F::textarea('plan', 'Management plan'),
            ]],
            ['key' => 'cssrs', 'title' => 'Suicide risk screen (C-SSRS)', 'description' => 'Columbia Suicide Severity Rating Scale — screener, past month.', 'date_field' => 'screen_date', 'fields' => [
                F::date('screen_date', 'Date', ['required' => true, 'default' => 'today']),
                F::yesno('c1', '1. Wished you were dead or could go to sleep and not wake up?', ['cols' => 4]),
                F::yesno('c2', '2. Had any actual thoughts of killing yourself?', ['cols' => 4]),
                F::yesno('c3', '3. Thought about how you might do this?', ['cols' => 4, 'show_if' => ['c2' => ['yes']]]),
                F::yesno('c4', '4. Had these thoughts and some intention of acting on them?', ['cols' => 4, 'show_if' => ['c2' => ['yes']]]),
                F::yesno('c5', '5. Started to work out or worked out details? Intend to carry out this plan?', ['cols' => 4, 'show_if' => ['c2' => ['yes']]]),
                F::yesno('c6', '6. Ever done, started, or prepared to do anything to end your life?', ['cols' => 4]),
                F::radio('c6_recent', 'If yes — within the past 3 months?', ['yes' => 'Yes', 'no' => 'No'], ['show_if' => ['c6' => ['yes']]]),
                F::checks('protective', 'Protective factors', ['family' => 'Family / dependants', 'faith' => 'Religious / cultural beliefs', 'engaged' => 'Engaged with care', 'future' => 'Future plans', 'support' => 'Social support']),
                F::select('means_access', 'Access to lethal means', ['none' => 'None identified', 'restricted' => 'Restricted / removed', 'present' => 'Present']),
                F::textarea('safety_plan', 'Safety plan / action'),
            ]],
            ['key' => 'phq9', 'title' => 'PHQ-9 depression', 'description' => 'Over the last 2 weeks, how often have you been bothered by…', 'fields' => array_merge($phqFields, [
                F::select('difficulty', 'How difficult have these problems made things?', ['none' => 'Not difficult at all', 'somewhat' => 'Somewhat difficult', 'very' => 'Very difficult', 'extremely' => 'Extremely difficult'], ['cols' => 4]),
            ])],
            ['key' => 'gad7', 'title' => 'GAD-7 anxiety', 'description' => 'Over the last 2 weeks, how often have you been bothered by…', 'fields' => $gadFields],
            ['key' => 'audit', 'title' => 'AUDIT (alcohol)', 'description' => 'WHO Alcohol Use Disorders Identification Test.', 'fields' => $auditFields],
            ['key' => 'physical_monitoring', 'title' => 'Physical health & drug monitoring', 'description' => 'Antipsychotic metabolic monitoring and lithium levels.', 'date_field' => 'monitor_date', 'fields' => [
                F::date('monitor_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('medication', 'Psychotropic medication(s)', ['cols' => 2]),
                F::number('weight_kg', 'Weight', 'kg', 20, 300), F::number('height_cm', 'Height', 'cm', 100, 230), F::number('waist_cm', 'Waist', 'cm', 40, 250),
                F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280), F::integer('dbp', 'Diastolic BP', 'mmHg', 20, 180),
                F::number('fbg', 'Fasting glucose', 'mmol/L', 1, 40), F::number('hba1c', 'HbA1c', '%', 3, 20),
                F::number('tc', 'Total cholesterol', 'mmol/L', 1, 20), F::number('prolactin', 'Prolactin', 'mIU/L', 0, 20000),
                F::number('lithium', 'Lithium level (12 h post-dose)', 'mmol/L', 0, 5),
                F::number('tsh', 'TSH', 'mIU/L', 0, 100), F::number('egfr', 'eGFR', 'mL/min/1.73m²', 1, 200),
                F::integer('qtc', 'QTc', 'ms', 250, 700),
                F::number('clozapine_anc', 'Clozapine — ANC', '×10⁹/L', 0, 30),
                F::textarea('notes', 'Notes'),
            ]],
        ];
    }

    private static function auditFreq(): array { return [0 => 'Never', 1 => 'Less than monthly', 2 => 'Monthly', 3 => 'Weekly', 4 => 'Daily or almost daily']; }

    public function charts(): array
    {
        return [
            ['key' => 'phq9', 'title' => 'PHQ-9', 'form' => 'phq9', 'y_min' => 0, 'y_max' => 27, 'series' => [['computed' => 'phq9', 'label' => 'PHQ-9']], 'bands' => [['from' => 0, 'to' => 4.5, 'label' => 'Minimal', 'color' => 'rgba(34,197,94,0.07)'], ['from' => 19.5, 'to' => 27, 'label' => 'Severe', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'gad7', 'title' => 'GAD-7', 'form' => 'gad7', 'y_min' => 0, 'y_max' => 21, 'series' => [['computed' => 'gad7', 'label' => 'GAD-7']], 'bands' => [['from' => 0, 'to' => 4.5, 'label' => 'Minimal', 'color' => 'rgba(34,197,94,0.07)'], ['from' => 14.5, 'to' => 21, 'label' => 'Severe', 'color' => 'rgba(220,38,38,0.07)']]],
            ['key' => 'audit', 'title' => 'AUDIT', 'form' => 'audit', 'y_min' => 0, 'y_max' => 40, 'series' => [['computed' => 'audit', 'label' => 'AUDIT']]],
            ['key' => 'weight', 'title' => 'Weight (metabolic monitoring)', 'form' => 'physical_monitoring', 'unit' => 'kg', 'series' => [['field' => 'weight_kg', 'label' => 'Weight']]],
            ['key' => 'lithium', 'title' => 'Lithium level', 'form' => 'physical_monitoring', 'unit' => 'mmol/L', 'series' => [['field' => 'lithium', 'label' => 'Lithium']], 'bands' => [['from' => 0.4, 'to' => 1.0, 'label' => 'Usual range 0.4–1.0', 'color' => 'rgba(34,197,94,0.07)']]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        switch ($formKey) {
            case 'assessment':
                if (array_intersect($d['thought_content'] ?? [], ['suicidal', 'homicidal'])) $out[] = self::result('risk', 'Risk ideation present', 'Yes', 'Complete risk assessment', 'alert');
                break;
            case 'cssrs':
                $y = fn ($k) => ($d[$k] ?? null) === 'yes';
                if ($y('c4') || $y('c5') || ($y('c6') && ($d['c6_recent'] ?? null) === 'yes')) $out[] = self::result('cssrs', 'C-SSRS risk', 'High', 'Immediate safety measures / psychiatric evaluation', 'alert');
                elseif ($y('c3') || ($y('c6') && ($d['c6_recent'] ?? null) !== 'yes')) $out[] = self::result('cssrs', 'C-SSRS risk', 'Moderate', 'Mental health review & safety plan', 'warn');
                elseif ($y('c1') || $y('c2')) $out[] = self::result('cssrs', 'C-SSRS risk', 'Low', 'Behavioural health referral at discretion', 'warn');
                elseif (isset($d['c1']) && isset($d['c2'])) $out[] = self::result('cssrs', 'C-SSRS risk', 'No risk identified');
                if (($d['means_access'] ?? null) === 'present') $out[] = self::result('means', 'Access to lethal means', 'Present', 'Means restriction counselling', 'alert');
                break;
            case 'phq9':
                if (($t = self::sum($d, array_map(fn ($i) => "q$i", range(1, 9)))) !== null) {
                    [$i, $l] = self::band($t, [[5, 'Minimal', 'normal'], [10, 'Mild', 'normal'], [15, 'Moderate', 'warn'], [20, 'Moderately severe', 'alert'], [null, 'Severe', 'alert']]);
                    $out[] = self::result('phq9', 'PHQ-9', (int) $t, $i, $l);
                }
                if ((self::n($d, 'q9') ?? 0) > 0) $out[] = self::result('q9', 'Item 9 (self-harm thoughts)', (int) $d['q9'], 'Assess suicide risk today', 'alert');
                break;
            case 'gad7':
                if (($t = self::sum($d, array_map(fn ($i) => "q$i", range(1, 7)))) !== null) {
                    [$i, $l] = self::band($t, [[5, 'Minimal', 'normal'], [10, 'Mild', 'normal'], [15, 'Moderate', 'warn'], [null, 'Severe', 'alert']]);
                    $out[] = self::result('gad7', 'GAD-7', (int) $t, $i, $l);
                }
                break;
            case 'audit':
                if (($t = self::sum($d, array_map(fn ($i) => "a$i", range(1, 10)))) !== null) {
                    [$i, $l] = self::band($t, [[8, 'Zone I — low risk', 'normal'], [16, 'Zone II — hazardous: simple advice', 'warn'], [20, 'Zone III — harmful: counselling & monitoring', 'alert'], [null, 'Zone IV — possible dependence: specialist referral', 'alert']]);
                    $out[] = self::result('audit', 'AUDIT', (int) $t, $i, $l);
                }
                break;
            case 'physical_monitoring':
                if ($b = self::bmi($d)) $out[] = $b;
                if ($bp = self::bpResult($d)) $out[] = $bp;
                if (($li = self::n($d, 'lithium')) !== null) {
                    [$i, $l] = self::band($li, [[0.4, 'Subtherapeutic', 'warn'], [1.01, 'Within usual range', 'normal'], [1.5, 'High — review dose', 'alert'], [null, 'Toxic range — urgent', 'alert']]);
                    $out[] = self::result('lithium', 'Lithium', $li, $i, $l, 'mmol/L');
                }
                if (($q = self::n($d, 'qtc')) !== null && $q > 500) $out[] = self::result('qtc', 'QTc', (int) $q, '> 500 ms — review antipsychotic', 'alert', 'ms');
                if (($anc = self::n($d, 'clozapine_anc')) !== null && $anc < 1.5) $out[] = self::result('anc', 'Clozapine ANC', $anc, $anc < 1.0 ? 'Stop clozapine (red)' : 'Amber — increase monitoring', $anc < 1.0 ? 'alert' : 'warn');
                if (($g = self::n($d, 'fbg')) !== null && $g >= 7) $out[] = self::result('glucose', 'Fasting glucose', $g, 'Diabetic range', 'warn', 'mmol/L');
                break;
        }
        return $out;
    }
}
