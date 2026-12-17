<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\PatientResolver;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalHistoryEntry;
use Illuminate\Support\Facades\DB;

/**
 * History for patients already in TTMed. Each row must match exactly one active patient.
 *   the same item is already on the patient's record (or repeated in the file) → skipped
 *   the patient already has other history of this kind → append or skip, decided per patient
 *     (or for the whole file, in the import settings)
 * Rows are only ever added. Nothing on the patient's record is edited or removed.
 */
abstract class PatientHistoryType extends ImportType
{
    private ?PatientResolver $resolver = null;

    public function group(): string { return 'Patient history'; }
    public function permissions(): array { return ['patients.medical_history']; }
    public function usesSource(): bool { return true; }

    /** Columns specific to this kind of history. */
    abstract protected function itemColumns(): array;

    /** Clean one row's history fields, throwing RowError when something is wrong. */
    abstract protected function clean(array $in, ImportContext $ctx): array;

    /** What makes two rows the same item for the same patient. */
    abstract protected function signature(array $d): string;

    /** The id of the same item already on the patient's record, if any. */
    abstract protected function findSame(int $patientId, array $d): ?int;

    abstract protected function existingCount(int $patientId): int;

    abstract protected function insert(int $patientId, array $d, DataImportRow $row, ImportContext $ctx): int;

    /** "allergy" / "allergies" */
    abstract protected function noun(int $n): string;

    abstract protected function itemLabel(array $d): string;

    public function columns(): array
    {
        return PatientResolver::COLUMNS + $this->itemColumns();
    }

    public function settings(): array
    {
        return ['existing_history' => ['When a patient already has some ' . $this->noun(2) . ' on file', [
            'ask' => 'Ask me for each patient', 'append' => 'Add the new ones to their history', 'skip' => "Skip that patient's rows",
        ], 'ask']];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $this->resolver ??= new PatientResolver();
        $pt = $this->resolver->resolve($in, $ctx);
        $d = $this->clean($in, $ctx);
        $d['_patient'] = "{$pt->display_name} ({$pt->patient_number})";
        $row->patient_id = $pt->id;

        $row->dedupe_key = mb_substr('P' . $pt->id . ':' . $this->signature($d), 0, 191);
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) {
            $this->duplicate($row, $d, "Same as row {$line} of this file.");
            return;
        }
        if ($same = $this->findSame($pt->id, $d)) {
            $this->duplicate($row, $d, "Already on {$pt->display_name}'s record.", $same);
            return;
        }
        $n = $this->existingCount($pt->id);
        if ($n > 0) {
            $mode = $ctx->option('existing_history', 'ask');
            $this->decide($row, $d, 'existing_history', "{$pt->display_name} already has {$n} " . $this->noun($n) . ' on file.', [],
                in_array($mode, ['append', 'skip'], true) ? $mode : null);
            return;
        }
        $this->ready($row, $d);
    }

    public function decisions(DataImportRow $row): array
    {
        return ['append' => 'Add to their history', 'skip' => 'Skip'];
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        $d = $row->data ?? [];
        if ($same = $this->findSame($row->patient_id, $d)) {
            $this->done($row, 'duplicate', 'Already on the patient\'s record.', $same);
            return;
        }
        $id = $this->insert($row->patient_id, $d, $row, $ctx);
        $this->done($row, 'imported', 'Added to ' . ($d['_patient'] ?? 'the patient') . '.', $id);
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        if (!$d) return implode(' · ', array_slice(array_filter($row->raw ?? [], fn ($x) => $x !== ''), 0, 4));
        return ($d['_patient'] ?? '') . ': ' . $this->itemLabel($d);
    }

    // ── Shared helpers ──────────────────────────────────────────────────

    protected function ref(DataImportRow $row, ImportContext $ctx): array
    {
        return ['external_source_id' => $ctx->source?->id, 'external_ref' => 'import:' . $ctx->import->id . ':' . $row->line];
    }

    protected function insertRow(string $table, array $values): int
    {
        $now = now();
        return (int) DB::connection('tenant')->table($table)->insertGetId($values + ['created_at' => $now, 'updated_at' => $now]);
    }

    protected function strip(array $d): array
    {
        return array_filter($d, fn ($k) => !str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY);
    }

    /** Past visits, vaccines given elsewhere and old results go to read-only external history. */
    protected function external(int $patientId, string $type, string $date, string $title, ?string $detail, ?string $performer, ?string $facility, ImportContext $ctx): int
    {
        return ExternalHistoryEntry::on('tenant')->firstOrCreate(
            ['source_id' => $ctx->source->id, 'resource_type' => $type, 'external_id' => sha1($patientId . '|' . $type . '|' . substr($date, 0, 10) . '|' . mb_strtolower($title))],
            ['patient_id' => $patientId, 'occurred_at' => $date, 'title' => mb_substr($title, 0, 255), 'detail' => $detail,
             'performer' => $performer ? mb_substr($performer, 0, 255) : null, 'facility' => mb_substr($facility ?: $ctx->source->name, 0, 255)],
        )->id;
    }

    protected function sameExternal(int $patientId, string $type, string $date, string $title): ?int
    {
        $id = ExternalHistoryEntry::on('tenant')->where('patient_id', $patientId)->where('resource_type', $type)
            ->whereDate('occurred_at', substr($date, 0, 10))->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])->value('id');
        return $id ? (int) $id : null;
    }
}
