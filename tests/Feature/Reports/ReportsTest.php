<?php

namespace Tests\Feature\Reports;

use App\Models\Tenant\User;
use App\Reports\ReportRegistry;
use App\Services\ReportRunner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Reports: every report runs, figures add up, permissions and filters are enforced,
 * CSV output is injection-safe, and runs are audited.
 */
class ReportsTest extends TestCase
{
    private int $branchA;
    private int $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $this->branchA = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->branchB = $db->table('branches')->insertGetId(['name' => 'South', 'is_main' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$this->branchA, 10000, 6000], [$this->branchA, 5000, 5000], [$this->branchB, 7000, 0]] as $i => [$b, $total, $paid]) {
            $inv = $db->table('invoices')->insertGetId(['invoice_number' => 'INV-' . $i, 'patient_id' => 1, 'branch_id' => $b, 'status' => $paid >= $total ? 'paid' : 'finalized',
                'subtotal' => $total, 'tax_total' => 0, 'discount' => 0, 'total' => $total, 'amount_paid' => $paid, 'amount_due' => $total - $paid,
                'insurance_portion' => 0, 'patient_portion' => $total, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
            if ($paid) $db->table('payments')->insert(['payment_reference' => 'PAY-' . $i, 'invoice_id' => $inv, 'patient_id' => 1, 'branch_id' => $b, 'payment_method' => $i ? 'linx' : 'cash',
                'amount' => $paid, 'collected_by' => 1, 'voided' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        // A cancelled invoice must not count as revenue.
        $db->table('invoices')->insert(['invoice_number' => 'INV-X', 'patient_id' => 1, 'branch_id' => $this->branchA, 'status' => 'cancelled', 'subtotal' => 99900, 'tax_total' => 0, 'discount' => 0,
            'total' => 99900, 'amount_paid' => 0, 'amount_due' => 0, 'insurance_portion' => 0, 'patient_portion' => 0, 'created_by' => 1, 'cancelled_at' => now(), 'cancellation_reason' => '=HYPERLINK("http://evil")',
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(array $permissions): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'reports']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Tester', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($u->id)->byDefault();
        return $u->fresh();
    }

    private function runner(): ReportRunner
    {
        return app(ReportRunner::class);
    }

    public function test_every_report_runs_for_all_branches_and_one_branch(): void
    {
        $user = $this->user(['reports.financial', 'reports.operational', 'reports.clinical', 'purchasing.view']);
        $this->assertCount(30, ReportRegistry::all());
        foreach (ReportRegistry::all() as $report) {
            foreach ([[], ['branch_id' => $this->branchA]] as $in) {
                $result = $this->runner()->run($user, $report, $this->runner()->filters($in, $report));
                $this->assertIsArray($result['rows'], $report->key());
                foreach ($result['columns'] as $col) $this->assertArrayHasKey('label', $col);
            }
        }
    }

    public function test_revenue_figures_add_up_and_respect_branch_filter(): void
    {
        $user = $this->user(['reports.financial']);
        $r = ReportRegistry::find('revenue_summary');
        $all = collect($this->runner()->run($user, $r, $this->runner()->filters([], $r))['cards'])->keyBy('label');
        $this->assertSame(22000, $all['Invoiced']['value']);   // cancelled 999.00 excluded
        $this->assertSame(11000, $all['Collected']['value']);
        $this->assertSame(11000, $all['Still outstanding']['value']);
        $main = collect($this->runner()->run($user, $r, $this->runner()->filters(['branch_id' => $this->branchA], $r))['cards'])->keyBy('label');
        $this->assertSame(15000, $main['Invoiced']['value']);
        $this->assertSame(11000, $main['Collected']['value']);
    }

    public function test_permissions_are_enforced_per_report_category(): void
    {
        $doctor = $this->user(['reports.clinical']);
        $this->assertSame(['clinical'], array_values(array_unique(array_map(fn ($r) => $r->category(), $this->runner()->permitted($doctor)))));
        $this->expectException(HttpException::class);
        $r = ReportRegistry::find('revenue_summary');
        $this->runner()->run($doctor, $r, $this->runner()->filters([], $r));
    }

    public function test_export_needs_export_permission(): void
    {
        $user = $this->user(['reports.financial']);
        $r = ReportRegistry::find('revenue_summary');
        $this->expectException(HttpException::class);
        $this->runner()->run($user, $r, $this->runner()->filters([], $r), 'exported');
    }

    public function test_user_without_report_permissions_sees_nothing(): void
    {
        $this->assertSame([], $this->runner()->permitted($this->user(['patients.view'])));
    }

    public function test_unknown_branch_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->runner()->filters(['branch_id' => 999999], ReportRegistry::find('revenue_summary'));
    }

    public function test_bad_dates_and_huge_ranges_are_rejected(): void
    {
        $r = ReportRegistry::find('visits_summary');
        foreach ([['from' => '2026-13-40'], ['from' => 'yesterday'], ['from' => '2020-01-01', 'to' => '2026-01-01']] as $in) {
            try { $this->runner()->filters($in, $r); $this->fail('Accepted ' . json_encode($in)); }
            catch (ValidationException) { $this->assertTrue(true); }
        }
    }

    public function test_csv_neutralises_formulas_and_is_audited(): void
    {
        $user = $this->user(['reports.financial', 'reports.export']);
        $r = ReportRegistry::find('cancellations');
        $f = $this->runner()->filters([], $r);
        $csv = $this->runner()->csv($r, $this->runner()->run($user, $r, $f, 'exported'), $f, $user);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'report.exported')->exists());
    }
}
