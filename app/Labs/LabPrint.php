<?php

namespace App\Labs;

use App\Models\Tenant\LabOrder;
use Illuminate\Support\Collection;

/** Printed lab request forms and specimen labels, with a Code 128 barcode of the order number. */
class LabPrint
{
    /** key => [label, width mm, height mm] */
    public const LABEL_SIZES = [
        '50x25' => ['50 × 25 mm', 50, 25],
        '38x25' => ['38 × 25 mm', 38, 25],
        '57x32' => ['57 × 32 mm', 57, 32],
        '102x51' => ['4 × 2 inch (102 × 51 mm)', 101.6, 50.8],
    ];

    private const CODE128 = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', '221231', '213212', '223112',
        '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321',
        '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121',
        '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411',
        '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211',
        '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112',
        '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141', '114131',
        '311141', '411131', '211412', '211214', '211232', '2331112'];

    /** Code 128 (set B) barcode as an inline SVG <img>, which both browsers and the PDF engine draw. */
    public static function barcode(string $text, float $heightMm = 10, float $moduleMm = 0.3): string
    {
        $text = preg_replace('/[^\x20-\x7E]/', '', $text);
        $codes = [104];
        foreach (str_split($text) as $c) $codes[] = ord($c) - 32;
        $sum = 104;
        foreach (array_slice($codes, 1) as $i => $v) $sum += ($i + 1) * $v;
        $codes[] = $sum % 103;
        $codes[] = 106;

        $x = 10; // quiet zone, in modules
        $bars = '';
        foreach ($codes as $code) {
            foreach (str_split(self::CODE128[$code]) as $i => $w) {
                if ($i % 2 === 0) $bars .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="50"/>';
                $x += (int) $w;
            }
        }
        $width = $x + 10;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' 50" preserveAspectRatio="none" shape-rendering="crispEdges"><rect width="' . $width . '" height="50" fill="#fff"/><g fill="#000">' . $bars . '</g></svg>';
        return '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '" alt="' . e($text) . '" style="width:' . round($width * $moduleMm, 1) . 'mm;height:' . $heightMm . 'mm;">';
    }

    /** One label per specimen container, listing the tests that go in it. */
    public static function containers(LabOrder $order): Collection
    {
        $order->loadMissing(['items.test', 'items.panel.tests']);
        $byContainer = [];
        foreach ($order->items as $item) {
            $tests = $item->lab_panel_id ? $item->panel?->tests : collect([$item->test]);
            foreach ($tests ?? [] as $t) {
                if (!$t) continue;
                $key = $t->container ?: ($t->specimen_type ?: 'Specimen');
                $byContainer[$key] ??= ['container' => $key, 'specimen' => $t->specimen_type, 'codes' => []];
                $byContainer[$key]['codes'][] = $t->code;
            }
        }
        return collect(array_values($byContainer))->map(fn ($c) => $c + ['codes' => array_values(array_unique($c['codes']))]);
    }
}
