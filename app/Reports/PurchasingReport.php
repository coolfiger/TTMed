<?php

namespace App\Reports;

use Illuminate\Database\Query\Builder;

/**
 * Base for purchasing reports. Anyone who can see purchase orders (purchasing.view)
 * can run them; they read only the current centre's database like every report.
 */
abstract class PurchasingReport extends Report
{
    public function category(): string { return self::PURCHASING; }
    public function permission(): string { return 'purchasing.view'; }
    public function usesSearch(): bool { return true; }

    /** Restrict to rows whose listed columns contain the search text. */
    protected function search(Builder $q, ReportFilters $f, array $columns): Builder
    {
        $like = $f->like();
        if ($like === null) return $q;
        return $q->where(function ($w) use ($columns, $like) {
            foreach ($columns as $c) $w->orWhere($c, 'like', $like);
        });
    }

    protected static function days(?string $from, ?string $to): ?int
    {
        if (!$from || !$to) return null;
        return (int) \Carbon\Carbon::parse($from)->startOfDay()->diffInDays(\Carbon\Carbon::parse($to)->startOfDay(), false);
    }
}
