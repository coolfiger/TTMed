<?php

namespace App\Console\Commands;

use App\Models\Platform\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;

class TenantSeedCommand extends Command
{
    protected $signature   = 'tenant:seed {code : Tenant code} {class : Fully-qualified seeder class}';
    protected $description = 'Run a seeder against a specific tenant database';

    public function handle(TenantDatabaseManager $dbManager, TenantContext $ctx): int
    {
        $code   = $this->argument('code');
        $class  = $this->argument('class');
        $tenant = Tenant::on('platform')->where('code', $code)->first();

        if (!$tenant) {
            $this->error("Tenant '{$code}' not found.");
            return self::FAILURE;
        }

        $dbManager->connect($tenant);
        $ctx->set($tenant);

        $this->info("Seeding {$class} into tenant: {$tenant->name} ({$tenant->code})");

        $seeder = new $class();
        $seeder->setCommand($this);
        $seeder->run();

        $this->info('Done.');
        return self::SUCCESS;
    }
}
