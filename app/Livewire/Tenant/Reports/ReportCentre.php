<?php

namespace App\Livewire\Tenant\Reports;

use App\Reports\Report;
use App\Reports\ReportRegistry;
use App\Services\ReportRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Report centre. Lists only the reports the user's role allows, and runs them through
 * ReportRunner (permission check, filter validation, audit). All data comes from the
 * current centre's own database.
 */
class ReportCentre extends Component
{
    #[Url(as: 'r')] public string $reportKey = '';
    #[Url] public string $preset = 'this_month';
    #[Url] public string $from = '';
    #[Url] public string $to = '';
    #[Url(as: 'branch')] public int $branchId = 0;
    #[Url(as: 'doctor')] public int $doctorId = 0;
    #[Url(as: 'q')] public string $search = '';

    /** Signature of the last audited run, so redraws don't flood the audit log. */
    public string $lastAudited = '';

    public const PRESETS = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'last_week' => 'Last week',
        'this_month' => 'This month', 'last_month' => 'Last month', 'last_30' => 'Last 30 days',
        'this_quarter' => 'This quarter', 'this_year' => 'Year to date', 'last_year' => 'Last year', 'custom' => 'Custom range',
    ];

    public function mount(ReportRunner $runner): void
    {
        $permitted = $runner->permitted($this->user());
        abort_unless($permitted, 403);
        if (!isset($permitted[$this->reportKey])) {
            $this->reportKey = array_key_first($permitted);
        }
        if ($this->preset !== 'custom' || !$this->from || !$this->to) {
            $this->applyPreset($this->preset ?: 'this_month');
        }
    }

    private function user()
    {
        return Auth::guard('tenant')->user();
    }

    public function selectReport(string $key, ReportRunner $runner): void
    {
        if (isset($runner->permitted($this->user())[$key])) {
            $this->reportKey = $key;
            $this->resetValidation();
        }
    }

    public function updatedPreset(string $value): void
    {
        $this->applyPreset($value);
    }

    public function updatedFrom(): void { $this->preset = 'custom'; }
    public function updatedTo(): void { $this->preset = 'custom'; }

    private function applyPreset(string $p): void
    {
        $t = CarbonImmutable::today();
        [$from, $to] = match ($p) {
            'today'        => [$t, $t],
            'yesterday'    => [$t->subDay(), $t->subDay()],
            'this_week'    => [$t->startOfWeek(), $t],
            'last_week'    => [$t->subWeek()->startOfWeek(), $t->subWeek()->endOfWeek()],
            'last_month'   => [$t->subMonthNoOverflow()->startOfMonth(), $t->subMonthNoOverflow()->endOfMonth()],
            'last_30'      => [$t->subDays(29), $t],
            'this_quarter' => [$t->firstOfQuarter(), $t],
            'this_year'    => [$t->startOfYear(), $t],
            'last_year'    => [$t->subYear()->startOfYear(), $t->subYear()->endOfYear()],
            'custom'       => [CarbonImmutable::parse($this->from ?: $t->startOfMonth()), CarbonImmutable::parse($this->to ?: $t)],
            default        => [$t->startOfMonth(), $t],
        };
        $this->preset = array_key_exists($p, self::PRESETS) ? $p : 'this_month';
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    private function query(): array
    {
        return array_filter(['from' => $this->from, 'to' => $this->to, 'branch_id' => $this->branchId ?: null, 'doctor_id' => $this->doctorId ?: null, 'q' => trim($this->search) ?: null]);
    }

    public function render(ReportRunner $runner)
    {
        $user = $this->user();
        $permitted = $runner->permitted($user);
        $report = $permitted[$this->reportKey] ?? null;
        abort_unless($report, 403);

        $result = null; $filters = null; $error = null;
        try {
            $filters = $runner->filters($this->query(), $report);
            $sig = md5($report->key() . json_encode($filters->toArray()));
            $result = $runner->run($user, $report, $filters, 'viewed', $sig !== $this->lastAudited);
            $this->lastAudited = $sig;
        } catch (ValidationException $e) {
            $error = collect($e->errors())->flatten()->first();
        }

        $grouped = [];
        foreach (ReportRegistry::categories() as $cat => $label) {
            $list = array_filter($permitted, fn (Report $r) => $r->category() === $cat);
            if ($list) $grouped[$label] = $list;
        }

        $q = $this->query();
        return view('livewire.tenant.reports.report-centre', [
            'report'    => $report,
            'grouped'   => $grouped,
            'result'    => $result,
            'filters'   => $filters,
            'error'     => $error,
            'runner'    => $runner,
            'branches'  => DB::connection('tenant')->table('branches')->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'is_active']),
            'doctors'   => DB::connection('tenant')->table('doctors')->join('staff_profiles', 'staff_profiles.id', '=', 'doctors.staff_profile_id')
                               ->whereNull('staff_profiles.deleted_at')->orderBy('staff_profiles.last_name')
                               ->get(['doctors.id', 'staff_profiles.first_name', 'staff_profiles.last_name']),
            'printUrl'  => route('tenant.reports.print', $report->key()) . '?' . http_build_query($q),
            'exportUrl' => $user->hasPermission('reports.export') ? route('tenant.reports.export', $report->key()) . '?' . http_build_query($q) : null,
            'presets'   => self::PRESETS,
        ])->layout('layouts.app-workspace');
    }
}
