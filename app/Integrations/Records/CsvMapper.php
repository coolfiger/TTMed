<?php

namespace App\Integrations\Records;

use Carbon\CarbonImmutable;

/**
 * CSV patient lists. First row is a header; column names are matched case-insensitively.
 * Recognised columns: external_id (or mrn / patient_id / id), first_name, last_name, middle_name,
 * gender (or sex), date_of_birth (or dob), national_id, passport_number, phone, email, address,
 * city, blood_type, allergies, conditions, medications (the last three are ";"-separated lists).
 * Dates may be YYYY-MM-DD or DD/MM/YYYY.
 */
class CsvMapper
{
    private const ALIASES = [
        'external_id' => ['external_id', 'mrn', 'patient_id', 'id', 'record_number', 'chart_number'],
        'first_name' => ['first_name', 'firstname', 'given_name', 'first'],
        'last_name' => ['last_name', 'lastname', 'surname', 'family_name', 'last'],
        'middle_name' => ['middle_name', 'middlename', 'middle'],
        'gender' => ['gender', 'sex'],
        'date_of_birth' => ['date_of_birth', 'dob', 'birth_date', 'birthdate'],
        'national_id' => ['national_id', 'id_number', 'national_id_number', 'nid'],
        'passport_number' => ['passport_number', 'passport'],
        'phone_primary' => ['phone', 'phone_primary', 'mobile', 'cell', 'telephone'],
        'email' => ['email', 'email_address'],
        'address' => ['address', 'street', 'address_line'],
        'city' => ['city', 'town'],
        'blood_type' => ['blood_type', 'blood_group'],
        'allergies' => ['allergies', 'allergy'],
        'conditions' => ['conditions', 'diagnoses', 'problems'],
        'medications' => ['medications', 'current_medications'],
    ];

    /** @return Normalised[] */
    public function map(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        if (count($lines) < 2) throw new RecordFormatException('The CSV has no data rows.');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $h), '_')), str_getcsv(array_shift($lines), ',', '"', ''));
        $col = [];
        foreach (self::ALIASES as $field => $names) {
            foreach ($names as $n) {
                $i = array_search($n, $header, true);
                if ($i !== false) { $col[$field] = $i; break; }
            }
        }
        if (!isset($col['first_name'], $col['last_name'])) {
            throw new RecordFormatException('The CSV needs first_name and last_name columns.');
        }

        $out = [];
        foreach ($lines as $n => $line) {
            if (trim($line) === '') continue;
            $row = str_getcsv($line, ',', '"', '');
            $get = fn (string $f) => isset($col[$f]) ? trim($row[$col[$f]] ?? '') : '';
            $ext = $get('external_id') ?: 'row-' . substr(sha1(mb_strtolower($get('first_name') . '|' . $get('last_name') . '|' . $get('date_of_birth') . '|' . $get('national_id'))), 0, 20);

            $g = strtoupper(substr($get('gender'), 0, 1));
            $out[] = new Normalised('patient', $ext, $ext, array_filter([
                'first_name' => $get('first_name'), 'last_name' => $get('last_name'), 'middle_name' => $get('middle_name'),
                'gender' => in_array($g, ['M', 'F', 'O'], true) ? $g : null,
                'date_of_birth' => $this->date($get('date_of_birth')),
                'national_id' => $get('national_id'), 'passport_number' => $get('passport_number'),
                'phone_primary' => $get('phone_primary'), 'email' => $get('email'),
                'address' => $get('address'), 'city' => $get('city'),
                'blood_type' => in_array(strtoupper($get('blood_type')), ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true) ? strtoupper($get('blood_type')) : null,
            ], fn ($v) => $v !== null && $v !== ''));

            foreach (['allergies' => ['allergy', 'allergen', 150], 'conditions' => ['condition', 'condition_name', 200], 'medications' => ['medication', 'medication_name', 150]] as $listCol => [$type, $field, $max]) {
                foreach (array_filter(array_map('trim', explode(';', $get($listCol)))) as $item) {
                    $payload = [$field => mb_substr($item, 0, $max)];
                    if ($type === 'allergy') $payload['is_active'] = true;
                    if ($type === 'condition') $payload['status'] = 'active';
                    if ($type === 'medication') $payload['is_current'] = true;
                    $out[] = new Normalised($type, $ext . ':' . $type . ':' . mb_strtolower($item), $ext, $payload);
                }
            }
        }
        return $out;
    }

    private function date(string $v): ?string
    {
        if ($v === '') return null;
        try {
            if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
            }
            return CarbonImmutable::parse($v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
