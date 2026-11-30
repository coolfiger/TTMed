<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class Appointments extends Report
{
    public function key(): string { return 'appointments'; }
    public function title(): string { return 'Appointments & no-shows'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Booked, attended, cancelled and missed appointments by doctor, with the no-show rate.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $names = $this->doctorNames();
        $appts = $this->doctor($this->onDates($this->branch($this->db()->table('appointments'), $f, 'branch_id'), $f, 'appointment_date'), $f, 'doctor_id')
            ->get(['doctor_id', 'status', 'appointment_type', 'arrived_at', 'appointment_date']);
        $isNoShow = fn ($a) => $a->status === 'no_show' || ($a->status !== 'cancelled' && $a->arrived_at === null && $a->appointment_date < now()->toDateString() && !in_array($a->status, ['completed', 'attended'], true));
        $attended = fn ($a) => $a->arrived_at !== null || in_array($a->status, ['completed', 'attended'], true);

        $rows = [];
        foreach ($appts->groupBy('doctor_id') as $doc => $list) {
            $past = $list->filter(fn ($a) => $a->appointment_date < now()->toDateString() && $a->status !== 'cancelled');
            $ns = $list->filter($isNoShow)->count();
            $rows[] = ['doctor' => $names[$doc] ?? 'Unassigned', 'booked' => $list->count(), 'attended' => $list->filter($attended)->count(),
                       'cancelled' => $list->where('status', 'cancelled')->count(), 'no_show' => $ns, 'upcoming' => $list->filter(fn ($a) => $a->appointment_date >= now()->toDateString() && $a->status !== 'cancelled')->count(),
                       'rate' => $past->count() ? round($ns / $past->count() * 100, 1) : 0];
        }
        usort($rows, fn ($a, $b) => $b['booked'] <=> $a['booked']);
        $pastAll = $appts->filter(fn ($a) => $a->appointment_date < now()->toDateString() && $a->status !== 'cancelled')->count();
        $nsAll = $appts->filter($isNoShow)->count();

        return [
            'cards' => [self::card('Appointments', $appts->count()), self::card('Attended', $appts->filter($attended)->count()), self::card('Cancelled', $appts->where('status', 'cancelled')->count()),
                        self::card('No-show rate', $pastAll ? round($nsAll / $pastAll * 100, 1) : 0, $nsAll . ' missed', $pastAll && $nsAll / $pastAll > 0.15 ? 'warn' : 'normal', 'percent')],
            'columns' => ['doctor' => ['label' => 'Doctor'], 'booked' => ['label' => 'Booked', 'type' => 'int'], 'attended' => ['label' => 'Attended', 'type' => 'int'],
                          'cancelled' => ['label' => 'Cancelled', 'type' => 'int'], 'no_show' => ['label' => 'No-show', 'type' => 'int'], 'upcoming' => ['label' => 'Upcoming', 'type' => 'int'], 'rate' => ['label' => 'No-show rate', 'type' => 'percent']],
            'rows' => $rows,
            'notes' => ['A past appointment that was not cancelled and where the patient never arrived counts as a no-show. Types: ' . ($appts->countBy('appointment_type')->map(fn ($n, $t) => self::label($t) . ' ' . $n)->implode(', ') ?: 'none') . '.'],
        ];
    }
}
