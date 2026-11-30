<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class QueueOutcomes extends Report
{
    public function key(): string { return 'queue_outcomes'; }
    public function title(): string { return 'Queue outcomes'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'Everyone who joined the queue: completed, left without being seen, cancelled, and priority patients.'; }

    public function run(ReportFilters $f): array
    {
        $q = $this->onDates($this->branch($this->db()->table('queue_entries'), $f, 'branch_id'), $f, 'queue_date')->get(['queue_date', 'status', 'is_priority']);
        $rows = [];
        foreach ($q->groupBy('queue_date') as $d => $list) {
            $rows[] = ['date' => $d, 'joined' => $list->count(), 'completed' => $list->where('status', 'completed')->count(),
                       'no_show' => $list->where('status', 'no_show')->count(), 'cancelled' => $list->where('status', 'cancelled')->count(),
                       'priority' => $list->where('is_priority', true)->count(),
                       'open' => $list->whereNotIn('status', ['completed', 'no_show', 'cancelled'])->count()];
        }
        ksort($rows);
        $total = $q->count();
        $left = $q->whereIn('status', ['no_show', 'cancelled'])->count();
        return [
            'cards' => [self::card('Joined the queue', $total), self::card('Completed', $q->where('status', 'completed')->count()),
                        self::card('Left / cancelled', $left, $total ? round($left / $total * 100, 1) . '% of queue' : null, $total && $left / $total > 0.1 ? 'warn' : 'normal'),
                        self::card('Priority patients', $q->where('is_priority', true)->count())],
            'columns' => ['date' => ['label' => 'Date', 'type' => 'date'], 'joined' => ['label' => 'Joined', 'type' => 'int'], 'completed' => ['label' => 'Completed', 'type' => 'int'],
                          'no_show' => ['label' => 'No-show', 'type' => 'int'], 'cancelled' => ['label' => 'Cancelled', 'type' => 'int'], 'priority' => ['label' => 'Priority', 'type' => 'int'],
                          'open' => ['label' => 'Still open', 'type' => 'int']],
            'rows' => array_values($rows),
        ];
    }
}
