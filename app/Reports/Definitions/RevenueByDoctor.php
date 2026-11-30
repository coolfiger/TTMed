<?php

namespace App\Reports\Definitions;

use App\Reports\BillableStatuses;
use App\Reports\Report;
use App\Reports\ReportFilters;

class RevenueByDoctor extends Report
{
    public function key(): string { return 'revenue_by_doctor'; }
    public function title(): string { return 'Revenue by doctor'; }
    public function category(): string { return self::FINANCIAL; }
    public function description(): string { return 'Visits invoiced, revenue and collections for each doctor.'; }

    public function run(ReportFilters $f): array
    {
        $names = $this->doctorNames();
        $rows = $this->between($this->branch($this->db()->table('invoices')
                ->join('encounters', 'encounters.id', '=', 'invoices.encounter_id'), $f, 'invoices.branch_id'), $f, 'invoices.created_at')
            ->whereNotIn('invoices.status', BillableStatuses::EXCLUDED)
            ->selectRaw('encounters.doctor_id AS doctor, COUNT(*) AS n, SUM(invoices.total) AS total, SUM(invoices.amount_paid) AS paid, SUM(invoices.amount_due) AS due')
            ->groupBy('encounters.doctor_id')->orderByDesc('total')->get()
            ->map(fn ($r) => ['doctor' => $names[$r->doctor] ?? 'Unassigned', 'invoices' => (int) $r->n, 'invoiced' => (int) $r->total, 'collected' => (int) $r->paid,
                             'due' => (int) $r->due, 'average' => $r->n ? intdiv((int) $r->total, (int) $r->n) : 0])->all();

        return [
            'cards' => [self::card('Doctors', count($rows)), self::card('Invoiced', array_sum(array_column($rows, 'invoiced')), null, 'normal', 'money'),
                        self::card('Collected', array_sum(array_column($rows, 'collected')), null, 'normal', 'money')],
            'columns' => ['doctor' => ['label' => 'Doctor'], 'invoices' => ['label' => 'Invoices', 'type' => 'int'], 'invoiced' => ['label' => 'Invoiced', 'type' => 'money'],
                          'collected' => ['label' => 'Collected', 'type' => 'money'], 'due' => ['label' => 'Outstanding', 'type' => 'money'], 'average' => ['label' => 'Average invoice', 'type' => 'money']],
            'rows' => $rows,
            'chart' => $rows ? ['type' => 'bar', 'money' => true, 'labels' => array_column($rows, 'doctor'), 'series' => [['label' => 'Invoiced', 'data' => array_column($rows, 'invoiced')], ['label' => 'Collected', 'data' => array_column($rows, 'collected')]]] : null,
            'notes' => ['Only invoices linked to a visit are attributed to a doctor.'],
        ];
    }
}
