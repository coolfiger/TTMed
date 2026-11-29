<?php

namespace App\Specialties;

/**
 * Field builders for specialty form definitions. Each returns a plain array so
 * definitions stay declarative and can be rendered, validated and charted generically.
 *
 * Common keys: key, label, type, required, help, cols (1-4 grid span), show_if [field => [values]].
 */
final class F
{
    public static function section(string $label, ?string $help = null): array
    {
        return ['type' => 'section', 'key' => '_s_' . md5($label), 'label' => $label, 'help' => $help];
    }

    public static function text(string $key, string $label, array $o = []): array
    {
        return ['type' => 'text', 'key' => $key, 'label' => $label] + $o;
    }

    public static function textarea(string $key, string $label, array $o = []): array
    {
        return ['type' => 'textarea', 'key' => $key, 'label' => $label, 'cols' => 4] + $o;
    }

    public static function number(string $key, string $label, ?string $unit = null, ?float $min = null, ?float $max = null, array $o = []): array
    {
        return ['type' => 'number', 'key' => $key, 'label' => $label, 'unit' => $unit, 'min' => $min, 'max' => $max, 'step' => $o['step'] ?? 'any'] + $o;
    }

    public static function integer(string $key, string $label, ?string $unit = null, ?int $min = null, ?int $max = null, array $o = []): array
    {
        return ['type' => 'number', 'key' => $key, 'label' => $label, 'unit' => $unit, 'min' => $min, 'max' => $max, 'step' => 1, 'integer' => true] + $o;
    }

    public static function date(string $key, string $label, array $o = []): array
    {
        return ['type' => 'date', 'key' => $key, 'label' => $label] + $o;
    }

    public static function time(string $key, string $label, array $o = []): array
    {
        return ['type' => 'time', 'key' => $key, 'label' => $label] + $o;
    }

    /** @param array $options list of values, or [value => label] */
    public static function select(string $key, string $label, array $options, array $o = []): array
    {
        return ['type' => 'select', 'key' => $key, 'label' => $label, 'options' => self::opts($options)] + $o;
    }

    public static function radio(string $key, string $label, array $options, array $o = []): array
    {
        return ['type' => 'radio', 'key' => $key, 'label' => $label, 'options' => self::opts($options)] + $o;
    }

    public static function checks(string $key, string $label, array $options, array $o = []): array
    {
        return ['type' => 'checks', 'key' => $key, 'label' => $label, 'options' => self::opts($options), 'cols' => 4] + $o;
    }

    public static function yesno(string $key, string $label, array $o = []): array
    {
        return ['type' => 'radio', 'key' => $key, 'label' => $label, 'options' => ['yes' => 'Yes', 'no' => 'No']] + $o;
    }

    /**
     * A scored item: options are [points => label]. Stored value is the points (int).
     */
    public static function score(string $key, string $label, array $pointsToLabel, array $o = []): array
    {
        $opts = [];
        foreach ($pointsToLabel as $pts => $lbl) {
            $opts[(string) $pts] = $pts . ' — ' . $lbl;
        }
        return ['type' => 'select', 'key' => $key, 'label' => $label, 'options' => $opts, 'scored' => true] + $o;
    }

    public static function side(string $key = 'side', string $label = 'Side', array $o = []): array
    {
        return self::select($key, $label, ['right' => 'Right', 'left' => 'Left', 'bilateral' => 'Bilateral', 'na' => 'N/A'], $o);
    }

    /** Repeating group, e.g. several fibroids or polyps. */
    public static function repeater(string $key, string $label, array $fields, array $o = []): array
    {
        return ['type' => 'repeater', 'key' => $key, 'label' => $label, 'fields' => $fields, 'cols' => 4, 'max_items' => $o['max_items'] ?? 20] + $o;
    }

    private static function opts(array $options): array
    {
        // A 0-based coded list ([0 => '0 ...']) is indistinguishable from a value list in PHP;
        // use F::score() for those. Fail loudly so it can't silently store labels as codes.
        if (array_is_list($options) && isset($options[0]) && preg_match('/^(\d+|I|II|III|IV|V)(\s|$)|\s—\s/u', (string) $options[0])) {
            throw new \LogicException('0-based coded options must use F::score().');
        }
        if (array_is_list($options)) {
            $out = [];
            foreach ($options as $v) {
                $out[(string) $v] = (string) $v;
            }
            return $out;
        }
        return array_map('strval', $options);
    }
}
