<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\InsuranceProvider;

class InsuranceProvidersType extends ImportType
{
    public function key(): string { return 'insurance_providers'; }
    public function label(): string { return 'Insurance companies'; }
    public function group(): string { return 'Patients'; }
    public function description(): string { return 'Insurers you bill. Import these before patients so their policies link up.'; }
    public function permissions(): array { return ['insurance.manage']; }

    public function columns(): array
    {
        return [
            'name' => ['Insurer name', true, '', 'Sagicor Life', ['insurer', 'company', 'insurance_company', 'provider']],
            'code' => ['Code', false, '', 'SAGICOR', ['short_name']],
            'contact_name' => ['Contact person', false, '', '', ['contact']],
            'phone' => ['Phone', false, '', '', ['telephone']],
            'email' => ['Email', false, '', '', ['claims_email']],
            'address' => ['Address', false, '', '', []],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $name = Values::text($in['name'] ?? '', 150) ?? throw new RowError('Insurer name is required.');
        $d = array_filter([
            'name' => $name, 'code' => Values::text(strtoupper($in['code'] ?? ''), 30), 'contact_name' => Values::text($in['contact_name'] ?? '', 150),
            'phone' => Values::text($in['phone'] ?? '', 50), 'email' => Values::text($in['email'] ?? '', 150), 'address' => Values::text($in['address'] ?? '', 500),
            'notes' => Values::longText($in['notes'] ?? '', 2000),
        ], fn ($v) => $v !== null);
        if (isset($d['email']) && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) throw new RowError("'{$d['email']}' is not a valid email address.");
        $row->dedupe_key = 'N:' . Values::norm($name);
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) {
            $this->duplicate($row, $d, "Same insurer as row {$line} of this file.");
            return;
        }
        if ($p = $this->existing($d)) {
            $this->duplicate($row, $d, "Already in TTMed as {$p->name}. It was not changed.", $p->id);
            return;
        }
        $this->ready($row, $d);
    }

    private function existing(array $d): ?InsuranceProvider
    {
        $norm = Values::norm($d['name']);
        return InsuranceProvider::on('tenant')->get(['id', 'name', 'code'])
            ->first(fn ($p) => Values::norm($p->name) === $norm || (!empty($d['code']) && strtoupper((string) $p->code) === $d['code']));
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        if ($p = $this->existing($row->data)) {
            $this->done($row, 'duplicate', "Already in TTMed as {$p->name}.", $p->id);
            return;
        }
        $p = InsuranceProvider::on('tenant')->create($row->data + ['is_active' => true]);
        $this->done($row, 'imported', "Added {$p->name}.", $p->id);
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        return ($d['name'] ?? reset($row->raw)) . (isset($d['code']) ? " ({$d['code']})" : '');
    }
}
