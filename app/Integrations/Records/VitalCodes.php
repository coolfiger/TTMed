<?php

namespace App\Integrations\Records;

/** LOINC codes for the vital signs TTMed stores, with unit conversion to TTMed's units. */
final class VitalCodes
{
    public const MAP = [
        '8480-6'  => 'systolic_bp',
        '8462-4'  => 'diastolic_bp',
        '8867-4'  => 'pulse_rate',
        '9279-1'  => 'respiratory_rate',
        '2708-6'  => 'oxygen_saturation',
        '59408-5' => 'oxygen_saturation',
        '8310-5'  => 'temperature',
        '8331-1'  => 'temperature',
        '29463-7' => 'weight_kg',
        '3141-9'  => 'weight_kg',
        '8302-2'  => 'height_cm',
        '8306-3'  => 'height_cm',
        '2339-0'  => 'blood_glucose',
        '15074-8' => 'blood_glucose',
        '2345-7'  => 'blood_glucose',
    ];

    public const BP_PANEL = ['85354-9', '55284-4'];

    public static function field(?string $code): ?string
    {
        return $code ? (self::MAP[$code] ?? null) : null;
    }

    /** Convert to TTMed units: °C, kg, cm, mmol/L. Returns null for implausible values. */
    public static function convert(string $field, mixed $value, ?string $unit): ?float
    {
        if (!is_numeric($value)) return null;
        $v = (float) $value;
        $u = strtolower(trim((string) $unit, " []{}"));
        $v = match (true) {
            $field === 'temperature' && in_array($u, ['degf', 'f', '°f'], true) => ($v - 32) * 5 / 9,
            $field === 'weight_kg' && in_array($u, ['lb', 'lb_av', 'lbs'], true) => $v * 0.45359237,
            $field === 'weight_kg' && $u === 'g' => $v / 1000,
            $field === 'height_cm' && in_array($u, ['in', 'in_i'], true) => $v * 2.54,
            $field === 'height_cm' && $u === 'm' => $v * 100,
            $field === 'blood_glucose' && $u === 'mg/dl' => $v / 18.016,
            default => $v,
        };
        $range = [
            'systolic_bp' => [40, 300], 'diastolic_bp' => [20, 200], 'pulse_rate' => [20, 300],
            'respiratory_rate' => [4, 80], 'oxygen_saturation' => [40, 100], 'temperature' => [25, 45],
            'weight_kg' => [0.3, 400], 'height_cm' => [20, 260], 'blood_glucose' => [0.5, 60],
        ][$field] ?? [PHP_FLOAT_MIN, PHP_FLOAT_MAX];
        if ($v < $range[0] || $v > $range[1]) return null;
        return in_array($field, ['systolic_bp', 'diastolic_bp', 'pulse_rate', 'respiratory_rate', 'oxygen_saturation'], true)
            ? round($v) : round($v, 1);
    }
}
