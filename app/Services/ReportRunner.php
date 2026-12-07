<?php

namespace App\Services;

use App\Models\Tenant\User;
use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Single entry point for running reports (screen, print and CSV export), so the same
 * rules apply everywhere:
 *  - the user must hold the report's permission (reports.financial / .operational / .clinical),
 *    and reports.export to download
 *  - filters are validated: the branch and doctor must exist in the current centre's database,
 *    dates are parsed strictly and the range is capped
 *  - every view, print and export is written to the audit log with its filters
 * Reports read only from the current centre's own database.
 */
class ReportRunner
{
    public const MAX_RANGE_DAYS = 731;

    public function __construct(private AuditService $audit, private CentreSettingsService $settings) {}

    /** @return array<string, Report> reports this user may view */
    public function permitted(?User $user): array
    {
        if (!$user || !$user->is_active) return [];
        return array_filter(ReportRegistry::all(), fn (Report $r) => $user->hasPermission($r->permission()));
    }

    public function canAccessReports(?User $user): bool
    {
        return (bool) $this->permitted($user);
    }

    public function authorize(?User $user, Report $report, bool $export = false): void
    {
        if (!$user || !$user->is_active || !$user->hasPermission($report->permission())) {
            throw new HttpException(403, 'You do not have permission to view this report.');
        }
        if ($export && !$user->hasPermission('reports.export')) {
            throw new HttpException(403, 'You do not have permission to export reports.');
        }
    }

    public function filters(array $input, Report $report): ReportFilters
    {
        $parse = function ($v, $default) {
            if (!$v) return $default;
            $v = (string) $v;
            try {
                $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? CarbonImmutable::createFromFormat('Y-m-d', $v) : null;
            } catch (\Throwable) {
                $d = null;
            }
            if (!$d || $d->format('Y-m-d') !== $v) {
                throw ValidationException::withMessages(['date' => 'Dates must be in YYYY-MM-DD format.']);
            }
            return $d->startOfDay();
        };
        $from = $parse($input['from'] ?? null, CarbonImmutable::today()->startOfMonth());
        $to   = $parse($input['to'] ?? null, CarbonImmutable::today());
        if ($from->gt($to)) [$from, $to] = [$to, $from];
        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['date' => 'Reports can cover at most two years at a time.']);
        }

        $branchId = null; $branchName = null;
        if ($report->usesBranch() && !empty($input['branch_id'])) {
            $branch = DB::connection('tenant')->table('branches')->where('id', (int) $input['branch_id'])->first(['id', 'name']);
            if (!$branch) {
                throw ValidationException::withMessages(['branch_id' => 'Unknown branch.']);
            }
            [$branchId, $branchName] = [(int) $branch->id, $branch->name];
        }

        $doctorId = null;
        if ($report->usesDoctor() && !empty($input['doctor_id'])) {
            $doctorId = (int) $input['doctor_id'];
            if (!DB::connection('tenant')->table('doctors')->where('id', $doctorId)->exists()) {
                throw ValidationException::withMessages(['doctor_id' => 'Unknown doctor.']);
            }
        }

        $search = null;
        if ($report->usesSearch() && isset($input['q']) && is_string($input['q'])) {
            $search = mb_substr(trim($input['q']), 0, 100) ?: null;
        }

        return new ReportFilters($from, $to, $branchId, $branchName, $doctorId, $search);
    }

    /** Run a report for a user and audit it. $action: viewed | printed | exported */
    public function run(User $user, Report $report, ReportFilters $filters, string $action = 'viewed', bool $audit = true): array
    {
        $this->authorize($user, $report, $action === 'exported');
        $result = $report->run($filters) + ['cards' => [], 'columns' => [], 'rows' => [], 'chart' => null, 'notes' => []];

        if ($audit) $this->audit->logTenant(
            'report.' . $action,
            'report',
            null,
            null,
            ['report' => $report->key(), 'filters' => $filters->toArray(), 'rows' => count($result['rows'])],
            ucfirst($action) . ' report: ' . $report->title()
        );

        return $result;
    }

    // ── Output helpers ───────────────────────────────────────────────

    public function centreName(): string
    {
        return app(TenantContext::class)->get()?->name ?? 'Medical Centre';
    }

    public function currency(): string
    {
        return (string) $this->settings->get('currency', 'TTD');
    }

    /** Format a cell for display/CSV according to its column type. Money is stored in cents. */
    public function format($value, string $type, bool $forCsv = false): string
    {
        if ($value === null || $value === '') return $forCsv ? '' : '—';
        return match ($type) {
            'money'   => ($forCsv ? '' : '$') . number_format(((int) $value) / 100, 2, '.', $forCsv ? '' : ','),
            'int'     => $forCsv ? (string) (int) $value : number_format((int) $value),
            'decimal' => number_format((float) $value, 1, '.', $forCsv ? '' : ','),
            'percent' => number_format((float) $value, 1) . '%',
            'minutes' => $forCsv ? (string) round((float) $value) : self::minutes((float) $value),
            'date'    => $forCsv ? (string) $value : \Carbon\Carbon::parse($value)->format('d M Y'),
            'datetime'=> $forCsv ? (string) $value : \Carbon\Carbon::parse($value)->format('d M Y H:i'),
            default   => (string) $value,
        };
    }

    /**
     * Totals row for summable columns (counts and money). Columns that can't be added up
     * across rows — unique patients, ages, levels — are left blank. Returns null if nothing sums.
     */
    public function totals(array $result): ?array
    {
        $skip = ['patients', 'age', 'reorder_level', 'reorder_qty', 'dose'];
        $totals = [];
        foreach ($result['columns'] as $k => $c) {
            if (in_array($c['type'] ?? 'text', ['int', 'money'], true) && !in_array($k, $skip, true) && ($c['total'] ?? true)) {
                $totals[$k] = array_sum(array_map(fn ($r) => (int) ($r[$k] ?? 0), $result['rows']));
            }
        }
        return $totals && count($result['rows']) > 1 ? $totals : null;
    }

    private static function minutes(float $m): string
    {
        $m = (int) round($m);
        return $m >= 60 ? intdiv($m, 60) . ' h ' . ($m % 60) . ' min' : $m . ' min';
    }

    /**
     * CSV with a title block. Cells that a spreadsheet would treat as a formula are prefixed
     * with an apostrophe (CSV/formula injection protection).
     */
    public function csv(Report $report, array $result, ReportFilters $filters, User $user): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows accents and symbols correctly
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($v) ? "'" . $v : $v;

        fputcsv($out, [$this->centreName() . ' — ' . $report->title()]);
        fputcsv($out, ['Period', $filters->label()]);
        fputcsv($out, ['Generated', now()->format('d M Y H:i') . ' by ' . $user->name]);
        if (in_array('money', array_column($result['columns'], 'type'), true)) {
            fputcsv($out, ['Amounts in', $this->currency()]);
        }
        fputcsv($out, []);
        foreach ($result['cards'] as $c) {
            fputcsv($out, array_map($safe, [$c['label'], $this->format($c['value'], $c['type'] ?? 'int', true)]));
        }
        if ($result['cards']) fputcsv($out, []);

        fputcsv($out, array_map($safe, array_column($result['columns'], 'label')));
        foreach ($result['rows'] as $row) {
            $line = [];
            foreach ($result['columns'] as $key => $col) {
                $line[] = $safe($this->format($row[$key] ?? null, $col['type'] ?? 'text', true));
            }
            fputcsv($out, $line);
        }
        rewind($out);
        return stream_get_contents($out);
    }
}
