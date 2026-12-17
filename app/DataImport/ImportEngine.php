<?php

namespace App\DataImport;

use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataImportProfile;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\DataMigration;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * Runs spreadsheet imports in four steps:
 *   1. upload   the file is read and every row stored as it was (nothing checked yet)
 *   2. match    the person confirms which file column feeds which TTMed field
 *   3. check    each row is cleaned and compared with TTMed (still nothing written)
 *   4. import   rows marked ready, plus decided rows, are written one by one
 * Steps 3 and 4 run in small chunks driven by the browser, so a large file never times out
 * and the screen shows progress. A chunk is claimed by moving the cursor first, so two open
 * tabs can never process the same rows twice.
 */
class ImportEngine
{
    public const CHUNK = 150;

    public function __construct(private AuditService $audit) {}

    public function start(User $user, string $typeKey, string $path, string $fileName, ?string $sourceName = null, ?DataMigration $migration = null): DataImport
    {
        $this->require($user, 'data.import');
        $type = ImportTypes::get($typeKey);
        if (!ImportTypes::allowed($user, $type)) throw new ImportException('You do not have permission for this kind of import.');
        if ($migration) {
            if (!$migration->isOpen()) throw new ImportException('This migration is closed.');
            if (!in_array($type->key(), $migration->stepTypes(), true)) throw new ImportException('That kind of data is not part of this migration.');
            $sourceName = $migration->source_name;
        }

        $sheet = (new SpreadsheetReader())->read($path, $fileName);
        $options = ['date_order' => 'dmy'];
        foreach ($type->settings() as $k => [, , $default]) $options[$k] = $default;

        // A file from a system we have imported from before is matched the way the person matched it last time.
        $sourceName = Values::text($sourceName, 120);
        [$mapping, $fromProfile] = $this->mappingFor($type, $sheet['headers'], $sourceName);
        if ($fromProfile) $options = array_merge($options, array_intersect_key($fromProfile->options ?? [], array_flip(['date_order', 'existing_history'])));

        return DB::connection('tenant')->transaction(function () use ($user, $type, $sheet, $fileName, $sourceName, $options, $mapping, $fromProfile, $migration) {
            $imp = DataImport::create([
                'type' => $type->key(), 'status' => 'mapping', 'file_name' => mb_substr($fileName, 0, 255),
                'source_name' => $type->usesSource() ? ($sourceName ?? 'Previous system') : $sourceName,
                'headers' => $sheet['headers'], 'mapping' => $mapping, 'options' => $options + ['profile_used' => (bool) $fromProfile],
                'total_rows' => count($sheet['rows']), 'created_by' => $user->id, 'migration_id' => $migration?->id,
            ]);
            $now = now();
            foreach (array_chunk($sheet['rows'], 500, true) as $chunk) {
                $insert = [];
                foreach ($chunk as $line => $raw) {
                    $insert[] = ['import_id' => $imp->id, 'line' => $line, 'raw' => json_encode($raw, JSON_UNESCAPED_UNICODE), 'status' => 'new', 'created_at' => $now, 'updated_at' => $now];
                }
                DataImportRow::insert($insert);
            }
            $this->recount($imp);
            $this->audit->logTenant('data_import.uploaded', 'data_import', $imp->id, null,
                ['type' => $type->key(), 'file' => $imp->file_name, 'rows' => $imp->total_rows, 'migration_id' => $migration?->id]);
            return $imp;
        });
    }

    /** @return array{0: array, 1: ?DataImportProfile} the saved matching for this source and type where it fits, then automatic matching */
    public function mappingFor(ImportType $type, array $headers, ?string $sourceName): array
    {
        $auto = $this->autoMap($type, $headers);
        $key = DataImportProfile::keyFor($sourceName);
        $profile = $key ? DataImportProfile::where('source_key', $key)->where('type', $type->key())->first() : null;
        if (!$profile) return [$auto, null];
        $columns = $type->columns();
        $map = [];
        foreach ($profile->mapping ?? [] as $field => $header) {
            if (isset($columns[$field]) && in_array($header, $headers, true)) $map[$field] = $header;
        }
        if (!$map) return [$auto, null];
        foreach ($auto as $field => $header) {
            if (!isset($map[$field]) && !in_array($header, $map, true)) $map[$field] = $header;
        }
        return [$map, $profile];
    }

    /** Matches file headers to fields by name and the type's known alternative names. */
    public function autoMap(ImportType $type, array $headers): array
    {
        // "Chart No", "Chart #", "chart_num" and "Chart Number" all become chart_number.
        $norm = function (string $s) {
            $s = str_replace('#', ' number', mb_strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s));
            $s = trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
            return preg_replace('/(^|_)(no|num|nbr|nr)$/', '$1number', $s);
        };
        $byNorm = [];
        foreach ($headers as $h) $byNorm[$norm($h)] ??= $h;
        $used = [];
        $map = [];
        // Exact field names first, so "phone" is not taken by an alias before the "phone" field sees it.
        foreach ([false, true] as $aliases) {
            foreach ($type->columns() as $field => [$label, , , , $alt]) {
                if (isset($map[$field])) continue;
                $names = $aliases ? array_merge([$norm($label)], $alt) : [$field];
                foreach ($names as $n) {
                    $h = $byNorm[$n] ?? null;
                    if ($h !== null && !isset($used[$h])) { $map[$field] = $h; $used[$h] = true; break; }
                }
            }
        }
        return $map;
    }

    /** Saves the column matching and settings, then starts checking rows. */
    public function configure(DataImport $imp, User $user, array $mapping, array $options): DataImport
    {
        $type = $this->authorise($imp, $user);
        if (!in_array($imp->status, ['mapping', 'review'], true)) throw new ImportException('This import can no longer be changed.');

        $columns = $type->columns();
        $clean = [];
        foreach ($mapping as $field => $header) {
            if (!isset($columns[$field]) || $header === '' || $header === null) continue;
            if (!in_array($header, $imp->headers ?? [], true)) throw new ImportException('Unknown column chosen.');
            $clean[$field] = $header;
        }
        $missing = collect($columns)->filter(fn ($c, $f) => $c[1] && !isset($clean[$f]))->map(fn ($c) => $c[0])->values();
        if ($missing->isNotEmpty()) throw new ImportException('Choose a column for: ' . $missing->implode(', ') . '.');
        foreach ($type->requiredAny() as $g) {
            if (!array_intersect($g['fields'], array_keys($clean))) throw new ImportException($g['message']);
        }
        if (count(array_unique($clean)) !== count($clean)) throw new ImportException('Each file column can only feed one TTMed field.');

        $opts = ['date_order' => in_array($options['date_order'] ?? 'dmy', ['dmy', 'mdy'], true) ? ($options['date_order'] ?? 'dmy') : 'dmy'];
        foreach ($type->settings() as $k => [$label, $choices, $default]) {
            $v = $options[$k] ?? $default;
            if ($choices !== null && !array_key_exists($v, $choices)) throw new ImportException("Choose an option for: {$label}.");
            $opts[$k] = $v;
        }

        // A file in a guided migration always belongs to that migration's previous system.
        if ($imp->migration_id) $options['source_name'] = $imp->source_name;

        $sourceId = null;
        if ($type->usesSource()) {
            $name = Values::text($options['source_name'] ?? $imp->source_name, 120) ?? 'Previous system';
            $source = ExternalRecordSource::on('tenant')->where('kind', 'import')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
                ?? ExternalRecordSource::on('tenant')->create(['kind' => 'import', 'name' => $name, 'format' => 'csv', 'transport' => 'upload',
                    'is_active' => false, 'nightly_sync' => false, 'auto_import' => false, 'created_by' => $user->id]);
            $sourceId = $source->id;
            $imp->source_name = $source->name;
        }

        $opts['profile_used'] = (bool) $imp->option('profile_used');
        DB::connection('tenant')->transaction(function () use ($imp, $clean, $opts, $sourceId, $user) {
            $imp->update(['mapping' => $clean, 'options' => $opts, 'source_id' => $sourceId, 'status' => 'checking', 'cursor' => 0, 'error' => null]);
            if ($key = DataImportProfile::keyFor($imp->source_name)) {
                DataImportProfile::updateOrCreate(['source_key' => $key, 'type' => $imp->type], [
                    'mapping' => $clean, 'updated_by' => $user->id,
                    'options' => array_intersect_key($opts, array_flip(['date_order', 'existing_history'])),
                ]);
            }
            DataImportRow::where('import_id', $imp->id)->update(['status' => 'new', 'data' => null, 'decision_type' => null, 'decision' => null,
                'candidates' => null, 'patient_id' => null, 'target_id' => null, 'dedupe_key' => null, 'message' => null, 'decided_by' => null]);
        });
        $this->recount($imp);
        return $imp;
    }

    /** Checks or imports the next chunk. Safe to call repeatedly; does nothing once finished. */
    public function step(DataImport $imp, User $user, int $limit = self::CHUNK): DataImport
    {
        $imp->refresh();
        if (!in_array($imp->status, ['checking', 'importing'], true)) return $imp;
        $type = $this->authorise($imp, $user);

        $q = DataImportRow::where('import_id', $imp->id)->where('id', '>', $imp->cursor)->orderBy('id');
        if ($imp->status === 'importing') $q->whereIn('status', ['ready', 'decide', 'duplicate']);
        $ids = $q->limit($limit)->pluck('id');

        if ($ids->isEmpty()) {
            $this->finishStep($imp, $user);
            return $imp->refresh();
        }
        // Claim the chunk: only one request can move the cursor from where it is now.
        $claimed = DataImport::whereKey($imp->id)->where('cursor', $imp->cursor)->where('status', $imp->status)->update(['cursor' => $ids->last()]);
        if (!$claimed) return $imp->refresh();

        $ctx = new ImportContext($imp, $user, $imp->source_id ? ExternalRecordSource::withTrashed()->find($imp->source_id) : null);
        foreach (DataImportRow::whereIn('id', $ids)->orderBy('id')->get() as $row) {
            $imp->status === 'checking' ? $this->checkRow($row, $type, $ctx) : $this->commitRow($row, $type, $ctx);
        }
        $this->recount($imp);
        return $imp->refresh();
    }

    private function finishStep(DataImport $imp, User $user): void
    {
        if ($imp->status === 'checking') {
            $imp->update(['status' => 'review', 'checked_at' => now(), 'cursor' => 0]);
            $this->recount($imp);
            return;
        }
        $imp->update(['status' => 'completed', 'finished_at' => now(), 'finished_by' => $user->id]);
        $this->recount($imp);
        $this->audit->logTenant('data_import.completed', 'data_import', $imp->id, null, ['type' => $imp->type, 'counts' => $imp->counts]);
    }

    private function checkRow(DataImportRow $row, ImportType $type, ImportContext $ctx): void
    {
        $row->fill(['status' => 'new', 'data' => null, 'decision_type' => null, 'decision' => null, 'candidates' => null,
            'patient_id' => null, 'target_id' => null, 'dedupe_key' => null, 'message' => null]);
        try {
            $in = [];
            foreach ($ctx->import->mapping ?? [] as $field => $header) {
                $in[$field] = trim((string) (($row->raw ?? [])[$header] ?? ''));
            }
            foreach ($type->columns() as $field => [$label, $required]) {
                if ($required && ($in[$field] ?? '') === '') throw new RowError("{$label} is required.");
            }
            foreach ($type->requiredAny() as $g) {
                if (!array_filter(array_map(fn ($f) => $in[$f] ?? '', $g['fields']), fn ($v) => $v !== '')) throw new RowError($g['message']);
            }
            $type->check($in, $row, $ctx);
        } catch (RowError $e) {
            $row->status = 'error';
            $row->message = mb_substr($e->getMessage(), 0, 500);
        } catch (\Throwable $e) {
            report($e);
            $row->status = 'error';
            $row->message = 'This row could not be checked. Contact support if it keeps happening.';
        }
        $row->save();
    }

    private function commitRow(DataImportRow $row, ImportType $type, ImportContext $ctx): void
    {
        if ($row->status === 'decide' && $row->decision === null) {
            $row->update(['status' => 'skipped', 'message' => 'Skipped: no decision was made. ' . $row->message]);
            return;
        }
        if ($row->status === 'decide' && $row->decision === 'skip') {
            $row->update(['status' => 'skipped', 'message' => 'Skipped by choice. ' . $row->message]);
            return;
        }
        try {
            DB::connection('tenant')->transaction(fn () => $type->commit($row, $ctx));
        } catch (RowError $e) {
            $row->status = 'failed';
            $row->message = mb_substr($e->getMessage(), 0, 500);
        } catch (\Throwable $e) {
            report($e);
            $row->status = 'failed';
            $row->message = 'This row could not be imported. Nothing from it was saved.';
        }
        if (in_array($row->status, ['ready', 'decide'], true)) $row->status = 'failed'; // a type that wrote nothing and said nothing
        $row->save();
    }

    public function beginImport(DataImport $imp, User $user): DataImport
    {
        $this->authorise($imp, $user);
        if ($imp->status !== 'review') throw new ImportException('Check the rows before importing.');
        if ($imp->count('ready') + $imp->count('decide') + $imp->count('duplicate') === 0) throw new ImportException('There is nothing to import.');
        $imp->update(['status' => 'importing', 'cursor' => 0, 'started_at' => now()]);
        $this->audit->logTenant('data_import.started', 'data_import', $imp->id, null, ['type' => $imp->type, 'counts' => $imp->counts]);
        return $imp;
    }

    /**
     * @param int[] $rowIds
     * @param ?int  $targetId for "link": one of the row's candidate patients
     */
    public function decide(DataImport $imp, User $user, array $rowIds, string $decision, ?int $targetId = null): int
    {
        $type = $this->authorise($imp, $user);
        if ($imp->status !== 'review') throw new ImportException('Decisions can only be made before importing.');
        $n = 0;
        foreach (DataImportRow::where('import_id', $imp->id)->where('status', 'decide')->whereIn('id', $rowIds)->get() as $row) {
            if (!array_key_exists($decision, $type->decisions($row))) continue;
            $target = null;
            if ($decision === 'link') {
                $ids = collect($row->candidates ?? [])->pluck('id')->map(fn ($i) => (int) $i);
                $target = $targetId ?? ($ids->count() === 1 ? $ids->first() : null);
                if (!$target || !$ids->contains($target)) continue;
            }
            $row->update(['decision' => $decision, 'target_id' => $target ?? ($decision === 'link' ? null : $row->target_id), 'decided_by' => $user->id]);
            $n++;
        }
        $this->recount($imp);
        return $n;
    }

    /** Applies a decision to every undecided row matching a filter (all, or one patient's rows). */
    public function decideAll(DataImport $imp, User $user, string $decision, ?int $patientId = null, bool $weakOnly = false): int
    {
        $q = DataImportRow::where('import_id', $imp->id)->where('status', 'decide')->whereNull('decision');
        if ($patientId) $q->where('patient_id', $patientId);
        $rows = $q->get(['id', 'candidates']);
        if ($weakOnly) {
            // Matched only on details families and colleagues share: phone, email, similar first name.
            $weak = ['Same phone number', 'Same email', 'Similar name'];
            $rows = $rows->filter(fn ($r) => $r->candidates && collect($r->candidates)->every(fn ($c) => !array_diff($c['reasons'] ?? [], $weak)));
        }
        return $this->decide($imp, $user, $rows->pluck('id')->all(), $decision);
    }

    public function undecide(DataImport $imp, User $user, int $rowId): void
    {
        $this->authorise($imp, $user);
        if ($imp->status !== 'review') return;
        DataImportRow::where('import_id', $imp->id)->where('status', 'decide')->whereKey($rowId)->update(['decision' => null, 'decided_by' => null]);
        $this->recount($imp);
    }

    public function cancel(DataImport $imp, User $user): void
    {
        $this->authorise($imp, $user);
        if (!$imp->isOpen()) return;
        $wasImporting = $imp->status === 'importing';
        $imp->update(['status' => $wasImporting ? 'completed' : 'cancelled', 'finished_at' => now(), 'finished_by' => $user->id,
            'error' => $wasImporting ? 'Stopped by ' . $user->name . '. Rows not yet imported were left as they were.' : null]);
        $this->recount($imp);
        $this->audit->logTenant($wasImporting ? 'data_import.stopped' : 'data_import.cancelled', 'data_import', $imp->id, null, ['counts' => $imp->counts]);
    }

    public function recount(DataImport $imp): void
    {
        $counts = DataImportRow::where('import_id', $imp->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
        $counts['undecided'] = DataImportRow::where('import_id', $imp->id)->where('status', 'decide')->whereNull('decision')->count();
        $counts['processed'] = DataImportRow::where('import_id', $imp->id)->where('id', '<=', $imp->fresh()->cursor)->count();
        $imp->update(['counts' => $counts]);
    }

    /** CSV of the rows (optionally one status, or "problems"), with the original columns, for fixing and re-uploading. */
    public function report(DataImport $imp, User $user, ?string $filter = null): string
    {
        $this->authorise($imp, $user);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        $headers = $imp->headers ?? [];
        fputcsv($fh, array_merge(['Row', 'Outcome', 'Details'], $headers), ',', '"', '');
        $q = DataImportRow::where('import_id', $imp->id)->orderBy('line');
        if ($filter === 'problems') $q->whereIn('status', ['error', 'failed', 'decide']);
        elseif ($filter && isset(DataImportRow::STATUSES[$filter])) $q->where('status', $filter);
        foreach ($q->cursor() as $row) {
            $label = DataImportRow::STATUSES[$row->status] ?? $row->status;
            $raw = $row->raw ?? [];
            // Keep values that look like formulas from running when the file is opened in Excel.
            $cells = array_map(fn ($h) => preg_replace('/^([=+\-@])/', "'$1", (string) ($raw[$h] ?? '')), $headers);
            fputcsv($fh, array_merge([$row->line, $label, (string) $row->message], $cells), ',', '"', '');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        $this->audit->logTenant('data_import.report_downloaded', 'data_import', $imp->id, null, ['filter' => $filter]);
        return $csv;
    }

    private function authorise(DataImport $imp, User $user): ImportType
    {
        $this->require($user, 'data.import');
        $type = ImportTypes::get($imp->type);
        if (!ImportTypes::allowed($user, $type)) throw new ImportException('You do not have permission for this kind of import.');
        return $type;
    }

    private function require(User $user, string $perm): void
    {
        if (!$user->hasPermission($perm)) throw new ImportException('You do not have permission to import data.');
    }
}
