<?php

namespace App\Console\Commands;

use App\Models\Platform\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Database\Seeders\DemoFeatureSeeder;
use Illuminate\Console\Command;

/** Adds demo data for the newer features to an existing demo centre, without wiping anything. */
class TenantDemoExtrasCommand extends Command
{
    protected $signature   = 'tenant:demo-extras {code : Tenant code, e.g. shiva} {--force : Add again even if already loaded}';
    protected $description = 'Add demo data for newer features (patient IDs, photos, medical background, visit charges, files) to a demo centre';

    public function handle(TenantDatabaseManager $dbManager, TenantContext $ctx): int
    {
        $tenant = Tenant::on('platform')->where('code', $this->argument('code'))->first();
        if (!$tenant) {
            $this->error("Tenant '{$this->argument('code')}' not found.");
            return self::FAILURE;
        }
        if (app()->isProduction() && !str_contains(strtolower($tenant->name . ' ' . $tenant->code), 'demo')
            && !$this->confirm("{$tenant->name} does not look like a demo centre. Add fictional demo patients' data to it?", false)) {
            return self::FAILURE;
        }
        $dbManager->connect($tenant);
        $ctx->set($tenant);
        $this->info("Adding feature demo data to {$tenant->name} ({$tenant->code})…");
        $seeder = new DemoFeatureSeeder((bool) $this->option('force'));
        $seeder->setCommand($this);
        $seeder->run();
        $this->info('Done.');
        return self::SUCCESS;
    }
}
