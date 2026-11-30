<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class ObservationUsage extends Report
{
    public function key(): string { return 'observation_usage'; }
    public function title(): string { return 'Observation room use'; }
    public function category(): string { return self::OPERATIONAL; }
    public function description(): string { return 'How many patients were kept for observation, in which rooms, and for how long.'; }

    public function run(ReportFilters $f): array
    {
        $rows = $this->between($this->branch($this->db()->table('observation_orders'), $f, 'branch_id'), $f, 'created_at')
            ->selectRaw("COALESCE(room_name, 'No room') AS room, COUNT(*) AS n, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS done, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active, "
                . 'AVG(CASE WHEN started_at IS NOT NULL AND completed_at IS NOT NULL THEN ' . $this->minutesExpr('started_at', 'completed_at') . ' END) AS mins')
            ->groupBy('room')->orderByDesc('n')->get()
            ->map(fn ($r) => ['room' => $r->room, 'orders' => (int) $r->n, 'completed' => (int) $r->done, 'active' => (int) $r->active, 'minutes' => $r->mins])->all();
        $total = array_sum(array_column($rows, 'orders'));
        $w = 0; $s = 0; foreach ($rows as $r) if ($r['minutes'] !== null) { $s += $r['minutes'] * $r['completed']; $w += $r['completed']; }
        return [
            'cards' => [self::card('Patients observed', $total), self::card('Average stay', $w ? $s / $w : null, null, 'normal', 'minutes'), self::card('Still in observation', array_sum(array_column($rows, 'active')))],
            'columns' => ['room' => ['label' => 'Room'], 'orders' => ['label' => 'Patients', 'type' => 'int'], 'completed' => ['label' => 'Completed', 'type' => 'int'],
                          'active' => ['label' => 'Active', 'type' => 'int'], 'minutes' => ['label' => 'Average stay', 'type' => 'minutes']],
            'rows' => $rows,
        ];
    }
}
