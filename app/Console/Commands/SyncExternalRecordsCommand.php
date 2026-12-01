<?php

namespace App\Console\Commands;

use App\Integrations\Records\RecordSyncService;
use App\Models\Platform\Tenant;
use App\Models\Tenant\ExternalRecordSource;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;

/**
 * Nightly EMR/EHR pull. Iterates centres one at a time; each centre's sources run against that
 * centre's own database and storage only.
 */
class SyncExternalRecordsCommand extends Command
{
    protected $signature = 'integrations:sync-records
                            {--tenant= : Only this centre (code)}
                            {--source= : Only this source id (requires --tenant)}
                            {--all : Include sources with nightly sync switched off}';

    protected $description = 'Pull EMR/EHR records into staging and import confident matches';

    public function handle(TenantDatabaseManager $db, TenantContext $context): int
    {
        $tenants = Tenant::whereIn('status', ['active', 'trial'])->whereNotNull('database_name')
            ->when($this->option('tenant'), fn ($q, $c) => $q->where('code', $c))->get();

        foreach ($tenants as $tenant) {
            try {
                $context->set($tenant);
                $db->connect($tenant);
                if (!\Illuminate\Support\Facades\Schema::connection('tenant')->hasTable('external_record_sources')) continue;

                $kinds = array_values(array_filter(['emr', 'ehr'], fn ($k) => \App\Integrations\Modules::enabled($k . '_import')));
                if (!$kinds) continue;

                $sources = ExternalRecordSource::on('tenant')->where('is_active', true)->whereIn('kind', $kinds)
                    ->whereIn('transport', ['fhir_api', 'inbox'])
                    ->when(!$this->option('all') && !$this->option('source'), fn ($q) => $q->where('nightly_sync', true))
                    ->when($this->option('source'), fn ($q, $id) => $q->whereKey($id))
                    ->get();

                foreach ($sources as $source) {
                    $batch = app(RecordSyncService::class)->sync($source, 'nightly');
                    $this->line(sprintf('  %s · %s #%d → %s%s', $tenant->code, $source->name, $batch->id, $batch->status,
                        $batch->error ? ' (' . strtok($batch->error, "\n") . ')' : ''));
                }
            } catch (\Throwable $e) {
                report($e);
                $this->error("  {$tenant->code}: {$e->getMessage()}");
            }
        }
        return self::SUCCESS;
    }
}
