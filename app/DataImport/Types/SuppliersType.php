<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\InventorySupplier;

class SuppliersType extends ImportType
{
    public function key(): string { return 'suppliers'; }
    public function label(): string { return 'Suppliers'; }
    public function group(): string { return 'Inventory and purchasing'; }
    public function description(): string { return 'Companies you buy from. Import these before inventory items if items name a supplier.'; }
    public function permissions(): array { return ['purchasing.create']; }

    public function columns(): array
    {
        return [
            'name' => ['Supplier name', true, '', 'Island Pharma Ltd', ['supplier', 'company', 'vendor', 'supplier_name']],
            'code' => ['Code', false, 'Your short code', 'ISLPH', ['supplier_code', 'vendor_code']],
            'contact_name' => ['Contact person', false, '', 'Kevin Ali', ['contact', 'rep', 'sales_rep']],
            'phone' => ['Phone', false, '', '868-623-0000', ['telephone', 'tel']],
            'email' => ['Email', false, '', 'sales@example.com', []],
            'order_email' => ['Orders email', false, 'Where purchase orders are sent', '', ['po_email', 'orders_email']],
            'address' => ['Address', false, '', '', []],
            'city' => ['City / town', false, '', '', ['town']],
            'website' => ['Website', false, '', '', ['web', 'url']],
            'vat_number' => ['VAT number', false, '', '', ['vat']],
            'bir_number' => ['BIR number', false, '', '', ['bir']],
            'account_number' => ['Our account number', false, 'Your account with them', '', ['account', 'account_no']],
            'payment_terms_days' => ['Payment terms (days)', false, '', '30', ['terms', 'payment_terms']],
            'lead_time_days' => ['Lead time (days)', false, '', '7', ['lead_time']],
            'notes' => ['Notes', false, '', '', ['comments']],
        ];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $name = Values::text($in['name'] ?? '', 150) ?? throw new RowError('Supplier name is required.');
        $d = array_filter([
            'name' => $name, 'code' => Values::text(strtoupper($in['code'] ?? ''), 30), 'contact_name' => Values::text($in['contact_name'] ?? '', 150),
            'phone' => Values::text($in['phone'] ?? '', 50), 'email' => Values::text($in['email'] ?? '', 150), 'order_email' => Values::text($in['order_email'] ?? '', 150),
            'address' => Values::text($in['address'] ?? '', 500), 'city' => Values::text($in['city'] ?? '', 100), 'website' => Values::text($in['website'] ?? '', 200),
            'vat_number' => Values::text($in['vat_number'] ?? '', 50), 'bir_number' => Values::text($in['bir_number'] ?? '', 50),
            'account_number' => Values::text($in['account_number'] ?? '', 50),
            'payment_terms_days' => Values::int($in['payment_terms_days'] ?? '', 'Payment terms', 0, 365),
            'lead_time_days' => Values::int($in['lead_time_days'] ?? '', 'Lead time', 0, 365),
            'notes' => Values::longText($in['notes'] ?? '', 2000),
        ], fn ($v) => $v !== null);
        foreach (['email', 'order_email'] as $f) {
            if (isset($d[$f]) && !filter_var($d[$f], FILTER_VALIDATE_EMAIL)) throw new RowError("'{$d[$f]}' is not a valid email address.");
        }
        $row->dedupe_key = 'N:' . Values::norm($name);
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) {
            $this->duplicate($row, $d, "Same supplier as row {$line} of this file.");
            return;
        }
        if ($s = $this->existing($d)) {
            $this->duplicate($row, $d, "Already in TTMed as {$s->name} ({$s->supplier_number}). It was not changed.", $s->id);
            return;
        }
        $this->ready($row, $d);
    }

    private function existing(array $d): ?InventorySupplier
    {
        if (!empty($d['code']) && ($s = InventorySupplier::on('tenant')->where('code', $d['code'])->first())) return $s;
        $norm = Values::norm($d['name']);
        return InventorySupplier::on('tenant')->get(['id', 'name', 'supplier_number'])->first(fn ($s) => Values::norm($s->name) === $norm);
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        if ($s = $this->existing($row->data)) {
            $this->done($row, 'duplicate', "Already in TTMed as {$s->name}.", $s->id);
            return;
        }
        $s = InventorySupplier::on('tenant')->create($row->data + ['is_active' => true]);
        $this->done($row, 'imported', "Added {$s->name} ({$s->supplier_number}).", $s->id);
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        return ($d['name'] ?? reset($row->raw)) . (isset($d['contact_name']) ? " · {$d['contact_name']}" : '') . (isset($d['phone']) ? " · {$d['phone']}" : '');
    }
}
