<?php

namespace App\Inventory;

use App\Services\CentreSettingsService;

/**
 * Every administrator-adjustable inventory and purchasing value, with its default.
 * Edited in Settings → Inventory & Purchasing; read by the services through here.
 */
class InventorySettings
{
    public const DEFAULTS = [
        'inventory.approval_limit'           => 50000,   // cents (TTD 500)
        'inventory.slow_moving_days'         => 90,
        'inventory.dead_stock_days'          => 180,
        'inventory.overstock_months'         => 12,
        'inventory.default_expiry_warn_days' => 90,
        'purchasing.approval_limit'          => 500000,  // cents (TTD 5,000)
        'purchasing.vat_standard'            => 12.5,
        'purchasing.vat_medicine'            => 0.0,
        'purchasing.po_prefix'               => 'PO',
        'purchasing.supplier_prefix'         => 'SUP',
        'purchasing.po_footer'               => 'Please quote our purchase order number on your invoice and delivery note. Medicines and vaccines must show batch number and expiry date and should have at least 12 months shelf life on delivery unless agreed.',
    ];

    public function __construct(private CentreSettingsService $settings) {}

    public function get(string $key): mixed
    {
        $default = self::DEFAULTS[$key] ?? null;
        $v = $this->settings->get($key, $default);
        return match (true) {
            is_int($default) => (int) $v,
            is_float($default) => (float) $v,
            default => $v === null || $v === '' ? $default : (string) $v,
        };
    }

    /** VAT rates a purchase-order line may use: zero and the standard rate. */
    public function vatRates(): array
    {
        return array_values(array_unique([0.0, $this->get('purchasing.vat_standard'), $this->get('purchasing.vat_medicine')]));
    }

    public function defaultVat(string $itemType): float
    {
        return in_array($itemType, ['medicine', 'vaccine'], true) ? $this->get('purchasing.vat_medicine') : $this->get('purchasing.vat_standard');
    }
}
