<?php

namespace App\DataImport;

use App\Models\Tenant\DataImportRow;

/**
 * One kind of spreadsheet import. check() decides what would happen to a row without writing
 * anything; commit() writes it, checking again for duplicates first. Neither ever changes a
 * record that already exists in TTMed.
 *
 * Row outcomes set by check():
 *   ready      will be imported
 *   duplicate  already in TTMed (or repeated in the file): skipped
 *   decide     a person chooses (decision_type says what about; candidates lists matches)
 * A RowError marks the row "Has errors" with its message.
 */
abstract class ImportType
{
    abstract public function key(): string;
    abstract public function label(): string;
    abstract public function group(): string;
    abstract public function description(): string;

    /** Every permission listed is needed, on top of data.import. */
    abstract public function permissions(): array;

    /**
     * field => [label, required (bool), hint, example, aliases (extra header names it recognises)]
     * A field may be "required one of" via requiredAny().
     */
    abstract public function columns(): array;

    /** Groups of fields where at least one must be filled, with the message when none is. */
    public function requiredAny(): array
    {
        return [];
    }

    /** True when rows link to patients through an earlier import's legacy IDs. */
    public function usesSource(): bool
    {
        return false;
    }

    /** Extra settings shown on the column-matching step: key => [label, options|null, default]. */
    public function settings(): array
    {
        return [];
    }

    /** @param array<string,string> $in mapped, trimmed values keyed by field */
    abstract public function check(array $in, DataImportRow $row, ImportContext $ctx): void;

    abstract public function commit(DataImportRow $row, ImportContext $ctx): void;

    /** Choices offered for a row needing a decision. */
    public function decisions(DataImportRow $row): array
    {
        return ['create' => 'Import as new', 'skip' => 'Skip'];
    }

    /** One-line description of the row for the review table. */
    abstract public function summary(DataImportRow $row): string;

    protected function ready(DataImportRow $row, array $data, ?string $note = null): void
    {
        $row->data = $data;
        $row->status = 'ready';
        $row->message = $note;
    }

    protected function duplicate(DataImportRow $row, array $data, string $why, ?int $targetId = null): void
    {
        $row->data = $data;
        $row->status = 'duplicate';
        $row->message = mb_substr($why, 0, 500);
        $row->target_id = $targetId;
    }

    protected function decide(DataImportRow $row, array $data, string $type, string $why, array $candidates = [], ?string $default = null): void
    {
        $row->data = $data;
        $row->status = 'decide';
        $row->decision_type = $type;
        $row->candidates = $candidates ?: null;
        $row->message = mb_substr($why, 0, 500);
        $row->decision = $default;
    }

    protected function done(DataImportRow $row, string $status, string $message, ?int $targetId = null): void
    {
        $row->status = $status;
        $row->message = mb_substr($message, 0, 500);
        if ($targetId) $row->target_id = $targetId;
    }
}
