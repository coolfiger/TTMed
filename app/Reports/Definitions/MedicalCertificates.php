<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class MedicalCertificates extends Report
{
    public function key(): string { return 'medical_certificates'; }
    public function title(): string { return 'Medical certificates'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Sick leave, fit-for-work and fitness certificates issued per doctor, with total sick-leave days certified.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $names = $this->doctorNames();
        $c = $this->doctor($this->between($this->branch($this->db()->table('medical_certificates'), $f, 'branch_id'), $f, 'created_at'), $f, 'doctor_id')
            ->get(['doctor_id', 'certificate_type', 'from_date', 'to_date']);
        $days = fn ($x) => ($x->certificate_type === 'sick_leave' && $x->from_date && $x->to_date) ? \Carbon\Carbon::parse($x->from_date)->diffInDays(\Carbon\Carbon::parse($x->to_date)) + 1 : 0;
        $rows = [];
        foreach ($c->groupBy('doctor_id') as $doc => $list) {
            $rows[] = ['doctor' => $names[$doc] ?? '—', 'sick_leave' => $list->where('certificate_type', 'sick_leave')->count(), 'fit_for_work' => $list->where('certificate_type', 'fit_for_work')->count(),
                       'fitness' => $list->where('certificate_type', 'fitness')->count(), 'total' => $list->count(), 'days' => (int) $list->sum($days)];
        }
        $sick = $c->where('certificate_type', 'sick_leave');
        return [
            'cards' => [self::card('Certificates', $c->count()), self::card('Sick leave', $sick->count()), self::card('Sick-leave days certified', (int) $sick->sum($days)),
                        self::card('Average sick leave', $sick->count() ? round($sick->sum($days) / $sick->count(), 1) : 0, 'days per certificate', 'normal', 'decimal')],
            'columns' => ['doctor' => ['label' => 'Doctor'], 'sick_leave' => ['label' => 'Sick leave', 'type' => 'int'], 'fit_for_work' => ['label' => 'Fit for work', 'type' => 'int'],
                          'fitness' => ['label' => 'Fitness', 'type' => 'int'], 'total' => ['label' => 'Total', 'type' => 'int'], 'days' => ['label' => 'Sick-leave days', 'type' => 'int']],
            'rows' => $rows,
        ];
    }
}
