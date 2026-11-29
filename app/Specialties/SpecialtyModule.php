<?php

namespace App\Specialties;

/**
 * Base class for a specialty module. A module declares:
 *  - forms():   structured records the doctor can capture (fields built with F::)
 *  - compute(): scores/calculations derived from a form's data (server-side, stored with the record)
 *  - charts():  time-series or special charts built from saved records
 *
 * Everything else (staff toggle, patient-file tab, consultation panel, patient-context history,
 * validation, signing, amendments, audit) is generic.
 */
abstract class SpecialtyModule
{
    abstract public function key(): string;

    abstract public function name(): string;

    /** Names in Settings → Specialties that this module serves. */
    abstract public function specialties(): array;

    abstract public function description(): string;

    /** @return array<int, array{key:string,title:string,description?:string,fields:array}> */
    abstract public function forms(): array;

    /**
     * Charts. Each: key, title, form, series [[field|computed, label]], unit,
     * optional x (field key; default record date), x_label, x_type (date|linear|log2), y_min, y_max,
     * reverse_y, bands [[from,to,label,color]].
     */
    public function charts(): array
    {
        return [];
    }

    /**
     * Derived values for a form. Return list of
     * ['key'=>, 'label'=>, 'value'=>, 'unit'=>?, 'interpretation'=>?, 'level'=>'normal'|'warn'|'alert'].
     */
    public function compute(string $formKey, array $d): array
    {
        return [];
    }

    /** Fields whose values appear in the one-line history summary (default: first 4 filled). */
    public function summaryFields(string $formKey): array
    {
        return [];
    }

    // ── Generic helpers ─────────────────────────────────────────────

    public function form(string $key): ?array
    {
        foreach ($this->forms() as $f) {
            if ($f['key'] === $key) {
                return $f;
            }
        }
        return null;
    }

    /** Flat list of data fields (no section headings), including repeaters. */
    public function fields(string $formKey): array
    {
        return array_values(array_filter($this->form($formKey)['fields'] ?? [], fn ($f) => $f['type'] !== 'section'));
    }

    public function rules(string $formKey): array
    {
        $rules = [];
        foreach ($this->fields($formKey) as $f) {
            if ($f['type'] === 'repeater') {
                $rules["data.{$f['key']}"] = ['nullable', 'array', 'max:' . ($f['max_items'] ?? 20)];
                foreach ($f['fields'] as $sub) {
                    $rules["data.{$f['key']}.*.{$sub['key']}"] = self::fieldRule($sub, false);
                }
                continue;
            }
            $rules["data.{$f['key']}"] = self::fieldRule($f, !empty($f['required']));
        }
        return $rules;
    }

    public function attributeNames(string $formKey): array
    {
        $names = [];
        foreach ($this->fields($formKey) as $f) {
            $names["data.{$f['key']}"] = $f['label'];
            foreach ($f['fields'] ?? [] as $sub) {
                $names["data.{$f['key']}.*.{$sub['key']}"] = $f['label'] . ' — ' . $sub['label'];
            }
        }
        return $names;
    }

    private static function fieldRule(array $f, bool $required): array
    {
        $r = [$required ? 'required' : 'nullable'];
        switch ($f['type']) {
            case 'number':
                $r[] = !empty($f['integer']) ? 'integer' : 'numeric';
                if (isset($f['min'])) $r[] = 'min:' . $f['min'];
                if (isset($f['max'])) $r[] = 'max:' . $f['max'];
                break;
            case 'date':
                $r[] = 'date';
                break;
            case 'time':
                $r[] = 'date_format:H:i';
                break;
            case 'select':
            case 'radio':
                $r[] = 'in:' . implode(',', array_map(fn ($v) => str_replace(',', '\,', (string) $v), array_keys($f['options'])));
                break;
            case 'checks':
                $r[] = 'array';
                break;
            case 'textarea':
                $r[] = 'string';
                $r[] = 'max:5000';
                break;
            default:
                $r[] = 'string';
                $r[] = 'max:500';
        }
        return $r;
    }

    /** Removes keys not declared in the form so arbitrary payloads can't be stored. */
    public function sanitize(string $formKey, array $data): array
    {
        $clean = [];
        foreach ($this->fields($formKey) as $f) {
            $v = $data[$f['key']] ?? null;
            if ($f['type'] === 'repeater') {
                $rows = [];
                foreach ((array) $v as $row) {
                    $r = [];
                    foreach ($f['fields'] as $sub) {
                        $sv = $row[$sub['key']] ?? null;
                        if ($sv !== null && $sv !== '') $r[$sub['key']] = self::cast($sub, $sv);
                    }
                    if ($r) $rows[] = $r;
                }
                if ($rows) $clean[$f['key']] = $rows;
                continue;
            }
            if ($f['type'] === 'checks') {
                $v = array_values(array_intersect(array_map('strval', (array) $v), array_keys($f['options'])));
                if ($v) $clean[$f['key']] = $v;
                continue;
            }
            if ($v !== null && $v !== '') $clean[$f['key']] = self::cast($f, $v);
        }
        return $clean;
    }

    private static function cast(array $f, $v)
    {
        if ($f['type'] === 'number') return !empty($f['integer']) ? (int) $v : (float) $v;
        if (!empty($f['scored'])) return (int) $v;
        return is_string($v) ? trim($v) : $v;
    }

    /** Human-readable value for display. */
    public function display(array $field, $value): string
    {
        if ($value === null || $value === '' || $value === []) return '—';
        if (in_array($field['type'], ['select', 'radio'], true)) {
            return $field['options'][(string) $value] ?? (string) $value;
        }
        if ($field['type'] === 'checks') {
            return implode(', ', array_map(fn ($v) => $field['options'][$v] ?? $v, (array) $value));
        }
        if ($field['type'] === 'number') {
            $s = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
            return $s . (!empty($field['unit']) ? ' ' . $field['unit'] : '');
        }
        if ($field['type'] === 'date') {
            try { return \Carbon\Carbon::parse($value)->format('d M Y'); } catch (\Throwable) { return (string) $value; }
        }
        return (string) $value;
    }

    public function summarize(string $formKey, array $data, array $computed): string
    {
        $parts = [];
        $visible = array_values(array_filter($computed, fn ($c) => empty($c['hidden'])));
        $rank = ['alert' => 0, 'warn' => 1, 'normal' => 2];
        usort($visible, fn ($a, $b) => ($rank[$a['level'] ?? 'normal'] ?? 2) <=> ($rank[$b['level'] ?? 'normal'] ?? 2));
        foreach (array_slice($visible, 0, 3) as $c) {
            $parts[] = $c['label'] . ': ' . $c['value'] . (!empty($c['unit']) ? ' ' . $c['unit'] : '') . (!empty($c['interpretation']) ? ' (' . $c['interpretation'] . ')' : '');
        }
        $wanted = $this->summaryFields($formKey);
        $dateField = $this->form($formKey)['date_field'] ?? null;
        foreach ($this->fields($formKey) as $f) {
            if (count($parts) >= 4) break;
            if ($wanted && !in_array($f['key'], $wanted, true)) continue;
            if ($f['key'] === $dateField || in_array($f['type'], ['repeater', 'textarea', 'date'], true) || !isset($data[$f['key']])) continue;
            $parts[] = $f['label'] . ': ' . $this->display($f, $data[$f['key']]);
        }
        return mb_substr(implode(' · ', $parts), 0, 500);
    }

    // ── Calculation helpers for subclasses ─────────────────────────

    protected static function n(array $d, string $k): ?float
    {
        return isset($d[$k]) && $d[$k] !== '' && is_numeric($d[$k]) ? (float) $d[$k] : null;
    }

    /** Sum of the given fields; null unless all are present (or $allowPartial). */
    protected static function sum(array $d, array $keys, bool $allowPartial = false): ?float
    {
        $total = 0; $count = 0;
        foreach ($keys as $k) {
            $v = self::n($d, $k);
            if ($v === null) { if (!$allowPartial) return null; continue; }
            $total += $v; $count++;
        }
        return $count ? $total : null;
    }

    protected static function result(string $key, string $label, $value, ?string $interp = null, string $level = 'normal', ?string $unit = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => is_float($value) ? round($value, 2) : $value, 'unit' => $unit, 'interpretation' => $interp, 'level' => $level];
    }

    protected static function band(float $v, array $bands): array
    {
        // $bands: [[upperExclusive|null, label, level], ...] evaluated in order
        foreach ($bands as [$upper, $label, $level]) {
            if ($upper === null || $v < $upper) return [$label, $level];
        }
        return ['', 'normal'];
    }

    protected static function bmi(array $d, string $wKey = 'weight_kg', string $hKey = 'height_cm'): ?array
    {
        $w = self::n($d, $wKey); $h = self::n($d, $hKey);
        if (!$w || !$h) return null;
        $bmi = $w / (($h / 100) ** 2);
        [$i, $l] = self::band($bmi, [[18.5, 'Underweight', 'warn'], [25, 'Healthy weight', 'normal'], [30, 'Overweight', 'warn'], [null, 'Obesity', 'alert']]);
        return self::result('bmi', 'BMI', round($bmi, 1), $i, $l, 'kg/m²');
    }

    // ── Shared field groups & assessments ───────────────────────────

    /** Standard vital signs block. */
    protected static function vitalFields(bool $withAnthro = false): array
    {
        $f = [
            F::integer('sbp', 'Systolic BP', 'mmHg', 50, 280),
            F::integer('dbp', 'Diastolic BP', 'mmHg', 20, 180),
            F::integer('hr', 'Heart rate', 'bpm', 20, 250),
            F::integer('rr', 'Respiratory rate', '/min', 4, 80),
            F::number('temp', 'Temperature', '°C', 30, 44),
            F::integer('spo2', 'SpO₂', '%', 50, 100),
        ];
        if ($withAnthro) {
            $f[] = F::number('weight_kg', 'Weight', 'kg', 0.3, 350);
            $f[] = F::number('height_cm', 'Height', 'cm', 30, 230);
        }
        return $f;
    }

    /** Adult BP category (ACC/AHA 2017 thresholds; ≥180/120 flagged as severe). */
    protected static function bpResult(array $d): ?array
    {
        $s = self::n($d, 'sbp'); $di = self::n($d, 'dbp');
        if ($s === null || $di === null) return null;
        if ($s >= 180 || $di >= 120) return self::result('bp', 'Blood pressure', "$s/$di", 'Severe — urgent assessment', 'alert', 'mmHg');
        if ($s >= 140 || $di >= 90) return self::result('bp', 'Blood pressure', "$s/$di", 'Stage 2 hypertension', 'warn', 'mmHg');
        if ($s >= 130 || $di >= 80) return self::result('bp', 'Blood pressure', "$s/$di", 'Stage 1 hypertension', 'warn', 'mmHg');
        if ($s >= 120) return self::result('bp', 'Blood pressure', "$s/$di", 'Elevated', 'normal', 'mmHg');
        if ($s < 90) return self::result('bp', 'Blood pressure', "$s/$di", 'Hypotension', 'warn', 'mmHg');
        return self::result('bp', 'Blood pressure', "$s/$di", 'Normal', 'normal', 'mmHg');
    }

    /** Glasgow Coma Scale fields (eye/verbal/motor). */
    protected static function gcsFields(string $p = 'gcs_'): array
    {
        return [
            F::score($p . 'e', 'GCS eye', [4 => 'Spontaneous', 3 => 'To sound', 2 => 'To pressure', 1 => 'None']),
            F::score($p . 'v', 'GCS verbal', [5 => 'Oriented', 4 => 'Confused', 3 => 'Words', 2 => 'Sounds', 1 => 'None']),
            F::score($p . 'm', 'GCS motor', [6 => 'Obeys commands', 5 => 'Localising', 4 => 'Normal flexion', 3 => 'Abnormal flexion', 2 => 'Extension', 1 => 'None']),
        ];
    }

    protected static function gcsResult(array $d, string $p = 'gcs_'): ?array
    {
        $t = self::sum($d, [$p . 'e', $p . 'v', $p . 'm']);
        if ($t === null) return null;
        [$i, $l] = self::band($t, [[9, 'Severe (≤ 8)', 'alert'], [13, 'Moderate (9–12)', 'warn'], [null, 'Mild / normal (13–15)', 'normal']]);
        return self::result('gcs', 'GCS', (int) $t . '/15', $i, $l);
    }

    /**
     * NEWS2 (Royal College of Physicians 2017) using scale 1 for SpO₂.
     * Needs rr, spo2, sbp, hr, temp, consciousness (alert|cvpu) and on_oxygen (yes|no).
     */
    protected static function news2(array $d): ?array
    {
        $rr = self::n($d, 'rr'); $sp = self::n($d, 'spo2'); $sbp = self::n($d, 'sbp'); $hr = self::n($d, 'hr'); $t = self::n($d, 'temp');
        if (in_array(null, [$rr, $sp, $sbp, $hr, $t], true) || empty($d['consciousness'])) return null;
        $score = 0; $red = false;
        $add = function (int $pts) use (&$score, &$red) { $score += $pts; if ($pts === 3) $red = true; };
        $add($rr <= 8 ? 3 : ($rr <= 11 ? 1 : ($rr <= 20 ? 0 : ($rr <= 24 ? 2 : 3))));
        $add($sp <= 91 ? 3 : ($sp <= 93 ? 2 : ($sp <= 95 ? 1 : 0)));
        $add(($d['on_oxygen'] ?? 'no') === 'yes' ? 2 : 0);
        $add($sbp <= 90 ? 3 : ($sbp <= 100 ? 2 : ($sbp <= 110 ? 1 : ($sbp <= 219 ? 0 : 3))));
        $add($hr <= 40 ? 3 : ($hr <= 50 ? 1 : ($hr <= 90 ? 0 : ($hr <= 110 ? 1 : ($hr <= 130 ? 2 : 3)))));
        $add($d['consciousness'] === 'alert' ? 0 : 3);
        $add($t <= 35.0 ? 3 : ($t <= 36.0 ? 1 : ($t <= 38.0 ? 0 : ($t <= 39.0 ? 1 : 2))));
        if ($score >= 7) return self::result('news2', 'NEWS2', $score, 'High — emergency response', 'alert');
        if ($score >= 5) return self::result('news2', 'NEWS2', $score, 'Medium — urgent review', 'alert');
        if ($red) return self::result('news2', 'NEWS2', $score, 'Low–medium (single parameter 3) — urgent ward review', 'warn');
        return self::result('news2', 'NEWS2', $score, 'Low', $score === 0 ? 'normal' : 'warn');
    }

    protected static function planFields(): array
    {
        return [
            F::section('Assessment & plan'),
            F::textarea('assessment', 'Assessment'),
            F::textarea('plan', 'Plan'),
            F::date('review_date', 'Review / follow-up date'),
        ];
    }
}
