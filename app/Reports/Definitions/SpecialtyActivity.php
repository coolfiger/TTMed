<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Specialties\SpecialtyRegistry;

class SpecialtyActivity extends Report
{
    public function key(): string { return 'specialty_activity'; }
    public function title(): string { return 'Specialty module activity'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Structured specialty records by module and form: signed, unsigned drafts and amendments. Counts only.'; }

    public function run(ReportFilters $f): array
    {
        $q = $this->between($this->db()->table('specialty_records'), $f, 'specialty_records.recorded_at');
        if ($f->branchId) {
            // Specialty records reach a branch through their visit; records without a visit are excluded when a branch is chosen.
            $q->join('encounters', 'encounters.id', '=', 'specialty_records.encounter_id')->where('encounters.branch_id', $f->branchId);
        }
        $recs = $q->get(['specialty_records.module_key', 'specialty_records.form_key', 'specialty_records.status', 'specialty_records.amends_record_id', 'specialty_records.patient_id']);
        $rows = [];
        foreach ($recs->groupBy(fn ($r) => $r->module_key . '|' . $r->form_key) as $k => $list) {
            [$m, $fk] = explode('|', $k, 2);
            $module = SpecialtyRegistry::find($m);
            $rows[] = ['module' => $module?->name() ?? $m, 'form' => $module?->form($fk)['title'] ?? $fk, 'records' => $list->count(),
                       'patients' => $list->pluck('patient_id')->unique()->count(), 'drafts' => $list->where('status', 'draft')->count(), 'amendments' => $list->whereNotNull('amends_record_id')->count()];
        }
        usort($rows, fn ($a, $b) => [$a['module'], -$a['records']] <=> [$b['module'], -$b['records']]);
        $byModule = collect($rows)->groupBy('module')->map(fn ($g) => $g->sum('records'))->sortDesc();
        $drafts = $recs->where('status', 'draft')->count();
        return [
            'cards' => [self::card('Specialty records', $recs->count()), self::card('Modules in use', $byModule->count()),
                        self::card('Unsigned drafts', $drafts, $drafts ? 'Ask doctors to review and sign' : null, $drafts ? 'warn' : 'normal'), self::card('Amendments', $recs->whereNotNull('amends_record_id')->count())],
            'columns' => ['module' => ['label' => 'Module'], 'form' => ['label' => 'Form'], 'records' => ['label' => 'Records', 'type' => 'int'], 'patients' => ['label' => 'Patients', 'type' => 'int'],
                          'drafts' => ['label' => 'Drafts', 'type' => 'int'], 'amendments' => ['label' => 'Amendments', 'type' => 'int']],
            'rows' => $rows,
            'chart' => $byModule->count() ? ['type' => 'bar', 'horizontal' => true, 'labels' => $byModule->keys()->all(), 'series' => [['label' => 'Records', 'data' => $byModule->values()->all()]]] : null,
            'notes' => $f->branchId ? ['With a branch selected, only records linked to a visit at that branch are counted.'] : [],
        ];
    }
}
