<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class TopDiagnoses extends Report
{
    public function key(): string { return 'top_diagnoses'; }
    public function title(): string { return 'Top diagnoses (ICD-10)'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'The conditions your doctors diagnose most, by ICD-10 code, with the number of patients affected. Counts only — no patient names.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $rows = $this->doctor($this->between($this->branch($this->db()->table('diagnoses')
                ->join('encounters', 'encounters.id', '=', 'diagnoses.encounter_id'), $f, 'encounters.branch_id'), $f, 'diagnoses.created_at'), $f, 'encounters.doctor_id')
            ->selectRaw("COALESCE(diagnoses.icd10_code, '—') AS code, MAX(diagnoses.diagnosis_text) AS name, COUNT(*) AS n, COUNT(DISTINCT diagnoses.patient_id) AS p")
            ->groupByRaw("COALESCE(diagnoses.icd10_code, '—')")->orderByDesc('n')->limit(100)->get()
            ->map(fn ($r) => ['code' => $r->code, 'diagnosis' => $r->name, 'times' => (int) $r->n, 'patients' => (int) $r->p])->all();
        $top = array_slice($rows, 0, 10);
        return [
            'cards' => [self::card('Diagnoses recorded', array_sum(array_column($rows, 'times'))), self::card('Different conditions', count($rows)),
                        self::card('Most common', $rows[0]['diagnosis'] ?? '—', $rows[0]['code'] ?? null, 'normal', 'text')],
            'columns' => ['code' => ['label' => 'ICD-10'], 'diagnosis' => ['label' => 'Diagnosis'], 'times' => ['label' => 'Times diagnosed', 'type' => 'int'], 'patients' => ['label' => 'Patients', 'type' => 'int']],
            'rows' => $rows,
            'chart' => $top ? ['type' => 'bar', 'horizontal' => true, 'labels' => array_map(fn ($r) => $r['code'] . ' ' . mb_strimwidth((string) $r['diagnosis'], 0, 30, '…'), $top), 'series' => [['label' => 'Times diagnosed', 'data' => array_column($top, 'times')]]] : null,
            'notes' => ['Top 100 shown.'],
        ];
    }
}
