<?php

namespace App\DataImport;

use App\Models\Tenant\DataImport;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\ExternalRecordSource;
use App\Models\Tenant\User;

/** What a row check or commit needs to know about the import it belongs to. */
class ImportContext
{
    public Values $values;

    public function __construct(public DataImport $import, public User $user, public ?ExternalRecordSource $source = null)
    {
        $this->values = new Values($import->option('date_order', 'dmy'));
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->import->option($key, $default);
    }

    /** Line number of an earlier row in this file with the same key, if any. */
    public function seenEarlier(DataImportRow $row, string $key): ?int
    {
        $line = DataImportRow::on('tenant')->where('import_id', $this->import->id)->where('dedupe_key', $key)
            ->where('id', '<', $row->id)->whereNotIn('status', ['error', 'new'])->orderBy('id')->value('line');
        return $line ? (int) $line : null;
    }
}
