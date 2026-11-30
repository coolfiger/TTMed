<?php

namespace App\Reports\Definitions;

use App\Reports\Report;
use App\Reports\ReportFilters;

class ImagingActivity extends Report
{
    public function key(): string { return 'imaging_activity'; }
    public function title(): string { return 'Imaging activity'; }
    public function category(): string { return self::CLINICAL; }
    public function description(): string { return 'Imaging orders by modality and body part, urgent requests and turnaround from order to report.'; }

    public function run(ReportFilters $f): array
    {
        $o = $this->between($this->branch($this->db()->table('imaging_orders'), $f, 'branch_id'), $f, 'ordered_at')
            ->get(['modality', 'body_part', 'priority', 'status', 'ordered_at', 'report_received_at']);
        $mod = ['CR' => 'X-ray', 'DX' => 'X-ray', 'XR' => 'X-ray', 'US' => 'Ultrasound', 'CT' => 'CT', 'MR' => 'MRI', 'MRI' => 'MRI', 'MG' => 'Mammography', 'NM' => 'Nuclear medicine'];
        $rows = [];
        foreach ($o->groupBy(fn ($x) => ($mod[strtoupper((string) $x->modality)] ?? (string) $x->modality) . '|' . ($x->body_part ?: '—')) as $k => $list) {
            [$m, $bp] = explode('|', $k, 2);
            $tats = $list->filter(fn ($x) => $x->report_received_at)->map(fn ($x) => \Carbon\Carbon::parse($x->ordered_at)->diffInMinutes(\Carbon\Carbon::parse($x->report_received_at)));
            $rows[] = ['modality' => $m, 'body_part' => $bp, 'orders' => $list->count(), 'urgent' => $list->whereIn('priority', ['urgent', 'stat', 'emergency'])->count(),
                       'reported' => $tats->count(), 'tat' => $tats->count() ? $tats->avg() : null];
        }
        usort($rows, fn ($a, $b) => $b['orders'] <=> $a['orders']);
        $byMod = collect($rows)->groupBy('modality')->map(fn ($g) => $g->sum('orders'));
        $allTat = $o->filter(fn ($x) => $x->report_received_at)->map(fn ($x) => \Carbon\Carbon::parse($x->ordered_at)->diffInMinutes(\Carbon\Carbon::parse($x->report_received_at)));
        return [
            'cards' => [self::card('Imaging orders', $o->count()), self::card('Urgent', array_sum(array_column($rows, 'urgent'))),
                        self::card('Awaiting report', $o->whereNull('report_received_at')->whereNotIn('status', ['cancelled'])->count()),
                        self::card('Average turnaround', $allTat->count() ? $allTat->avg() : null, 'Order to report', 'normal', 'minutes')],
            'columns' => ['modality' => ['label' => 'Modality'], 'body_part' => ['label' => 'Body part'], 'orders' => ['label' => 'Orders', 'type' => 'int'],
                          'urgent' => ['label' => 'Urgent', 'type' => 'int'], 'reported' => ['label' => 'Reported', 'type' => 'int'], 'tat' => ['label' => 'Avg turnaround', 'type' => 'minutes']],
            'rows' => $rows,
            'chart' => $byMod->count() ? ['type' => 'bar', 'labels' => $byMod->keys()->all(), 'series' => [['label' => 'Orders', 'data' => $byMod->values()->all()]]] : null,
        ];
    }
}
