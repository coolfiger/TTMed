<?php

namespace App\Console\Commands;

use App\Labs\StandingOrders;
use App\Models\Platform\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/** Daily: create the scheduled lab orders that standing orders bring due, in every centre. */
class LabStandingOrdersCommand extends Command
{
    protected $signature = 'labs:standing-orders';
    protected $description = 'Create scheduled lab orders from standing orders coming due';

    public function handle(TenantContext $context, TenantDatabaseManager $db): int
    {
        $tenants = Tenant::whereIn('status', ['active', 'trial'])->whereNotNull('database_name')->get();
        foreach ($tenants as $tenant) {
            try {
                $context->set($tenant);
                $db->connect($tenant);
                if (!Schema::connection('tenant')->hasTable('lab_standing_orders')) continue;
                $n = app(StandingOrders::class)->generate();
                if ($n) $this->line("{$tenant->code}: {$n} lab orders created");
            } catch (\Throwable $e) {
                report($e);
                $this->error("{$tenant->code}: " . $e->getMessage());
            }
        }
        return self::SUCCESS;
    }
}
