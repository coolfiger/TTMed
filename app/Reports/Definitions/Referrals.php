<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class Referrals extends Report
{
    public function key(): string { return 'referrals'; }
    public function title(): string { return 'Referrals'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Referrals out by specialty and facility, urgency, and how many have been completed or are still waiting.'; }
    public function usesDoctor(): bool { return true; }

    public function run(ReportFilters $f): array
    {
        $r = $this->doctor($this->between($this->branch($this->db()->table('referrals')
                ->join('encounters', 'encounters.id', '=', 'referrals.encounter_id'), $f, 'encounters.branch_id'), $f, 'referrals.created_at'), $f, 'encounters.doctor_id')
            ->get(['referrals.referred_to_specialty AS specialty', 'referrals.referred_to_facility AS facility', 'referrals.urgency', 'referrals.status']);
        $rows = [];
        foreach ($r->groupBy(fn ($x) => ($x->specialty ?: 'Unspecified') . '|' . ($x->facility ?: '—')) as $k => $list) {
            [$sp, $fac] = explode('|', $k, 2);
            $rows[] = ['specialty' => $sp, 'facility' => $fac, 'referrals' => $list->count(), 'urgent' => $list->whereIn('urgency', ['urgent', 'emergency'])->count(),
                       'open' => $list->whereIn('status', ['pending', 'sent', 'accepted'])->count(), 'completed' => $list->where('status', 'completed')->count()];
        }
        usort($rows, fn ($a, $b) => $b['referrals'] <=> $a['referrals']);
        return [
            'cards' => [self::card('Referrals', $r->count()), self::card('Urgent / emergency', $r->whereIn('urgency', ['urgent', 'emergency'])->count()),
                        self::card('Still open', $r->whereIn('status', ['pending', 'sent', 'accepted'])->count(), null, 'warn'), self::card('Completed', $r->where('status', 'completed')->count())],
            'columns' => ['specialty' => ['label' => 'Specialty'], 'facility' => ['label' => 'Facility'], 'referrals' => ['label' => 'Referrals', 'type' => 'int'],
                          'urgent' => ['label' => 'Urgent', 'type' => 'int'], 'open' => ['label' => 'Open', 'type' => 'int'], 'completed' => ['label' => 'Completed', 'type' => 'int']],
            'rows' => $rows,
        ];
    }
}
