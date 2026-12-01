<?php

namespace App\Jobs;

use App\Integrations\Scribe\ScribeService;
use App\Models\Platform\Tenant;
use App\Models\Tenant\ScribeSession;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Transcribe + draft one scribe session. Dispatched with dispatchAfterResponse() so it runs in
 * the same PHP process once the doctor's request has returned (no queue worker needed), and it
 * re-binds the tenant explicitly so it can never run against another centre's database.
 */
class ProcessScribeSession implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $timeout = 900;

    public function __construct(public string $tenantUuid, public int $sessionId) {}

    public function handle(TenantContext $context, TenantDatabaseManager $db, ScribeService $scribe): void
    {
        @set_time_limit($this->timeout);
        $tenant = Tenant::where('uuid', $this->tenantUuid)->firstOrFail();
        if ($context->uuid() !== $tenant->uuid) {
            $context->set($tenant);
            $db->connect($tenant);
        }
        $session = ScribeSession::on('tenant')->find($this->sessionId);
        if ($session) $scribe->process($session);
    }
}
