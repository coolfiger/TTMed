<?php

namespace App\ClaimForms;

/**
 * What can be placed on a claim form, and how each value is written.
 *
 * A form's layout is a list of boxes. Each box is:
 *   id      short unique id
 *   page    0-based page number
 *   x y w h position and size as fractions of the page (0..1, from the top left)
 *   type    text   a value from the visit (key)
 *           list   one value per row, e.g. each service on the bill (key, rows, gap)
 *           check  an X in a tick box; ticked when key equals "equals", or by staff
 *           manual a blank staff fill in when printing (label)
 *           static the same text on every claim (text)
 *   key     one of KEYS / LIST_KEYS
 *   label   what staff see for manual boxes and tick boxes
 *   size    font size in points (shrinks to fit)
 *   align   L, C or R
 *   date    PHP date format for dates (default d/m/Y)
 *   case    none or upper
 *   money   plain (150.00) or dollar ($150.00)
 *   rows    list: how many rows the form has room for
 *   gap     list: distance between rows, as a fraction of the page height
 *   equals  check: tick when the value equals this (e.g. F for female)
 *   text    static: the text
 */
class ClaimFields
{
    public const TYPES = ['text' => 'Value from the visit', 'list' => 'List (one row each)', 'check' => 'Tick box', 'manual' => 'Filled in when printing', 'static' => 'Fixed text'];

    /** key => [label, group, sample, kind] (kind: text, date, money) */
    public const KEYS = [
        'patient.surname' => ['Surname', 'Patient', 'Baptiste', 'text'],
        'patient.first_name' => ['First name', 'Patient', 'Andrea', 'text'],
        'patient.full_name' => ['Full name', 'Patient', 'Andrea Baptiste', 'text'],
        'patient.dob' => ['Date of birth', 'Patient', '1984-03-12', 'date'],
        'patient.age' => ['Age', 'Patient', '42', 'text'],
        'patient.sex' => ['Sex (M/F)', 'Patient', 'F', 'text'],
        'patient.sex_word' => ['Sex (Male/Female)', 'Patient', 'Female', 'text'],
        'patient.national_id' => ['ID number', 'Patient', '19840312045', 'text'],
        'patient.address' => ['Address', 'Patient', '12 Maraval Road, Port of Spain', 'text'],
        'patient.phone' => ['Phone', 'Patient', '(868) 777-1234', 'text'],
        'patient.email' => ['Email', 'Patient', 'andrea@example.com', 'text'],
        'patient.employer' => ['Employer', 'Patient', 'Republic Bank', 'text'],
        'patient.number' => ['Patient number', 'Patient', 'PT-900001', 'text'],
        'policy.insurer' => ['Insurer', 'Insurance', 'Beacon Insurance', 'text'],
        'policy.number' => ['Policy / member number', 'Insurance', 'BHP-204871', 'text'],
        'policy.group_number' => ['Group / certificate number', 'Insurance', 'GRP-5521', 'text'],
        'visit.date' => ['Date of visit', 'Visit', '2026-12-31', 'date'],
        'visit.complaint' => ['Complaint / symptoms', 'Visit', 'Fever and cough for 3 days', 'text'],
        'diagnosis.code' => ['Main diagnosis code (ICD-10)', 'Visit', 'J06.9', 'text'],
        'diagnosis.text' => ['Main diagnosis', 'Visit', 'Acute upper respiratory infection', 'text'],
        'diagnosis.code_text' => ['Main diagnosis with code', 'Visit', 'J06.9 Acute upper respiratory infection', 'text'],
        'diagnosis.all_codes' => ['All diagnosis codes', 'Visit', 'J06.9, R50.9', 'text'],
        'diagnosis.all' => ['All diagnoses with codes', 'Visit', 'J06.9 Acute URTI; R50.9 Fever', 'text'],
        'invoice.number' => ['Invoice number', 'Bill', 'INV-20261231-014', 'text'],
        'invoice.date' => ['Invoice date', 'Bill', '2026-12-31', 'date'],
        'invoice.visit_fee' => ['Consultation fee', 'Bill', '35000', 'money'],
        'invoice.subtotal' => ['Subtotal', 'Bill', '52500', 'money'],
        'invoice.total' => ['Total charged', 'Bill', '52500', 'money'],
        'invoice.paid' => ['Amount paid', 'Bill', '10000', 'money'],
        'invoice.due' => ['Balance due', 'Bill', '42500', 'money'],
        'invoice.insurance_portion' => ['Insurance portion', 'Bill', '42500', 'money'],
        'doctor.name' => ['Doctor', 'Doctor', 'Dr. Kavita Ramdial', 'text'],
        'doctor.registration' => ['Medical Board registration no.', 'Doctor', 'MBTT 4471', 'text'],
        'doctor.specialty' => ['Specialty', 'Doctor', 'Family Medicine', 'text'],
        'centre.name' => ['Centre name', 'Centre', 'Sunrise Family Clinic', 'text'],
        'centre.branch' => ['Branch', 'Centre', 'Main branch', 'text'],
        'centre.address' => ['Centre address', 'Centre', '5 Eastern Main Road, Tunapuna', 'text'],
        'centre.phone' => ['Centre phone', 'Centre', '(868) 645-0000', 'text'],
        'centre.email' => ['Centre email', 'Centre', 'info@sunrise.tt', 'text'],
        'today' => ["Today's date", 'Other', '2026-12-31', 'date'],
    ];

    /** Repeating values for list boxes: key => [label, sample rows, kind] */
    public const LIST_KEYS = [
        'services.description' => ['Service description', ['Consultation', 'Full blood count', 'Paracetamol 500mg x20'], 'text'],
        'services.date' => ['Service date', ['2026-12-31', '2026-12-31', '2026-12-31'], 'date'],
        'services.quantity' => ['Quantity', ['1', '1', '20'], 'text'],
        'services.amount' => ['Amount', ['35000', '15000', '2500'], 'money'],
        'diagnoses.code' => ['Diagnosis code', ['J06.9', 'R50.9'], 'text'],
        'diagnoses.text' => ['Diagnosis', ['Acute upper respiratory infection', 'Fever'], 'text'],
        'diagnoses.code_text' => ['Diagnosis with code', ['J06.9 Acute URTI', 'R50.9 Fever'], 'text'],
    ];

    public const DATE_FORMATS = ['d/m/Y' => '31/12/2026', 'd/m/y' => '31/12/26', 'm/d/Y' => '12/31/2026', 'd-M-Y' => '31-Dec-2026', 'j F Y' => '31 December 2026', 'Y-m-d' => '2026-12-31'];

    public static function kind(string $key): string
    {
        return self::KEYS[$key][3] ?? self::LIST_KEYS[$key][2] ?? 'text';
    }

    /** Write one raw value the way the box asks. */
    public static function format(mixed $raw, array $field): string
    {
        if ($raw === null || $raw === '') return '';
        $kind = isset($field['key']) ? self::kind($field['key']) : 'text';
        $out = match ($kind) {
            'date' => self::date($raw, $field['date'] ?? 'd/m/Y'),
            'money' => (($field['money'] ?? 'plain') === 'dollar' ? '$' : '') . number_format(((int) $raw) / 100, 2),
            default => (string) $raw,
        };
        return ($field['case'] ?? 'none') === 'upper' ? mb_strtoupper($out) : $out;
    }

    private static function date(mixed $raw, string $format): string
    {
        try {
            return \Illuminate\Support\Carbon::parse($raw)->format(array_key_exists($format, self::DATE_FORMATS) ? $format : 'd/m/Y');
        } catch (\Throwable) {
            return (string) $raw;
        }
    }

    /** Clean a layout sent from the mapper: known types and keys only, numbers in range. */
    public static function sanitise(array $fields, int $pageCount): array
    {
        $out = [];
        $ids = [];
        foreach (array_slice($fields, 0, 400) as $f) {
            if (!is_array($f)) continue;
            $type = (string) ($f['type'] ?? '');
            if (!array_key_exists($type, self::TYPES)) continue;
            $key = (string) ($f['key'] ?? '');
            if ($type === 'text' && !array_key_exists($key, self::KEYS)) continue;
            if ($type === 'list' && !array_key_exists($key, self::LIST_KEYS)) continue;
            if ($type === 'check' && $key !== '' && !array_key_exists($key, self::KEYS)) $key = '';
            $num = fn ($v, $min, $max, $d) => is_numeric($v) ? max($min, min($max, (float) $v)) : $d;
            $id = preg_replace('/[^a-z0-9]/i', '', (string) ($f['id'] ?? '')) ?: bin2hex(random_bytes(4));
            while (isset($ids[$id])) $id .= 'x';
            $ids[$id] = true;
            $out[] = array_filter([
                'id' => mb_substr($id, 0, 16), 'page' => (int) $num($f['page'] ?? 0, 0, max(0, $pageCount - 1), 0), 'type' => $type,
                'x' => round($num($f['x'] ?? 0, 0, 1, 0), 5), 'y' => round($num($f['y'] ?? 0, 0, 1, 0), 5),
                'w' => round($num($f['w'] ?? 0.1, 0.005, 1, 0.1), 5), 'h' => round($num($f['h'] ?? 0.02, 0.004, 1, 0.02), 5),
                'key' => in_array($type, ['text', 'list', 'check'], true) ? $key : null,
                'label' => in_array($type, ['manual', 'check'], true) ? mb_substr(trim((string) ($f['label'] ?? '')), 0, 80) : null,
                'size' => (float) $num($f['size'] ?? 9, 5, 20, 9),
                'align' => in_array($f['align'] ?? 'L', ['L', 'C', 'R'], true) ? ($f['align'] ?? 'L') : 'L',
                'date' => array_key_exists($f['date'] ?? '', self::DATE_FORMATS) ? $f['date'] : null,
                'case' => ($f['case'] ?? '') === 'upper' ? 'upper' : null,
                'money' => ($f['money'] ?? '') === 'dollar' ? 'dollar' : null,
                'rows' => $type === 'list' ? (int) $num($f['rows'] ?? 5, 1, 40, 5) : null,
                'gap' => $type === 'list' ? round($num($f['gap'] ?? 0.02, 0.004, 0.2, 0.02), 5) : null,
                'equals' => $type === 'check' && $key !== '' ? mb_substr((string) ($f['equals'] ?? ''), 0, 60) : null,
                'text' => $type === 'static' ? mb_substr((string) ($f['text'] ?? ''), 0, 300) : null,
                'multiline' => !empty($f['multiline']) && in_array($type, ['text', 'manual', 'static'], true) ? true : null,
            ], fn ($v) => $v !== null);
        }
        return $out;
    }

    /** What a box is called on the fill-in page. */
    public static function boxLabel(array $f): string
    {
        return match ($f['type']) {
            'text' => self::KEYS[$f['key']][0] ?? $f['key'],
            'list' => self::LIST_KEYS[$f['key']][0] ?? $f['key'],
            'check' => ($f['label'] ?? '') !== '' ? $f['label'] : ((self::KEYS[$f['key'] ?? ''][0] ?? 'Tick box') . ' is ' . ($f['equals'] ?? '')),
            'manual' => ($f['label'] ?? '') !== '' ? $f['label'] : 'Write in',
            default => 'Fixed text',
        };
    }

    /** Sample values for a test print. */
    public static function sample(): array
    {
        $v = array_map(fn ($k) => $k[2], self::KEYS);
        foreach (self::LIST_KEYS as $k => $d) $v[$k] = $d[1];
        return $v;
    }
}
