<?php

namespace App\Labs;

use Illuminate\Support\Facades\DB;

/**
 * Loads the default T&T lab test list into a centre and gives every test and panel its own
 * price-list item (price 0 = "price not set"). Safe to run again: it only adds what is missing
 * and never changes a test, panel or price the centre has edited.
 */
class LabCatalogueInstaller
{
    public static function install(): void
    {
        $db = DB::connection('tenant');
        $now = now();

        $db->table('service_categories')->updateOrInsert(['code' => 'laboratory'],
            ['name' => 'Laboratory', 'sort_order' => 3, 'is_active' => true, 'updated_at' => $now]);
        $svcCategory = $db->table('service_categories')->where('code', 'laboratory')->value('id');

        $sort = 0;
        foreach (DefaultLabCatalogue::CATEGORIES as $code => $name) {
            $db->table('lab_test_categories')->insertOrIgnore(['code' => $code, 'name' => $name, 'is_active' => true,
                'sort_order' => ++$sort, 'created_at' => $now, 'updated_at' => $now]);
        }
        $cats = $db->table('lab_test_categories')->pluck('id', 'code');

        $service = function (string $code, string $name, int $sort) use ($db, $svcCategory, $now): int {
            $existing = DefaultLabCatalogue::EXISTING_SERVICES[$code] ?? null;
            if ($existing && ($id = $db->table('services')->where('code', $existing)->value('id'))) {
                $db->table('services')->where('id', $id)->update(['kind' => 'lab']);
                return $id;
            }
            $svcCode = 'LAB-' . $code;
            return $db->table('services')->where('code', $svcCode)->value('id')
                ?? $db->table('services')->insertGetId(['category_id' => $svcCategory, 'kind' => 'lab', 'code' => $svcCode, 'name' => $name,
                    'price' => 0, 'cost' => 0, 'tax_rate' => 0, 'taxable' => false, 'is_active' => true, 'is_default' => true,
                    'sort_order' => 100 + $sort, 'created_at' => $now, 'updated_at' => $now]);
        };

        $i = 0;
        foreach (DefaultLabCatalogue::TESTS as $code => [$name, $cat, $specimen, $container, $unit, $low, $high, $text, $fasting, $tat, $inHouse]) {
            $i++;
            if ($db->table('lab_tests')->where('code', $code)->exists()) {
                $db->table('lab_tests')->where('code', $code)->whereNull('service_id')->update(['service_id' => $service($code, $name, $i)]);
                continue;
            }
            $db->table('lab_tests')->insert([
                'category_id' => $cats[$cat] ?? null, 'name' => $name, 'code' => $code, 'specimen_type' => $specimen, 'container' => $container,
                'unit' => $unit, 'reference_range_low' => $low, 'reference_range_high' => $high, 'reference_range_text' => $text,
                'fasting' => $fasting, 'turnaround_hours' => $tat, 'performed_by' => $inHouse ? 'in_house' : 'external',
                'service_id' => $service($code, $name, $i), 'is_active' => true, 'is_system' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        $tests = $db->table('lab_tests')->pluck('id', 'code');

        foreach (DefaultLabCatalogue::PANELS as $code => [$name, $codes, $fasting]) {
            $i++;
            $panelId = $db->table('lab_panels')->where('code', $code)->value('id');
            if (!$panelId) {
                $panelId = $db->table('lab_panels')->insertGetId(['name' => $name, 'code' => $code, 'fasting' => $fasting, 'performed_by' => 'external',
                    'service_id' => $service($code, $name, $i), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                foreach ($codes as $n => $t) {
                    if (isset($tests[$t])) $db->table('lab_panel_tests')->insertOrIgnore(['panel_id' => $panelId, 'test_id' => $tests[$t], 'sort_order' => $n]);
                }
            } else {
                $db->table('lab_panels')->where('id', $panelId)->whereNull('service_id')->update(['service_id' => $service($code, $name, $i)]);
            }
        }
    }
}
