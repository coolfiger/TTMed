<?php

namespace App\Billing;

use App\Models\Tenant\Service;
use App\Models\Tenant\ServiceAddon;
use App\Services\CentreSettingsService;

/**
 * Example treatment items with add-ons (IV therapy with fluids, vitamins and pain relief; injections
 * with the drug given; nebulisation with the nebule) and automatic procedure charges. Used for the
 * demo centre. Prices are placeholders each centre sets for itself. Safe to run twice.
 */
class StarterPriceList
{
    public const ITEMS = [
        // code, name, kind, unit, price (cents)
        ['IV-THERAPY', 'IV Therapy (cannulation and administration)', 'iv_therapy', 'session', 15000],
        ['IV-NS1L',    'Normal Saline 0.9% 1L',                       'iv_fluid',   'bag',     6000],
        ['IV-HART1L',  "Hartmann's Solution 1L",                      'iv_fluid',   'bag',     7000],
        ['IV-D5W1L',   'Dextrose 5% 1L',                              'iv_fluid',   'bag',     6500],
        ['IV-VITB',    'Vitamin B Complex (added to IV)',             'iv_additive','ampoule', 5000],
        ['IV-VITC',    'Vitamin C 500mg (added to IV)',               'iv_additive','ampoule', 6000],
        ['IV-KETO',    'Ketorolac 30mg IV (pain relief)',             'iv_additive','ampoule', 7500],
        ['IV-PARA',    'Paracetamol 1g IV (pain/fever)',              'iv_additive','vial',    9000],
        ['IV-ONDA',    'Ondansetron 4mg IV (anti-nausea)',            'iv_additive','ampoule', 8000],
        ['SUP-CANN',   'IV Cannula',                                  'consumable', 'each',    2500],
        ['SUP-GSET',   'IV Giving Set',                               'consumable', 'each',    2000],
        ['INJ-DICLO',  'Diclofenac 75mg injection',                   'medication', 'ampoule', 4500],
        ['INJ-CEFTRI', 'Ceftriaxone 1g injection',                    'medication', 'vial',    9000],
        ['INJ-DEXA',   'Dexamethasone 8mg injection',                 'medication', 'ampoule', 4000],
        ['NEB-SALB',   'Salbutamol nebule 2.5mg',                     'medication', 'nebule',  2000],
        ['OBS-HOUR',   'Observation bed',                             'observation','hour',   10000],
    ];

    /** parent code => [[add-on code, default qty, usually included], ...] */
    public const ADDONS = [
        'IV-THERAPY' => [['IV-NS1L', 1, false], ['IV-HART1L', 1, false], ['IV-D5W1L', 1, false], ['IV-VITB', 1, false], ['IV-VITC', 1, false],
                         ['IV-KETO', 1, false], ['IV-PARA', 1, false], ['IV-ONDA', 1, false], ['SUP-CANN', 1, true], ['SUP-GSET', 1, true]],
        'PROC-INJ'   => [['INJ-DICLO', 1, false], ['INJ-CEFTRI', 1, false], ['INJ-DEXA', 1, false]],
        'PROC-PICO'  => [['NEB-SALB', 1, true]],
    ];

    public const PROCEDURE_CHARGES = [
        'injection' => 'PROC-INJ', 'dressing' => 'PROC-DRESS', 'ecg' => 'PROC-ECG', 'nebulizer' => 'PROC-PICO',
        'suture' => 'PROC-SUTURE', 'iv_line' => 'IV-THERAPY',
    ];

    public static function install(): void
    {
        foreach (self::ITEMS as [$code, $name, $kind, $unit, $price]) {
            Service::firstOrCreate(['code' => $code], [
                'name' => $name, 'kind' => $kind, 'unit_label' => $unit, 'price' => $price, 'cost' => 0,
                'tax_rate' => 0, 'taxable' => false, 'is_active' => true, 'is_default' => false, 'sort_order' => 0,
            ]);
        }
        $ids = Service::pluck('id', 'code');
        foreach (self::ADDONS as $parent => $list) {
            if (!isset($ids[$parent])) continue;
            foreach ($list as $i => [$code, $qty, $auto]) {
                if (!isset($ids[$code])) continue;
                ServiceAddon::firstOrCreate(['service_id' => $ids[$parent], 'addon_service_id' => $ids[$code]],
                    ['default_quantity' => $qty, 'auto_add' => $auto, 'sort_order' => $i]);
            }
        }
        $settings = app(CentreSettingsService::class);
        foreach (self::PROCEDURE_CHARGES as $type => $code) {
            $key = ChargeService::procedureSettingKey($type);
            if (isset($ids[$code]) && !(int) $settings->get($key, 0)) $settings->set($key, (string) $ids[$code], 'integer');
        }
    }
}
