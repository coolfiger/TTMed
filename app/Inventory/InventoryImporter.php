<?php

namespace App\Inventory;

use App\Models\Tenant\InventoryCategory;
use App\Models\Tenant\InventoryItem;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\InventoryReceipt;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spreadsheet (CSV) uploads for inventory masters.
 *   items: create or update the catalogue, matched on code
 *   stock: receive stock into a location, matched on item code or barcode
 * Both are two-step: preview() validates every row and reports problems; nothing is saved until
 * commit(), which re-validates.
 */
class InventoryImporter
{
    public const ITEM_COLUMNS = ['code', 'name', 'type', 'generic_name', 'strength', 'dosage_form', 'unit', 'pack_unit', 'pack_size',
        'category', 'reorder_level', 'reorder_quantity', 'max_level', 'unit_cost', 'storage', 'controlled', 'track_expiry', 'barcode', 'expiry_warn_days'];

    public const STOCK_COLUMNS = ['code', 'lot_number', 'expiry_date', 'quantity', 'unit_cost'];

    public function __construct(private StockService $stock, private AuditService $audit) {}

    public static function template(string $kind): string
    {
        $cols = $kind === 'items' ? self::ITEM_COLUMNS : self::STOCK_COLUMNS;
        $example = $kind === 'items'
            ? ['AMOX-500', 'Amoxicillin 500mg capsules', 'medicine', 'Amoxicillin', '500mg', 'capsule', 'capsule', 'box', '100', 'Medications', '200', '500', '2000', '0.45', 'room', 'no', 'yes', '', '90']
            : ['AMOX-500', 'AB1234', '06/2027', '500', '0.45'];
        return implode(',', $cols) . "\n" . implode(',', $example) . "\n";
    }

    /** @return array{0: string[], 1: array<int, array<string,string>>} header and rows keyed by header */
    private function read(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        if (count($lines) < 2) throw new InventoryException('The file has no data rows.');
        if (count($lines) > 5001) throw new InventoryException('Upload at most 5,000 rows at a time.');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $h), '_')), str_getcsv(array_shift($lines), ',', '"', ''));
        $rows = [];
        foreach ($lines as $n => $line) {
            if (trim($line) === '') continue;
            $vals = str_getcsv($line, ',', '"', '');
            $rows[$n + 2] = array_combine($header, array_pad(array_slice($vals, 0, count($header)), count($header), ''));
        }
        return [$header, $rows];
    }

    public static function money(?string $v): ?int
    {
        $v = trim(str_replace([',', '$', 'TTD', 'TT'], '', (string) $v));
        if ($v === '') return null;
        if (!is_numeric($v) || (float) $v < 0) throw new InventoryException("'{$v}' is not a valid amount.");
        return (int) round((float) $v * 100);
    }

    /** Accepts YYYY-MM-DD, DD/MM/YYYY, and month-only expiries (MM/YYYY, YYYY-MM) which mean the end of that month. */
    public static function expiry(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') return null;
        try {
            if (preg_match('#^(\d{1,2})[/\-.](\d{4})$#', $v, $m)) return CarbonImmutable::create((int) $m[2], (int) $m[1], 1)->endOfMonth()->toDateString();
            if (preg_match('#^(\d{4})[/\-.](\d{1,2})$#', $v, $m)) return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->endOfMonth()->toDateString();
            if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $v, $m)) {
                if (!checkdate((int) $m[2], (int) $m[1], (int) $m[3])) throw new \Exception();
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $v)) return CarbonImmutable::createFromFormat('Y-m-d', $v)->toDateString();
        } catch (\Throwable) {}
        throw new InventoryException("'{$v}' is not a date. Use YYYY-MM-DD, DD/MM/YYYY or MM/YYYY.");
    }

    private static function yes(?string $v): bool
    {
        return in_array(strtolower(trim((string) $v)), ['1', 'y', 'yes', 'true', 'x'], true);
    }

    // ── Items ───────────────────────────────────────────────────────────

    /** @return array{rows: array, errors: array<int,string>, creates: int, updates: int} */
    public function previewItems(User $user, string $csv): array
    {
        $this->stock->require($user, 'inventory.manage');
        [$header, $rows] = $this->read($csv);
        foreach (['code', 'name'] as $need) if (!in_array($need, $header, true)) throw new InventoryException("The file needs a '{$need}' column.");

        $out = $errors = [];
        $seen = [];
        $creates = $updates = 0;
        foreach ($rows as $line => $r) {
            try {
                $code = strtoupper(trim($r['code'] ?? ''));
                $name = trim($r['name'] ?? '');
                if ($code === '' || $name === '') throw new InventoryException('code and name are required.');
                if (isset($seen[$code])) throw new InventoryException("code {$code} appears twice in the file.");
                $seen[$code] = true;
                $type = strtolower(trim($r['type'] ?? '')) ?: 'consumable';
                if (!isset(InventoryItem::TYPES[$type])) throw new InventoryException("type '{$type}' must be one of " . implode(', ', array_keys(InventoryItem::TYPES)) . '.');
                $storage = strtolower(trim($r['storage'] ?? '')) ?: 'room';
                if (!isset(InventoryItem::STORAGE[$storage])) throw new InventoryException("storage '{$storage}' must be one of " . implode(', ', array_keys(InventoryItem::STORAGE)) . '.');
                $int = function (string $k, ?int $default = null) use ($r) {
                    $v = trim($r[$k] ?? '');
                    if ($v === '') return $default;
                    if (!ctype_digit($v)) throw new InventoryException("{$k} must be a whole number.");
                    return (int) $v;
                };
                $controlled = self::yes($r['controlled'] ?? '');
                if ($controlled && !$user->hasPermission('inventory.controlled')) throw new InventoryException('only staff with controlled-drug access can add controlled drugs.');
                $data = array_filter([
                    'name' => mb_substr($name, 0, 200), 'item_type' => $type,
                    'generic_name' => trim($r['generic_name'] ?? '') ?: null, 'strength' => trim($r['strength'] ?? '') ?: null,
                    'dosage_form' => trim($r['dosage_form'] ?? '') ?: null, 'unit' => trim($r['unit'] ?? '') ?: null,
                    'pack_unit' => trim($r['pack_unit'] ?? '') ?: null, 'pack_size' => $int('pack_size'),
                    'reorder_level' => $int('reorder_level'), 'reorder_quantity' => $int('reorder_quantity'), 'max_level' => $int('max_level'),
                    'unit_cost' => self::money($r['unit_cost'] ?? ''), 'storage' => $storage,
                    'barcode' => trim($r['barcode'] ?? '') ?: null, 'expiry_warn_days' => $int('expiry_warn_days'),
                    'category' => trim($r['category'] ?? '') ?: null,
                ], fn ($v) => $v !== null);
                $data['is_controlled'] = $controlled;
                $data['track_expiry'] = self::yes($r['track_expiry'] ?? '') || in_array($type, ['medicine', 'vaccine', 'reagent'], true);
                if ($controlled) $data['storage'] = 'controlled';
                $exists = InventoryItem::on('tenant')->where('code', $code)->exists();
                $exists ? $updates++ : $creates++;
                $out[$line] = ['code' => $code, 'action' => $exists ? 'update' : 'create'] + $data;
            } catch (InventoryException $e) {
                $errors[$line] = $e->getMessage();
            }
        }
        return ['rows' => $out, 'errors' => $errors, 'creates' => $creates, 'updates' => $updates];
    }

    public function commitItems(User $user, string $csv): array
    {
        $p = $this->previewItems($user, $csv);
        if ($p['errors']) throw new InventoryException('Fix the highlighted rows first.');
        DB::connection('tenant')->transaction(function () use ($p) {
            foreach ($p['rows'] as $row) {
                $cat = null;
                if (!empty($row['category'])) {
                    $cat = InventoryCategory::on('tenant')->firstOrCreate(['name' => $row['category']],
                        ['code' => strtoupper(Str::limit(Str::slug($row['category'], ''), 20, '')) . rand(10, 99), 'is_active' => true]);
                }
                $data = collect($row)->except(['code', 'action', 'category'])->all() + ($cat ? ['category_id' => $cat->id] : []);
                $item = InventoryItem::on('tenant')->firstOrNew(['code' => $row['code']]);
                if (!$item->exists) $data += ['unit' => 'each', 'is_active' => true];
                $item->fill($data)->save();
            }
        });
        $this->audit->logTenant('inventory.items_uploaded', 'inventory_item', null, null, ['created' => $p['creates'], 'updated' => $p['updates']]);
        return $p;
    }

    // ── Stock ───────────────────────────────────────────────────────────

    public function previewStock(User $user, string $csv): array
    {
        $this->stock->require($user, 'inventory.manage');
        [$header, $rows] = $this->read($csv);
        foreach (['code', 'quantity'] as $need) if (!in_array($need, $header, true)) throw new InventoryException("The file needs a '{$need}' column.");

        $lines = $errors = [];
        foreach ($rows as $line => $r) {
            try {
                $code = trim($r['code'] ?? '');
                $item = InventoryItem::on('tenant')->where('code', strtoupper($code))->orWhere('barcode', $code)->first();
                if (!$item) throw new InventoryException("no item with code or barcode '{$code}'. Add it to the catalogue first.");
                if ($item->is_controlled && !$user->hasPermission('inventory.controlled')) throw new InventoryException("{$item->name} is a controlled drug.");
                $qty = trim($r['quantity'] ?? '');
                if (!ctype_digit($qty) || (int) $qty <= 0) throw new InventoryException('quantity must be a whole number above zero.');
                $expiry = self::expiry($r['expiry_date'] ?? '');
                $lot = trim($r['lot_number'] ?? '');
                if ($item->needsBatchDetails() && ($lot === '' || !$expiry)) throw new InventoryException("{$item->name} needs a lot number and expiry date.");
                if ($expiry && $expiry < today()->toDateString()) throw new InventoryException("lot {$lot} expired on {$expiry}.");
                $lines[$line] = ['item_id' => $item->id, 'item' => $item->name, 'quantity' => (int) $qty, 'lot_number' => $lot,
                    'expiry_date' => $expiry, 'unit_cost' => self::money($r['unit_cost'] ?? '') ?? (int) $item->unit_cost];
            } catch (InventoryException $e) {
                $errors[$line] = $e->getMessage();
            }
        }
        return ['rows' => $lines, 'errors' => $errors];
    }

    public function commitStock(User $user, string $csv, InventoryLocation $loc, array $header): InventoryReceipt
    {
        $p = $this->previewStock($user, $csv);
        if ($p['errors']) throw new InventoryException('Fix the highlighted rows first.');
        return $this->stock->receive($user, $loc, array_values($p['rows']), $header + ['source' => 'upload']);
    }
}
