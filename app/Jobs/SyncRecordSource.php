<?php

namespace App\Jobs;

use App\Integrations\Records\RecordSyncService;
use App\Models\Platform\Tenant;
use App\Models\Tenant\ExternalRecordSource;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** "Sync now" from settings; runs after the response, bound explicitly to the caller's centre. */
class SyncRecordSource implements ShouldQueue
{
    use Dispatchable;

    public int $timeout = 3600;

    public function __construct(public string $tenantUuid, public int $sourceId, public ?int $userId) {}

    public function handle(TenantContext $context, TenantDatabaseManager $db, RecordSyncService $sync): void
    {
        @set_time_limit($this->timeout);
        $tenant = Tenant::where('uuid', $this->tenantUuid)->firstOrFail();
        if ($context->uuid() !== $tenant->uuid) {
            $context->set($tenant);
            $db->connect($tenant);
        }
        $source = ExternalRecordSource::on('tenant')->where('is_active', true)->find($this->sourceId);
        if ($source && \App\Integrations\Modules::enabled($source->kind . '_import')) {
            $sync->sync($source, 'manual', $this->userId);
        }
    }
}
