<?php

namespace App\DataImport\Types;

use App\DataImport\ImportContext;
use App\DataImport\ImportType;
use App\DataImport\RowError;
use App\DataImport\Values;
use App\Models\Tenant\DataImportRow;
use App\Models\Tenant\Service;
use App\Models\Tenant\ServiceCategory;
use Illuminate\Support\Str;

class ServicesType extends ImportType
{
    public function key(): string { return 'services'; }
    public function label(): string { return 'Price list'; }
    public function group(): string { return 'Billing'; }
    public function description(): string { return 'Services and their prices: consultations, procedures, tests, supplies.'; }
    public function permissions(): array { return ['services.manage']; }

    public function columns(): array
    {
        return [
            'code' => ['Code', false, 'Blank: TTMed makes one', 'CONS-GP', ['service_code', 'item_code', 'sku']],
            'name' => ['Service', true, '', 'General consultation', ['service', 'description', 'item', 'service_name']],
            'price' => ['Price', true, 'TT$', '300.00', ['fee', 'amount', 'charge', 'rate']],
            'cost' => ['Cost', false, 'TT$', '', ['cost_price']],
            'kind' => ['Kind', false, implode(', ', array_keys(Service::KINDS)) . ' (blank = other)', 'consultation', ['type', 'service_type']],
            'category' => ['Category', false, 'Created if it does not exist', 'Consultations', ['group', 'department']],
            'taxable' => ['VAT applies', false, 'yes or no (blank = no)', 'no', ['vat', 'tax']],
            'tax_rate' => ['VAT rate %', false, 'Blank: 12.5 when VAT applies', '', ['vat_rate']],
            'unit_label' => ['Charged per', false, 'each, hour, bag…', '', ['unit', 'per']],
            'description' => ['Notes', false, '', '', ['notes', 'details']],
        ];
    }

    public function check(array $in, DataImportRow $row, ImportContext $ctx): void
    {
        $name = Values::text($in['name'] ?? '', 200) ?? throw new RowError('Service name is required.');
        $price = Values::money($in['price'] ?? '', 'Price') ?? throw new RowError('Price is required.');
        $taxable = (bool) Values::bool($in['taxable'] ?? '', 'VAT applies');
        $d = array_filter([
            'code' => Values::text(strtoupper($in['code'] ?? ''), 50), 'name' => $name, 'price' => $price,
            'cost' => Values::money($in['cost'] ?? '', 'Cost'),
            'kind' => Values::choice($in['kind'] ?? '', 'Kind', Service::KINDS, ['consult' => 'consultation', 'test' => 'lab', 'xray' => 'imaging', 'x_ray' => 'imaging', 'supplies' => 'consumable', 'drug' => 'medication', 'medicine' => 'medication']) ?? 'other',
            'category' => Values::text($in['category'] ?? '', 100), 'unit_label' => Values::text($in['unit_label'] ?? '', 30),
            'description' => Values::longText($in['description'] ?? '', 1000),
        ], fn ($v) => $v !== null);
        $d['taxable'] = $taxable;
        $d['tax_rate'] = $taxable ? (Values::decimal($in['tax_rate'] ?? '', 'VAT rate', 0, 100) ?? 12.5) : 0;

        $row->dedupe_key = isset($d['code']) ? 'C:' . $d['code'] : 'N:' . Values::norm($name);
        if ($line = $ctx->seenEarlier($row, $row->dedupe_key)) {
            $this->duplicate($row, $d, "Same service as row {$line} of this file.");
            return;
        }
        if ($s = $this->existing($d)) {
            $this->duplicate($row, $d, "Already on the price list as {$s->name} ({$s->code}) at $" . number_format($s->price / 100, 2) . '. Price not changed.', $s->id);
            return;
        }
        $this->ready($row, $d);
    }

    private function existing(array $d): ?Service
    {
        if (!empty($d['code']) && ($s = Service::on('tenant')->where('code', $d['code'])->first())) return $s;
        $norm = Values::norm($d['name']);
        return Service::on('tenant')->get(['id', 'name', 'code', 'price'])->first(fn ($s) => Values::norm($s->name) === $norm);
    }

    public function commit(DataImportRow $row, ImportContext $ctx): void
    {
        if ($row->status === 'duplicate') return;
        $d = $row->data;
        if ($s = $this->existing($d)) {
            $this->done($row, 'duplicate', "Already on the price list as {$s->name}.", $s->id);
            return;
        }
        $cat = null;
        if (!empty($d['category'])) {
            $cat = ServiceCategory::on('tenant')->whereRaw('LOWER(name) = ?', [mb_strtolower($d['category'])])->first()
                ?? ServiceCategory::on('tenant')->create(['name' => $d['category'], 'code' => strtoupper(Str::limit(Str::slug($d['category'], ''), 12, '')) . random_int(10, 99), 'is_active' => true]);
        }
        $code = $d['code'] ?? null;
        if (!$code) {
            $base = 'SVC-' . strtoupper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $d['name']), 8, ''));
            $code = $base;
            $n = 1;
            while (Service::on('tenant')->where('code', $code)->exists()) $code = $base . '-' . (++$n);
        }
        $s = Service::on('tenant')->create(collect($d)->except(['category', 'code'])->all() + ['code' => $code, 'category_id' => $cat?->id, 'is_active' => true]);
        $this->done($row, 'imported', "Added {$s->name} ({$s->code}) at $" . number_format($s->price / 100, 2) . '.', $s->id);
    }

    public function summary(DataImportRow $row): string
    {
        $d = $row->data ?: [];
        return ($d['name'] ?? reset($row->raw)) . (isset($d['price']) ? ' · $' . number_format($d['price'] / 100, 2) : '') . (isset($d['code']) ? " ({$d['code']})" : '');
    }
}
