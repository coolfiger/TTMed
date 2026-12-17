<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class FollowUps extends Report
{
    public function key(): string { return 'follow_ups'; }
    public function title(): string { return 'Follow-ups due'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Patients due for follow-up in the period, with who still needs to be booked — a call list for reception.'; }
    public function usesDoctor(): bool { return true; }
    public function identifiesPatients(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $names = $this->doctorNames();
        $rows = $this->doctor($this->onDates($this->branch($this->db()->table('follow_ups'), $f, 'follow_ups.branch_id'), $f, 'follow_ups.target_date'), $f, 'follow_ups.doctor_id')
            ->join('patients', 'patients.id', '=', 'follow_ups.patient_id')
            ->orderBy('follow_ups.target_date')
            ->get(['follow_ups.target_date', 'follow_ups.status', 'follow_ups.reason', 'follow_ups.doctor_id', 'patients.first_name', 'patients.last_name', 'patients.patient_number', 'patients.phone_primary'])
            ->map(fn ($r) => ['due' => $r->target_date, 'patient' => trim($r->first_name . ' ' . $r->last_name), 'patient_no' => $r->patient_number, 'phone' => \App\Support\PhoneNumber::display($r->phone_primary),
                             'doctor' => $names[$r->doctor_id] ?? '—', 'reason' => $r->reason,
                             'status' => ($r->status === 'pending' && $r->target_date < now()->toDateString()) ? 'Overdue' : self::label($r->status)])->all();
        $c = fn ($s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));
        return [
            'cards' => [self::card('Follow-ups due', count($rows)), self::card('Overdue, not booked', $c('Overdue'), null, $c('Overdue') ? 'alert' : 'normal'),
                        self::card('Pending', $c('Pending')), self::card('Booked', $c('Booked')), self::card('Completed', $c('Completed'))],
            'columns' => ['due' => ['label' => 'Due', 'type' => 'date'], 'patient' => ['label' => 'Patient'], 'patient_no' => ['label' => 'Patient no.'], 'phone' => ['label' => 'Phone'],
                          'doctor' => ['label' => 'Doctor'], 'reason' => ['label' => 'Reason'], 'status' => ['label' => 'Status']],
            'rows' => $rows,
            'notes' => ['This report lists patients by name and phone number: handle printed and exported copies as confidential.'],
        ];
    }
}
