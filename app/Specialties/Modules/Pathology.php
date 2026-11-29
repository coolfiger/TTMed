<?php

namespace App\Specialties\Modules;

use App\Specialties\F;
use App\Specialties\SpecialtyModule;

/**
 * Pathology. Histopathology report with synoptic elements (margins, grade, LVI, PNI, pTNM), cytology report
 * (Bethesda systems for cervical and thyroid cytology), frozen section, critical result notification.
 */
class Pathology extends SpecialtyModule
{
    public function key(): string { return 'pathology'; }
    public function name(): string { return 'Pathology'; }
    public function specialties(): array { return ['Pathology']; }
    public function description(): string { return 'Histopathology reports with synoptic elements, cervical and thyroid cytology (Bethesda), frozen sections and critical result notification.'; }

    public function forms(): array
    {
        return [
            ['key' => 'histology', 'title' => 'Histopathology report', 'date_field' => 'report_date', 'fields' => [
                F::date('report_date', 'Report date', ['required' => true, 'default' => 'today']),
                F::text('lab_number', 'Laboratory number', ['required' => true]),
                F::date('received', 'Date received'),
                F::text('specimen', 'Specimen type & site', ['required' => true, 'cols' => 2]),
                F::text('clinical_details', 'Clinical details', ['cols' => 4]),
                F::textarea('macroscopy', 'Macroscopic description'),
                F::textarea('microscopy', 'Microscopic description'),
                F::section('Synoptic (malignancy)'),
                F::select('malignant', 'Malignancy', ['no' => 'Benign / no malignancy', 'yes' => 'Malignant', 'suspicious' => 'Suspicious', 'dysplasia' => 'Dysplasia / in situ']),
                F::text('tumour_type', 'Tumour type', ['show_if' => ['malignant' => ['yes', 'suspicious']]]),
                F::select('grade', 'Grade', ['1' => 'Grade 1', '2' => 'Grade 2', '3' => 'Grade 3', 'na' => 'N/A'], ['show_if' => ['malignant' => ['yes']]]),
                F::number('tumour_size_mm', 'Tumour size', 'mm', 0, 500, ['show_if' => ['malignant' => ['yes']]]),
                F::select('margins', 'Margins', ['clear' => 'Clear', 'close' => 'Close', 'involved' => 'Involved', 'na' => 'N/A'], ['show_if' => ['malignant' => ['yes', 'dysplasia']]]),
                F::number('closest_margin_mm', 'Closest margin', 'mm', 0, 200, ['show_if' => ['malignant' => ['yes', 'dysplasia']]]),
                F::radio('lvi', 'Lymphovascular invasion', ['absent' => 'Absent', 'present' => 'Present'], ['show_if' => ['malignant' => ['yes']]]),
                F::radio('pni', 'Perineural invasion', ['absent' => 'Absent', 'present' => 'Present'], ['show_if' => ['malignant' => ['yes']]]),
                F::text('nodes', 'Lymph nodes (positive / examined)', ['show_if' => ['malignant' => ['yes']]]),
                F::text('ptnm', 'pTNM', ['show_if' => ['malignant' => ['yes']]]),
                F::text('ihc', 'Immunohistochemistry / molecular', ['cols' => 4]),
                F::textarea('diagnosis', 'Diagnosis', ['required' => true]),
                F::text('snomed', 'SNOMED / ICD-O code'),
                F::radio('critical', 'Unexpected malignancy / critical result', ['no' => 'No', 'yes' => 'Yes']),
                F::text('notified', 'Clinician notified (name, time)', ['show_if' => ['critical' => ['yes']], 'cols' => 2]),
            ]],
            ['key' => 'cytology', 'title' => 'Cytology report', 'date_field' => 'report_date', 'fields' => [
                F::date('report_date', 'Report date', ['required' => true, 'default' => 'today']),
                F::text('lab_number', 'Laboratory number', ['required' => true]),
                F::select('type', 'Specimen', ['cervical' => 'Cervical', 'thyroid' => 'Thyroid FNA', 'fluid' => 'Body fluid', 'fna_other' => 'Other FNA', 'urine' => 'Urine']),
                F::select('adequacy', 'Adequacy', ['satisfactory' => 'Satisfactory', 'unsatisfactory' => 'Unsatisfactory']),
                F::select('cervical_result', 'Cervical (Bethesda)', ['nilm' => 'NILM', 'ascus' => 'ASC-US', 'asch' => 'ASC-H', 'lsil' => 'LSIL', 'hsil' => 'HSIL', 'scc' => 'Squamous cell carcinoma', 'agc' => 'Atypical glandular cells', 'ais' => 'AIS', 'adeno' => 'Adenocarcinoma'], ['show_if' => ['type' => ['cervical']]]),
                F::select('thyroid_result', 'Thyroid (Bethesda)', ['I' => 'I Non-diagnostic', 'II' => 'II Benign', 'III' => 'III AUS', 'IV' => 'IV Follicular neoplasm', 'V' => 'V Suspicious for malignancy', 'VI' => 'VI Malignant'], ['show_if' => ['type' => ['thyroid']]]),
                F::select('general_result', 'Result', ['negative' => 'Negative for malignancy', 'atypical' => 'Atypical', 'suspicious' => 'Suspicious', 'positive' => 'Positive for malignancy'], ['show_if' => ['type' => ['fluid', 'fna_other', 'urine']]]),
                F::textarea('description', 'Description'),
                F::textarea('conclusion', 'Conclusion', ['required' => true]),
            ]],
            ['key' => 'frozen_section', 'title' => 'Frozen section', 'date_field' => 'fs_date', 'fields' => [
                F::date('fs_date', 'Date', ['required' => true, 'default' => 'today']),
                F::text('specimen', 'Specimen', ['required' => true, 'cols' => 2]),
                F::time('received_time', 'Received'), F::time('reported_time', 'Reported'),
                F::text('question', 'Question asked', ['cols' => 2]),
                F::textarea('intra_op_diagnosis', 'Intra-operative diagnosis', ['required' => true]),
                F::text('reported_to', 'Reported to'),
                F::text('final_concordance', 'Concordance with final diagnosis', ['cols' => 2]),
            ]],
        ];
    }

    public function compute(string $formKey, array $d): array
    {
        $out = [];
        if ($formKey === 'histology') {
            if (($d['malignant'] ?? null) === 'yes') $out[] = self::result('malignant', 'Malignancy', $d['tumour_type'] ?? 'Yes', null, 'alert');
            if (($d['margins'] ?? null) === 'involved') $out[] = self::result('margins', 'Margins involved', 'Yes', 'MDT / re-excision', 'alert');
            if (($d['critical'] ?? null) === 'yes' && empty($d['notified'])) $out[] = self::result('notify', 'Critical result not yet notified', 'Yes', null, 'alert');
        }
        if ($formKey === 'frozen_section' && !empty($d['received_time']) && !empty($d['reported_time'])) {
            $mins = (strtotime($d['reported_time']) - strtotime($d['received_time'])) / 60;
            if ($mins >= 0) $out[] = self::result('tat', 'Turnaround', (int) $mins, $mins > 20 ? 'Above 20-minute standard' : null, $mins > 20 ? 'warn' : 'normal', 'min');
        }
        if ($formKey === 'cytology') {
            $high = in_array($d['cervical_result'] ?? null, ['asch', 'hsil', 'scc', 'agc', 'ais', 'adeno'], true) || in_array($d['thyroid_result'] ?? null, ['V', 'VI'], true) || in_array($d['general_result'] ?? null, ['suspicious', 'positive'], true);
            if ($high) $out[] = self::result('cyto', 'High-risk cytology', 'Yes', 'Notify clinician', 'alert');
            if (($d['adequacy'] ?? null) === 'unsatisfactory' || ($d['thyroid_result'] ?? null) === 'I') $out[] = self::result('repeat', 'Inadequate sample', 'Yes', 'Repeat', 'warn');
        }
        return $out;
    }
}
