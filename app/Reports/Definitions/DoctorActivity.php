<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class DoctorActivity extends Report
{
    public function key(): string { return 'doctor_activity'; }
    public function title(): string { return 'Doctor activity'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Patients seen, average consultation time, prescriptions, lab and imaging orders, referrals and certificates per doctor.'; }

    public function run(ReportFilters $f): array
    {
        $names = $this->doctorNames();
        $enc = $this->onDates($this->branch($this->db()->table('encounters'), $f, 'branch_id'), $f, 'encounter_date')
            ->whereNotNull('doctor_id')
            ->selectRaw('doctor_id, COUNT(*) AS n, COUNT(DISTINCT patient_id) AS p, AVG(CASE WHEN seen_by_doctor_at IS NOT NULL AND completed_at IS NOT NULL THEN ' . $this->minutesExpr('seen_by_doctor_at', 'completed_at') . ' END) AS mins')
            ->groupBy('doctor_id')->get()->keyBy('doctor_id');
        $count = function (string $table, string $doctorCol, string $dateCol, ?string $join = null) use ($f) {
            $q = $this->db()->table($table);
            if ($join) $q->join('encounters', 'encounters.id', '=', "$table.encounter_id");
            return $this->between($this->branch($q, $f, $join ? 'encounters.branch_id' : "$table.branch_id"), $f, "$table.$dateCol")
                ->selectRaw("$doctorCol AS d, COUNT(*) AS n")->groupBy($doctorCol)->pluck('n', 'd');
        };
        $rx   = $count('prescriptions', 'prescriptions.doctor_id', 'created_at');
        $cert = $count('medical_certificates', 'medical_certificates.doctor_id', 'created_at');
        $ref  = $count('referrals', 'encounters.doctor_id', 'created_at', 'encounters');
        $lab  = $count('lab_orders', 'encounters.doctor_id', 'created_at', 'encounters');
        $img  = $count('imaging_orders', 'encounters.doctor_id', 'created_at', 'encounters');

        $rows = [];
        foreach ($enc as $id => $e) {
            $rows[] = ['doctor' => $names[$id] ?? 'Doctor #' . $id, 'visits' => (int) $e->n, 'patients' => (int) $e->p, 'minutes' => $e->mins,
                       'rx' => (int) ($rx[$id] ?? 0), 'labs' => (int) ($lab[$id] ?? 0), 'imaging' => (int) ($img[$id] ?? 0), 'referrals' => (int) ($ref[$id] ?? 0), 'certs' => (int) ($cert[$id] ?? 0)];
        }
        usort($rows, fn ($a, $b) => $b['visits'] <=> $a['visits']);
        return [
            'cards' => [self::card('Doctors active', count($rows)), self::card('Visits', array_sum(array_column($rows, 'visits'))), self::card('Prescriptions', array_sum(array_column($rows, 'rx')))],
            'columns' => ['doctor' => ['label' => 'Doctor'], 'visits' => ['label' => 'Visits', 'type' => 'int'], 'patients' => ['label' => 'Patients', 'type' => 'int'],
                          'minutes' => ['label' => 'Avg consultation', 'type' => 'minutes'], 'rx' => ['label' => 'Prescriptions', 'type' => 'int'], 'labs' => ['label' => 'Lab orders', 'type' => 'int'],
                          'imaging' => ['label' => 'Imaging orders', 'type' => 'int'], 'referrals' => ['label' => 'Referrals', 'type' => 'int'], 'certs' => ['label' => 'Certificates', 'type' => 'int']],
            'rows' => $rows,
            'chart' => $rows ? ['type' => 'bar', 'labels' => array_column($rows, 'doctor'), 'series' => [['label' => 'Visits', 'data' => array_column($rows, 'visits')]]] : null,
        ];
    }
}
