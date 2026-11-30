<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class NewPatients extends Report
{
    public function key(): string { return 'new_patients'; }
    public function title(): string { return 'New patient registrations'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Registrations per day with age group, gender and insurance mix — useful for marketing and staffing.'; }

    public function run(ReportFilters $f): array
    {
        $p = $this->between($this->branch($this->db()->table('patients'), $f, 'patients.branch_id'), $f, 'patients.created_at')->whereNull('patients.deleted_at')
            ->leftJoin('insurance_providers', 'insurance_providers.id', '=', 'patients.insurance_provider_id')
            ->get(['patients.created_at', 'patients.gender', 'patients.date_of_birth', 'insurance_providers.name AS insurer']);
        $byDay = $p->groupBy(fn ($r) => substr($r->created_at, 0, 10))->map->count();
        $age = function ($dob) {
            if (!$dob) return 'Unknown';
            $y = \Carbon\Carbon::parse($dob)->age;
            return $y < 5 ? '0–4' : ($y < 18 ? '5–17' : ($y < 40 ? '18–39' : ($y < 65 ? '40–64' : '65+')));
        };
        $rows = [];
        foreach ([['Age group', $p->countBy(fn ($r) => $age($r->date_of_birth))], ['Gender', $p->countBy(fn ($r) => match (strtolower(substr((string) $r->gender, 0, 1))) { 'f' => 'Female', 'm' => 'Male', default => 'Other / not stated' })],
                  ['Insurance', $p->countBy(fn ($r) => $r->insurer ?? 'Self-pay / none')]] as [$dim, $counts]) {
            foreach ($counts->sortKeys() as $k => $n) $rows[] = ['dimension' => $dim, 'group' => $k, 'patients' => $n, 'share' => $p->count() ? round($n / $p->count() * 100, 1) : 0];
        }
        [$labels, $data] = self::dailySeries($f, $byDay->all());
        return [
            'cards' => [self::card('New patients', $p->count()), self::card('Insured', $p->whereNotNull('insurer')->count()), self::card('Children (under 18)', $p->filter(fn ($r) => $r->date_of_birth && \Carbon\Carbon::parse($r->date_of_birth)->age < 18)->count())],
            'columns' => ['dimension' => ['label' => 'Breakdown'], 'group' => ['label' => 'Group'], 'patients' => ['label' => 'Patients', 'type' => 'int'], 'share' => ['label' => 'Share', 'type' => 'percent']],
            'rows' => $rows,
            'chart' => ['type' => 'bar', 'labels' => $labels, 'series' => [['label' => 'Registrations', 'data' => $data]]],
        ];
    }
}
