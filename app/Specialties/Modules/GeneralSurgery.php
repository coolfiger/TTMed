<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * General Surgery. Surgical assessment, Alvarado score (1986), pre-operative checklist (WHO Surgical Safety
 * Checklist elements, ASA, Caprini-style VTE risk), operative note, post-operative / wound review
 * with Clavien–Dindo complication grade.
 */
class GeneralSurgery extends SpecialtyModule
{
    public function key(): string { return 'general_surgery'; }
    public function name(): string { return 'General Surgery'; }
    public function specialties(): array { return ['General Surgery']; }
    public function description(): string { return 'Surgical assessment, Alvarado score, pre-op safety checklist, operative notes and post-op wound reviews (Clavien–Dindo).'; }

    public static function opNoteFields(): array
    {
        return [
            F::date('op_date', 'Date', ['required' => true, 'default' => 'today']),
            F::text('procedure', 'Procedure', ['required' => true, 'cols' => 3]),
            F::select('urgency', 'Urgency (NCEPOD)', ['elective' => 'Elective', 'expedited' => 'Expedited', 'urgent' => 'Urgent', 'immediate' => 'Immediate']),
            F::text('surgeon', 'Surgeon'), F::text('assistant', 'Assistant'), F::text('anaesthetist', 'Anaesthetist'),
            F::select('anaesthesia', 'Anaesthesia', ['ga' => 'General', 'spinal' => 'Spinal', 'epidural' => 'Epidural', 'regional' => 'Regional block', 'local' => 'Local', 'sedation' => 'Sedation']),
            F::text('indication', 'Indication', ['cols' => 2]),
            F::text('incision', 'Incision / approach', ['cols' => 2]),
            F::textarea('findings', 'Findings', ['required' => true]),
            F::textarea('procedure_details', 'Procedure details'),
            F::integer('ebl_ml', 'Estimated blood loss', 'mL', 0, 20000),
            F::text('specimens', 'Specimens', ['cols' => 2]),
            F::text('drains', 'Drains'),
            F::text('closure', 'Closure'),
            F::select('wound_class', 'Wound class', ['clean' => 'I Clean', 'clean_contaminated' => 'II Clean-contaminated', 'contaminated' => 'III Contaminated', 'dirty' => 'IV Dirty / infected']),
            F::radio('counts_correct', 'Swab / instrument counts correct', ['yes' => 'Yes', 'no' => 'No']),
            F::textarea('complications', 'Intra-operative complications'),
            F::textarea('post_op', 'Post-operative instructions (VTE, antibiotics, diet, follow-up)'),
        ];
    }

    public function forms(): array
    {
        return [
            ['key' => 'surgical_assessment', 'title' => 'Surgical assessment', 'date_field' => 'assess_date', 'fields' => array_merge([
                F::date('assess_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('complaint', 'Presenting complaint', ['cols' => 3]),
            ], self::vitalFields(), [
                F::section('Abdominal examination'),
                F::select('abdomen', 'Abdomen', ['soft_nt' => 'Soft, non-tender', 'tender_localised' => 'Localised tenderness', 'guarding' => 'Guarding', 'peritonism' => 'Generalised peritonism', 'distended' => 'Distended']),
                F::select('tender_site', 'Site of tenderness', ['ruq' => 'RUQ', 'epigastric' => 'Epigastric', 'luq' => 'LUQ', 'rif' => 'RIF', 'suprapubic' => 'Suprapubic', 'lif' => 'LIF', 'periumbilical' => 'Periumbilical', 'diffuse' => 'Diffuse']),
                F::select('bowel_sounds', 'Bowel sounds', ['normal' => 'Normal', 'absent' => 'Absent', 'tinkling' => 'Tinkling / obstructive']),
                F::repeater('hernias', 'Hernias', [
                    F::select('type', 'Type', ['inguinal' => 'Inguinal', 'femoral' => 'Femoral', 'umbilical' => 'Umbilical', 'paraumbilical' => 'Paraumbilical', 'incisional' => 'Incisional', 'epigastric' => 'Epigastric']),
                    F::side('side'),
                    F::select('state', 'State', ['reducible' => 'Reducible', 'irreducible' => 'Irreducible', 'obstructed' => 'Obstructed', 'strangulated' => 'Strangulated']),
                ]),
                F::text('pr_exam', 'PR examination', ['cols' => 2]),
                F::text('breast_exam', 'Breast / lumps', ['cols' => 2]),
            ], self::planFields())],
            ['key' => 'alvarado', 'title' => 'Alvarado score (appendicitis)', 'fields' => [
                F::yesno('migration', 'Migration of pain to RIF (1)'), F::yesno('anorexia', 'Anorexia (1)'), F::yesno('nausea', 'Nausea / vomiting (1)'),
                F::yesno('rif_tender', 'RIF tenderness (2)'), F::yesno('rebound', 'Rebound tenderness (1)'), F::yesno('fever', 'Temperature ≥ 37.3 °C (1)'),
                F::yesno('leukocytosis', 'WBC > 10 ×10⁹/L (2)'), F::yesno('left_shift', 'Neutrophil left shift (1)'),
            ]],
            ['key' => 'pre_op', 'title' => 'Pre-operative checklist', 'date_field' => 'check_date', 'fields' => [
                F::date('check_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('procedure', 'Planned procedure', ['required' => true, 'cols' => 2]),
                F::side('side', 'Side / site'),
                F::radio('consent', 'Consent signed', ['yes' => 'Yes', 'no' => 'No'], ['required' => true]),
                F::radio('site_marked', 'Site marked', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A']),
                F::score('asa', 'ASA grade', [1 => 'I Healthy', 2 => 'II Mild systemic disease', 3 => 'III Severe systemic disease', 4 => 'IV Constant threat to life', 5 => 'V Moribund']),
                F::radio('fasting', 'Fasted (6 h food / 2 h clear fluids)', ['yes' => 'Yes', 'no' => 'No']),
                F::radio('allergies_checked', 'Allergies checked', ['yes' => 'Yes', 'no' => 'No']),
                F::select('vte_risk', 'VTE risk', ['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High']),
                F::checks('vte_plan', 'VTE prophylaxis', ['stockings' => 'Stockings', 'ipc' => 'Intermittent compression', 'lmwh' => 'LMWH', 'none' => 'None indicated']),
                F::radio('antibiotics', 'Prophylactic antibiotics planned', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A']),
                F::radio('group_save', 'Group & save / crossmatch', ['yes' => 'Done', 'no' => 'Not done', 'na' => 'Not required']),
                F::radio('anticoag_stopped', 'Anticoagulants / antiplatelets managed', ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A']),
                F::number('hb', 'Haemoglobin', 'g/dL', 2, 25), F::number('potassium', 'Potassium', 'mmol/L', 1, 10),
                F::textarea('notes', 'Notes'),
            ]],
            ['key' => 'op_note', 'title' => 'Operative note', 'date_field' => 'op_date', 'fields' => self::opNoteFields()],
            ['key' => 'post_op', 'title' => 'Post-operative / wound review', 'date_field' => 'review_on', 'fields' => array_merge([
                F::date('review_on', 'Date', ['required' => true, 'default' => 'today']),
                F::integer('post_op_day', 'Post-operative day', null, 0, 365),
            ], self::vitalFields(), [
                F::integer('pain', 'Pain score (0–10)', null, 0, 10),
                F::select('wound', 'Wound', ['clean_dry' => 'Clean & dry', 'erythema' => 'Erythema', 'discharge' => 'Discharge', 'collection' => 'Collection', 'dehiscence' => 'Dehiscence']),
                F::text('drain_output', 'Drain output'),
                F::select('diet', 'Diet', ['nbm' => 'Nil by mouth', 'fluids' => 'Fluids', 'light' => 'Light diet', 'normal' => 'Normal']),
                F::radio('bowels', 'Bowels opened / flatus', ['yes' => 'Yes', 'no' => 'No']),
                F::radio('mobilising', 'Mobilising', ['yes' => 'Yes', 'no' => 'No']),
                F::score('clavien', 'Complication (Clavien–Dindo)', [0 => 'None', 1 => 'I — Deviation, no specific treatment', 2 => 'II — Pharmacological treatment', 3 => 'III — Intervention required', 4 => 'IV — Life-threatening / ICU', 5 => 'V — Death'], ['cols' => 2]),
                F::text('sutures', 'Sutures / clips removal'),
            ], self::planFields())],
        ];
    }

    public function charts(): array
    {
        return [['key' => 'pain', 'title' => 'Post-operative pain', 'form' => 'post_op', 'y_min' => 0, 'y_max' => 10, 'series' => [['field' => 'pain', 'label' => 'Pain']]]];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        $y = fn ($k) => ($d[$k] ?? null) === 'yes';
        if ($formKey === 'alvarado') {
            $answered = count(array_filter(['migration', 'anorexia', 'nausea', 'rif_tender', 'rebound', 'fever', 'leukocytosis', 'left_shift'], fn ($k) => isset($d[$k])));
            if ($answered) {
                $s = $y('migration') + $y('anorexia') + $y('nausea') + 2 * $y('rif_tender') + $y('rebound') + $y('fever') + 2 * $y('leukocytosis') + $y('left_shift');
                [$i, $l] = self::band($s, [[5, 'Appendicitis unlikely', 'normal'], [7, 'Equivocal — observe / image', 'warn'], [9, 'Probable appendicitis', 'alert'], [null, 'Very probable appendicitis', 'alert']]);
                $out[] = self::result('alvarado', 'Alvarado', $s . '/10', $i, $l);
            }
        }
        if ($formKey === 'surgical_assessment') {
            if (($d['abdomen'] ?? null) === 'peritonism') $out[] = self::result('peritonism', 'Peritonism', 'Yes', 'Urgent senior review', 'alert');
            if (collect($d['hernias'] ?? [])->whereIn('state', ['obstructed', 'strangulated'])->count()) $out[] = self::result('hernia', 'Complicated hernia', 'Yes', 'Emergency surgery', 'alert');
            if ($bp = self::bpResult($d)) $out[] = $bp;
        }
        if ($formKey === 'pre_op') {
            $missing = [];
            foreach (['consent' => 'consent', 'site_marked' => 'site marking', 'fasting' => 'fasting', 'allergies_checked' => 'allergy check'] as $k => $n) if (($d[$k] ?? null) === 'no') $missing[] = $n;
            $out[] = $missing ? self::result('checklist', 'Checklist incomplete', implode(', ', $missing), 'Do not proceed until resolved', 'alert') : self::result('checklist', 'Checklist', 'No outstanding items');
            if (($a = self::n($d, 'asa')) !== null && $a >= 3) $out[] = self::result('asa', 'ASA', (int) $a, 'Higher peri-operative risk', 'warn');
        }
        if ($formKey === 'op_note' && ($d['counts_correct'] ?? null) === 'no') $out[] = self::result('counts', 'Counts incorrect', 'Yes', 'Retained item protocol', 'alert');
        if ($formKey === 'post_op') {
            if (($c = self::n($d, 'clavien')) !== null && $c >= 3) $out[] = self::result('clavien', 'Clavien–Dindo', ['', 'I', 'II', 'III', 'IV', 'V'][(int) $c], 'Major complication', 'alert');
            if (in_array($d['wound'] ?? null, ['collection', 'dehiscence', 'discharge'], true)) $out[] = self::result('wound', 'Wound problem', $d['wound'], null, 'warn');
        }
        return $out;
    }
}
