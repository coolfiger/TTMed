<?php

namespace App\Reports;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A report definition. Reports only ever read from the current centre's own database
 * (the "tenant" connection, selected by the request's subdomain). No report accepts a
 * centre identifier, so one centre can never query another's data.
 *
 * run() returns:
 *   cards   => [['label' => , 'value' => , 'hint' => ?, 'level' => normal|warn|alert]]
 *   columns => [key => ['label' => , 'type' => text|int|money|percent|date|datetime|minutes]]
 *   rows    => [[key => value, ...]]
 *   chart   => ?['type' => bar|line, 'labels' => [], 'series' => [['label' => , 'data' => []]], 'money' => bool]
 *   notes   => [string]
 */
abstract class Report
{
    public const FINANCIAL   = 'financial';
    public const OPERATIONAL = 'operational';
    public const CLINICAL    = 'clinical';
    public const PURCHASING  = 'purchasing';

    abstract public function key(): string;
    abstract public function title(): string;
    abstract public function category(): string;
    abstract public function description(): string;
    abstract public function run(ReportFilters $f): array;

    /** Permission needed to view this report. */
    public function permission(): string
    {
        return 'reports.' . $this->category();
    }

    public function usesDateRange(): bool { return true; }
    public function usesBranch(): bool { return true; }
    public function usesDoctor(): bool { return false; }
    public function usesSearch(): bool { return false; }
    public function searchHint(): string { return 'Search'; }

    /** True when the output lists individual patients by name or number. */
    public function identifiesPatients(): bool { return false; }

    // ── Helpers ─────────────────────────────────────────────────────

    protected function db(): Connection
    {
        return DB::connection('tenant');
    }

    /** Apply the branch filter to a query on the given column. */
    protected function branch(Builder $q, ReportFilters $f, string $column): Builder
    {
        return $f->branchId ? $q->where($column, $f->branchId) : $q;
    }

    protected function doctor(Builder $q, ReportFilters $f, string $column): Builder
    {
        return $f->doctorId ? $q->where($column, $f->doctorId) : $q;
    }

    /** Date-only column within range. */
    protected function onDates(Builder $q, ReportFilters $f, string $column): Builder
    {
        return $q->whereBetween($column, [$f->from->toDateString(), $f->to->toDateString()]);
    }

    /** Timestamp column within range (inclusive of the whole last day). */
    protected function between(Builder $q, ReportFilters $f, string $column): Builder
    {
        return $q->whereBetween($column, [$f->start(), $f->end()]);
    }

    /** SQL expression for the calendar date of a timestamp (MySQL and SQLite). */
    protected function dateExpr(string $column): string
    {
        return "DATE($column)";
    }

    /** SQL expression for minutes between two timestamps (MySQL and SQLite). */
    protected function minutesExpr(string $start, string $end): string
    {
        return $this->db()->getDriverName() === 'sqlite'
            ? "((julianday($end) - julianday($start)) * 1440)"
            : "TIMESTAMPDIFF(MINUTE, $start, $end)";
    }

    /** "Dr. First Last" for a doctors.id column, via staff_profiles. */
    protected function doctorNames(): array
    {
        return $this->db()->table('doctors')
            ->join('staff_profiles', 'staff_profiles.id', '=', 'doctors.staff_profile_id')
            ->get(['doctors.id', 'staff_profiles.first_name', 'staff_profiles.last_name'])
            ->mapWithKeys(fn ($d) => [$d->id => 'Dr. ' . trim($d->first_name . ' ' . $d->last_name)])
            ->all();
    }

    /** Display name for users.id values. */
    protected function userNames(): array
    {
        return $this->db()->table('users')->pluck('name', 'id')->all();
    }

    protected static function label(?string $value): string
    {
        if ($value === null || $value === '') return '—';
        return ucwords(str_replace('_', ' ', $value));
    }

    protected static function card(string $label, $value, ?string $hint = null, string $level = 'normal', string $type = 'int'): array
    {
        return compact('label', 'value', 'hint', 'level', 'type');
    }

    /** Fill every date in the range with zero so charts show gaps. */
    protected static function dailySeries(ReportFilters $f, array $byDate): array
    {
        $labels = []; $data = [];
        for ($d = $f->from; $d->lte($f->to); $d = $d->addDay()) {
            $labels[] = $d->format('d M');
            $data[] = $byDate[$d->toDateString()] ?? 0;
        }
        return [$labels, $data];
    }
}
