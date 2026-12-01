<?php

namespace App\Integrations\Records;

use App\Models\Tenant\ExternalPatientLink;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\ImportBatch;
use App\Models\Tenant\StagedRecord;
use App\Services\AuditService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Pulls records from an external EMR/EHR into staging, matches patients, and (when the source
 * allows it) imports the confident matches. Everything else waits on the review screen.
 *
 * Must run inside a tenant context: all reads and writes use the 'tenant' connection, and inbox
 * files live under the tenant's own storage folder.
 */
class RecordSyncService
{
    public function __construct(
        private PatientMatcher $matcher,
        private RecordImporter $importer,
        private AuditService $audit,
        private TenantContext $tenant,
    ) {}

    /** Scheduled or "Sync now" run for API and inbox sources. */
    public function sync(ExternalRecordSource $source, string $trigger, ?int $userId = null): ImportBatch
    {
        $started = CarbonImmutable::now();
        $batch = $this->open($source, $trigger, $userId);
        try {
            if ($source->transport === 'fhir_api') {
                $this->stageAll($batch, $source, $this->fromFhirApi($source));
                $source->cursor = $started->subMinutes(5)->toIso8601ZuluString();
            } elseif ($source->transport === 'inbox') {
                $this->syncInbox($batch, $source);
            } else {
                throw new RecordFormatException('This source only accepts manual uploads.');
            }
            return $this->close($batch, $source);
        } catch (\Throwable $e) {
            return $this->fail($batch, $source, $e);
        }
    }

    /** Manual upload from the settings screen. */
    public function ingestFile(ExternalRecordSource $source, string $content, string $fileName, ?int $userId): ImportBatch
    {
        $batch = $this->open($source, 'upload', $userId, $fileName);
        try {
            $this->stageAll($batch, $source, $this->parse($source, $content));
            return $this->close($batch, $source);
        } catch (\Throwable $e) {
            return $this->fail($batch, $source, $e);
        }
    }

    /** @return iterable<Normalised> */
    public function parse(ExternalRecordSource $source, string $content): iterable
    {
        $opts = ['national_id_system' => $source->setting('national_id_system')];
        return match ($source->format) {
            'fhir_r4' => (function () use ($content, $opts) {
                $m = new FhirR4Mapper($opts);
                foreach (FhirR4Mapper::resources($content) as $r) yield from $m->map($r);
            })(),
            'hl7_v2' => (function () use ($content, $opts) {
                $m = new Hl7v2Mapper($opts);
                foreach (Hl7v2Mapper::messages($content) as $msg) yield from $m->map($msg);
            })(),
            'csv' => (new CsvMapper())->map($content),
            default => throw new RecordFormatException('Unknown file format.'),
        };
    }

    private function fromFhirApi(ExternalRecordSource $source): \Generator
    {
        $client = new FhirClient($source);
        $mapper = new FhirR4Mapper(['national_id_system' => $source->setting('national_id_system')]);
        $types = array_values(array_intersect($source->setting('resource_types') ?: FhirR4Mapper::RESOURCE_TYPES, FhirR4Mapper::RESOURCE_TYPES));
        $since = $source->cursor;

        if ($source->setting('fhir_mode') === 'bulk') {
            foreach ($client->bulkExport($types, $since) as $r) yield from $mapper->map($r);
            return;
        }

        // Search mode: changed patients, then clinical data for every patient we know from this source.
        $query = $since ? ['_lastUpdated' => 'gt' . $since] : [];
        parse_str((string) $source->setting('patient_filter'), $extra);
        $patientIds = [];
        if (in_array('Patient', $types, true)) {
            foreach ($client->search('Patient', $query + $extra) as $r) {
                $patientIds[$r['id'] ?? ''] = true;
                yield from $mapper->map($r);
            }
        }
        foreach (ExternalPatientLink::on('tenant')->where('source_id', $source->id)->limit(20000)->pluck('external_id') as $id) {
            $patientIds[$id] = true;
        }
        unset($patientIds['']);

        foreach (array_diff($types, ['Patient']) as $type) {
            foreach (array_keys($patientIds) as $pid) {
                foreach ($client->search($type, ['patient' => $pid] + $query, 20) as $r) yield from $mapper->map($r);
            }
        }
    }

    private function syncInbox(ImportBatch $batch, ExternalRecordSource $source): void
    {
        $inbox = $this->tenant->storagePath($source->inboxPath());
        if (!is_dir($inbox)) { @mkdir($inbox, 0750, true); return; }
        $done = dirname($inbox) . '/processed';
        $bad = dirname($inbox) . '/failed';
        @mkdir($done, 0750, true);
        @mkdir($bad, 0750, true);

        $files = array_filter(glob($inbox . '/*') ?: [], 'is_file');
        sort($files);
        $names = [];
        foreach (array_slice($files, 0, 200) as $path) {
            $name = basename($path);
            $stamp = now()->format('Ymd-His') . '-' . $name;
            try {
                if (filesize($path) > 200 * 1024 * 1024) throw new RecordFormatException("{$name} is larger than 200 MB.");
                $this->stageAll($batch, $source, $this->parse($source, file_get_contents($path)));
                rename($path, $done . '/' . $stamp);
                $names[] = $name;
            } catch (RecordFormatException $e) {
                rename($path, $bad . '/' . $stamp);
                $batch->counts = $this->bump($batch->counts, 'files_failed');
                $batch->error = trim(($batch->error ? $batch->error . "\n" : '') . "{$name}: " . $e->getMessage());
            }
        }
        $batch->file_name = $names ? mb_substr(implode(', ', $names), 0, 255) : null;
        $batch->counts = $this->bump($batch->counts, 'files', count($names));
    }

    /** Stage each record, skipping ones already staged/imported unchanged. */
    private function stageAll(ImportBatch $batch, ExternalRecordSource $source, iterable $records): void
    {
        $counts = $batch->counts ?? [];
        foreach ($records as $n) {
            /** @var Normalised $n */
            $counts['fetched'] = ($counts['fetched'] ?? 0) + 1;
            $hash = $n->hash();
            $ext = mb_substr($n->externalId, 0, 191);
            $seen = StagedRecord::on('tenant')->where('source_id', $source->id)->where('resource_type', $n->resourceType)
                ->where('external_id', $ext)->where('content_hash', $hash)
                ->whereIn('status', ['pending', 'imported', 'duplicate', 'rejected'])->exists();
            if ($seen) { $counts['unchanged'] = ($counts['unchanged'] ?? 0) + 1; continue; }

            $match = ['status' => null, 'patient_id' => null, 'score' => null, 'reason' => null];
            $diff = null;
            if ($n->resourceType === 'patient') {
                $match = $this->matcher->match($source->id, $n->externalPatientId ?? $ext, $n->payload);
                if ($match['patient_id'] && in_array($match['status'], ['matched', 'possible', 'conflict', 'linked'], true)) {
                    $pt = \App\Models\Tenant\Patient::on('tenant')->find($match['patient_id']);
                    $diff = $pt ? ($this->matcher->differences($pt, $n->payload) ?: null) : null;
                }
            }

            $rec = StagedRecord::on('tenant')->create([
                'batch_id' => $batch->id, 'source_id' => $source->id,
                'resource_type' => $n->resourceType, 'external_id' => $ext,
                'external_patient_id' => $n->externalPatientId ? mb_substr($n->externalPatientId, 0, 191) : null,
                'content_hash' => $hash, 'payload' => $n->payload,
                'match_status' => $match['status'], 'matched_patient_id' => $match['patient_id'],
                'match_score' => $match['score'], 'match_reason' => $match['reason'], 'differences' => $diff,
                'status' => 'pending',
            ]);
            $counts['staged'] = ($counts['staged'] ?? 0) + 1;

            if ($source->auto_import) {
                $this->importer->import($rec, null);
                $counts[$rec->status === 'pending' ? 'needs_review' : $rec->status] = ($counts[$rec->status === 'pending' ? 'needs_review' : $rec->status] ?? 0) + 1;
            } else {
                $counts['needs_review'] = ($counts['needs_review'] ?? 0) + 1;
            }
        }
        $batch->counts = $counts;
        $batch->save();
    }

    private function open(ExternalRecordSource $source, string $trigger, ?int $userId, ?string $file = null): ImportBatch
    {
        @set_time_limit(0);
        return ImportBatch::on('tenant')->create([
            'source_id' => $source->id, 'trigger' => $trigger, 'triggered_by' => $userId,
            'status' => 'running', 'file_name' => $file ? mb_substr($file, 0, 255) : null,
            'counts' => [], 'started_at' => now(),
        ]);
    }

    private function close(ImportBatch $batch, ExternalRecordSource $source): ImportBatch
    {
        $pending = StagedRecord::on('tenant')->where('batch_id', $batch->id)->where('status', 'pending')->count();
        $batch->update(['status' => $pending ? 'staged' : 'completed', 'finished_at' => now()]);
        $c = $batch->counts ?? [];
        $source->forceFill([
            'last_sync_at' => now(), 'last_status' => $batch->error ? 'warning' : 'ok',
            'last_message' => sprintf('%d received, %d new or changed, %d imported, %d awaiting review',
                $c['fetched'] ?? 0, $c['staged'] ?? 0, $c['imported'] ?? 0, $pending),
        ])->save();
        $this->audit->logTenant('integration.records_synced', 'import_batch', $batch->id, null,
            ['source_id' => $source->id, 'trigger' => $batch->trigger] + $c);
        return $batch;
    }

    private function fail(ImportBatch $batch, ExternalRecordSource $source, \Throwable $e): ImportBatch
    {
        if (!$e instanceof RecordFormatException) report($e);
        $msg = $e instanceof RecordFormatException ? $e->getMessage() : 'Unexpected error during sync. See the application log.';
        $batch->update(['status' => 'failed', 'error' => mb_substr($msg, 0, 2000), 'finished_at' => now()]);
        $source->forceFill(['last_sync_at' => now(), 'last_status' => 'failed', 'last_message' => mb_substr($msg, 0, 1000)])->save();
        $this->audit->logTenant('integration.records_sync_failed', 'import_batch', $batch->id, null, ['source_id' => $source->id, 'error' => $msg]);
        return $batch;
    }

    private function bump(?array $c, string $k, int $by = 1): array
    {
        $c ??= [];
        $c[$k] = ($c[$k] ?? 0) + $by;
        return $c;
    }
}
