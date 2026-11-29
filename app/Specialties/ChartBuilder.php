<?php

namespace App\Specialties;

use Illuminate\Support\Collection;

/**
 * Turns a module's chart definitions + saved records into plain data for public/js/specialty-charts.js.
 * Superseded (amended) versions are excluded so each clinical event is plotted once.
 */
final class ChartBuilder
{
    /** @param Collection<int, \App\Models\Tenant\SpecialtyRecord> $records */
    public static function build(SpecialtyModule $module, Collection $records): array
    {
        $out = [];
        $current = $records->whereNull('superseded_by_id');
        foreach ($module->charts() as $chart) {
            $rows = $current->where('form_key', $chart['form'])->sortBy('recorded_at');
            if (($chart['x_type'] ?? 'date') === 'audiogram') {
                $series = self::audiogram($chart, $rows);
            } else {
                $series = [];
                foreach ($chart['series'] as $s) {
                    $pts = [];
                    foreach ($rows as $r) {
                        $y = self::value($s, $r->data ?? [], $r->computed ?? []);
                        $x = isset($chart['x']) ? self::value($chart['x'], $r->data ?? [], $r->computed ?? []) : $r->recorded_at->getTimestampMs();
                        if ($y === null || $x === null) continue;
                        $pts[] = ['x' => $x, 'y' => $y, 'date' => $r->recorded_at->format('d M Y')];
                    }
                    $series[] = ['label' => $s['label'], 'points' => $pts];
                }
            }
            $hasData = collect($series)->sum(fn ($s) => count($s['points'])) > 0;
            if (!$hasData) continue;
            $out[] = [
                'key' => $chart['key'], 'title' => $chart['title'], 'unit' => $chart['unit'] ?? null,
                'x_type' => $chart['x_type'] ?? 'date', 'x_label' => $chart['x_label'] ?? null,
                'x_min' => $chart['x_min'] ?? null, 'x_max' => $chart['x_max'] ?? null,
                'y_min' => $chart['y_min'] ?? null, 'y_max' => $chart['y_max'] ?? null,
                'reverse_y' => $chart['reverse_y'] ?? false, 'bands' => $chart['bands'] ?? [],
                'reference' => $chart['reference'] ?? null, 'note' => $chart['note'] ?? null,
                'series' => $series,
            ];
        }
        return $out;
    }

    private static function value(array $spec, array $data, array $computed): ?float
    {
        if (isset($spec['field'])) {
            $v = $data[$spec['field']] ?? null;
            return is_numeric($v) ? (float) $v : null;
        }
        if (isset($spec['computed'])) {
            foreach ($computed as $c) {
                if (($c['key'] ?? null) === $spec['computed'] && is_numeric($c['value'])) return (float) $c['value'];
            }
        }
        return null;
    }

    /**
     * Audiogram: one line per ear per test (latest test highlighted). Chart defines
     * 'frequencies' => [250 => ['r' => 'r_250', 'l' => 'l_250'], ...] for air conduction.
     */
    private static function audiogram(array $chart, Collection $rows): array
    {
        $series = [];
        $tests = $rows->values();
        foreach ($tests as $i => $r) {
            $latest = $i === $tests->count() - 1;
            if (!$latest && $i < $tests->count() - 3) continue; // latest + 2 previous for comparison
            foreach (['r' => 'Right', 'l' => 'Left'] as $ear => $earName) {
                $pts = [];
                foreach ($chart['frequencies'] as $hz => $keys) {
                    $v = $r->data[$keys[$ear]] ?? null;
                    if (is_numeric($v)) $pts[] = ['x' => (float) $hz, 'y' => (float) $v, 'date' => $r->recorded_at->format('d M Y')];
                }
                if ($pts) $series[] = ['label' => $earName . ' AC — ' . $r->recorded_at->format('d M Y'), 'ear' => $ear, 'latest' => $latest, 'points' => $pts];
            }
        }
        return $series;
    }
}
