<?php

namespace App\Console\Commands;

use App\Models\Platform\Tenant;
use App\Models\Tenant\IntegrationConfig;
use App\Models\Tenant\ScribeSession;
use App\Models\Tenant\StagedRecord;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Data minimisation for the integrations:
 *   • AI scribe transcripts and drafts are cleared after the centre's retention period
 *     (default 30 days); stray audio files are deleted after 1 day.
 *   • Staged EMR/EHR payloads that were imported, rejected or duplicates are cleared after 90 days.
 * Metadata (who, when, which consultation) is kept for the audit trail.
 */
class PurgeIntegrationDataCommand extends Command
{
    protected $signature = 'integrations:purge {--tenant= : Only this centre (code)}';

    protected $description = 'Clear expired AI scribe transcripts, audio and staged import payloads';

    public function handle(TenantDatabaseManager $db, TenantContext $context): int
    {
        $tenants = Tenant::whereIn('status', ['active', 'trial'])->whereNotNull('database_name')
            ->when($this->option('tenant'), fn ($q, $c) => $q->where('code', $c))->get();

        foreach ($tenants as $tenant) {
            try {
                $context->set($tenant);
                $db->connect($tenant);
                // API: expired tokens, and request log entries older than the centre keeps them.
                if (Schema::connection('tenant')->hasTable('api_request_logs')) {
                    $keep = max(30, (int) app(\App\Services\CentreSettingsService::class)->get('api.log_days', 365));
                    \Illuminate\Support\Facades\DB::connection('tenant')->table('api_request_logs')->where('created_at', '<', now()->subDays($keep))->delete();
                    \Illuminate\Support\Facades\DB::connection('tenant')->table('api_tokens')->where('expires_at', '<', now()->subDay())->delete();
                }
                if (!Schema::connection('tenant')->hasTable('scribe_sessions')) continue;

                $days = (int) (IntegrationConfig::on('tenant')->where('type', 'ai_scribe')->first()?->setting('retention_days', 30) ?? 30);
                $days = max(1, min(365, $days));

                foreach (ScribeSession::on('tenant')->whereNotNull('audio_path')->where('updated_at', '<', now()->subDay())->get() as $s) {
                    if (is_file($s->audio_path)) @unlink($s->audio_path);
                    $s->update(['audio_path' => null, 'audio_deleted_at' => now()]);
                }
                $scribe = ScribeSession::on('tenant')->whereNull('purged_at')->where('created_at', '<', now()->subDays($days))
                    ->update(['transcript' => null, 'draft' => null, 'purged_at' => now()]);
                $staged = StagedRecord::on('tenant')->whereIn('status', ['imported', 'rejected', 'duplicate'])
                    ->whereNotNull('payload')->where('updated_at', '<', now()->subDays(90))
                    ->update(['payload' => null, 'differences' => null]);

                $this->line("  {$tenant->code}: {$scribe} scribe sessions, {$staged} staged records cleared");
            } catch (\Throwable $e) {
                report($e);
                $this->error("  {$tenant->code}: {$e->getMessage()}");
            }
        }
        return self::SUCCESS;
    }
}
