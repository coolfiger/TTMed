<?php

namespace App\Integrations\Records;

use Carbon\CarbonImmutable;

/**
 * Maps FHIR R4 resources to TTMed records. Unknown resource types are ignored.
 * Clinical resources reference their patient as "Patient/{id}"; that id is the external
 * patient id used for matching and linking.
 */
class FhirR4Mapper
{
    public const RESOURCE_TYPES = [
        'Patient', 'AllergyIntolerance', 'Condition', 'MedicationStatement', 'MedicationRequest',
        'Observation', 'Immunization', 'Encounter', 'DiagnosticReport',
    ];

    /** @param array $opts national_id_system, passport_system */
    public function __construct(private array $opts = []) {}

    /** @return Normalised[] */
    public function map(array $r): array
    {
        $type = $r['resourceType'] ?? null;
        $id = (string) ($r['id'] ?? '');
        if (!$type || $id === '') return [];

        return match ($type) {
            'Patient'             => array_filter([$this->patient($r, $id)]),
            'AllergyIntolerance'  => array_filter([$this->allergy($r, $id)]),
            'Condition'           => array_filter([$this->condition($r, $id)]),
            'MedicationStatement', 'MedicationRequest' => array_filter([$this->medication($r, $id, $type)]),
            'Observation'         => $this->observation($r, $id),
            'Immunization'        => array_filter([$this->immunization($r, $id)]),
            'Encounter'           => array_filter([$this->encounter($r, $id)]),
            'DiagnosticReport'    => array_filter([$this->report($r, $id)]),
            default               => [],
        };
    }

    /** Flatten a Bundle (any type) or NDJSON text into resources. */
    public static function resources(string $content): array
    {
        $content = trim($content);
        $json = json_decode($content, true);
        if (is_array($json)) {
            if (($json['resourceType'] ?? null) === 'Bundle') {
                return array_values(array_filter(array_map(fn ($e) => $e['resource'] ?? null, $json['entry'] ?? [])));
            }
            if (isset($json['resourceType'])) return [$json];
            if (array_is_list($json)) return array_values(array_filter($json, 'is_array'));
        }
        $out = [];
        foreach (preg_split('/\r?\n/', $content) as $i => $line) {
            if (trim($line) === '') continue;
            $r = json_decode($line, true);
            if (!is_array($r) || !isset($r['resourceType'])) {
                throw new RecordFormatException('Line ' . ($i + 1) . ' is not a FHIR resource.');
            }
            $out[] = $r;
        }
        if (!$out) throw new RecordFormatException('No FHIR resources found in the file.');
        return $out;
    }

    private function patient(array $r, string $id): ?Normalised
    {
        $name = $this->pickName($r['name'] ?? []);
        $given = $name['given'] ?? [];
        $phone = $email = null;
        foreach ($r['telecom'] ?? [] as $t) {
            if (($t['system'] ?? '') === 'phone' && (!$phone || ($t['use'] ?? '') === 'mobile')) $phone = $t['value'] ?? null;
            if (($t['system'] ?? '') === 'email' && !$email) $email = $t['value'] ?? null;
        }
        $addr = $r['address'][0] ?? [];

        $p = array_filter([
            'first_name'      => $given[0] ?? null,
            'middle_name'     => isset($given[1]) ? implode(' ', array_slice($given, 1)) : null,
            'last_name'       => $name['family'] ?? null,
            'gender'          => ['male' => 'M', 'female' => 'F', 'other' => 'O'][$r['gender'] ?? ''] ?? null,
            'date_of_birth'   => $this->date($r['birthDate'] ?? null),
            'national_id'     => $this->identifier($r, $this->opts['national_id_system'] ?? null, ['NI', 'NIIP', 'NNTTO', 'SB']),
            'passport_number' => $this->identifier($r, $this->opts['passport_system'] ?? null, ['PPN']),
            'phone_primary'   => $phone,
            'email'           => $email,
            'address'         => isset($addr['line']) ? implode(', ', (array) $addr['line']) : ($addr['text'] ?? null),
            'city'            => $addr['city'] ?? null,
            'is_deceased'     => !empty($r['deceasedBoolean']) || !empty($r['deceasedDateTime']) ? true : null,
        ], fn ($v) => $v !== null && $v !== '');

        return new Normalised('patient', $id, $id, $p);
    }

    private function allergy(array $r, string $id): ?Normalised
    {
        $allergen = $this->concept($r['code'] ?? null);
        if (!$allergen) return null;
        $reaction = $r['reaction'][0] ?? [];
        $severity = match (true) {
            ($reaction['severity'] ?? null) === 'severe', ($r['criticality'] ?? null) === 'high' => 'severe',
            ($reaction['severity'] ?? null) === 'moderate' => 'moderate',
            ($reaction['severity'] ?? null) === 'mild' => 'mild',
            default => null,
        };
        $status = $this->code($r['clinicalStatus'] ?? null);

        return new Normalised('allergy', $id, $this->ref($r['patient'] ?? null), array_filter([
            'allergen'  => mb_substr($allergen, 0, 150),
            'reaction'  => $this->concept($reaction['manifestation'][0] ?? null),
            'severity'  => $severity,
            'is_active' => !in_array($status, ['inactive', 'resolved'], true),
        ], fn ($v) => $v !== null));
    }

    private function condition(array $r, string $id): ?Normalised
    {
        $name = $this->concept($r['code'] ?? null);
        if (!$name) return null;
        $status = match ($this->code($r['clinicalStatus'] ?? null)) {
            'resolved', 'inactive' => 'resolved',
            'remission' => 'in_remission',
            default => 'active',
        };
        return new Normalised('condition', $id, $this->ref($r['subject'] ?? $r['patient'] ?? null), array_filter([
            'condition_name' => mb_substr($name, 0, 200),
            'diagnosed_date' => $this->date($r['onsetDateTime'] ?? $r['recordedDate'] ?? null),
            'status'         => $status,
            'notes'          => $r['note'][0]['text'] ?? null,
        ], fn ($v) => $v !== null));
    }

    private function medication(array $r, string $id, string $type): ?Normalised
    {
        $name = $this->concept($r['medicationCodeableConcept'] ?? $r['medication']['concept'] ?? null)
            ?? ($r['medicationReference']['display'] ?? null);
        if (!$name) return null;
        $dose = $r['dosage'][0] ?? $r['dosageInstruction'][0] ?? [];
        $period = $r['effectivePeriod'] ?? [];
        $status = $r['status'] ?? '';

        return new Normalised('medication', $type . '/' . $id, $this->ref($r['subject'] ?? null), array_filter([
            'medication_name' => mb_substr($name, 0, 150),
            'dosage'          => isset($dose['text']) ? mb_substr($dose['text'], 0, 100) : null,
            'route'           => $this->concept($dose['route'] ?? null),
            'start_date'      => $this->date($period['start'] ?? $r['effectiveDateTime'] ?? $r['authoredOn'] ?? null),
            'end_date'        => $this->date($period['end'] ?? null),
            'is_current'      => in_array($status, ['active', 'intended', 'on-hold', 'draft'], true),
            'prescribed_by'   => $r['requester']['display'] ?? $r['informationSource']['display'] ?? null,
        ], fn ($v) => $v !== null));
    }

    /** @return Normalised[] */
    private function observation(array $r, string $id): array
    {
        $patient = $this->ref($r['subject'] ?? null);
        $when = $this->datetime($r['effectiveDateTime'] ?? $r['effectivePeriod']['start'] ?? $r['issued'] ?? null);
        $codes = array_column($r['code']['coding'] ?? [], 'code');

        $vitals = [];
        if (array_intersect($codes, VitalCodes::BP_PANEL) || isset($r['component'])) {
            foreach ($r['component'] ?? [] as $c) {
                foreach (array_column($c['code']['coding'] ?? [], 'code') as $code) {
                    if ($f = VitalCodes::field($code)) {
                        $v = VitalCodes::convert($f, $c['valueQuantity']['value'] ?? null, $c['valueQuantity']['code'] ?? $c['valueQuantity']['unit'] ?? null);
                        if ($v !== null) $vitals[$f] = $v;
                    }
                }
            }
        }
        foreach ($codes as $code) {
            if ($f = VitalCodes::field($code)) {
                $v = VitalCodes::convert($f, $r['valueQuantity']['value'] ?? null, $r['valueQuantity']['code'] ?? $r['valueQuantity']['unit'] ?? null);
                if ($v !== null) $vitals[$f] = $v;
            }
        }
        if ($vitals && $when) {
            return [new Normalised('vital', $id, $patient, ['recorded_at' => $when] + $vitals)];
        }

        $title = $this->concept($r['code'] ?? null);
        if (!$title) return [];
        return [new Normalised('observation', $id, $patient, array_filter([
            'occurred_at' => $when,
            'title'       => mb_substr($title, 0, 255),
            'detail'      => $this->observationValue($r),
            'performer'   => $r['performer'][0]['display'] ?? null,
        ], fn ($v) => $v !== null))];
    }

    private function immunization(array $r, string $id): ?Normalised
    {
        $vaccine = $this->concept($r['vaccineCode'] ?? null);
        if (!$vaccine) return null;
        return new Normalised('immunization', $id, $this->ref($r['patient'] ?? null), array_filter([
            'occurred_at' => $this->datetime($r['occurrenceDateTime'] ?? null),
            'title'       => mb_substr($vaccine, 0, 255),
            'detail'      => implode(' · ', array_filter([
                ($r['status'] ?? null) && $r['status'] !== 'completed' ? 'Status: ' . $r['status'] : null,
                isset($r['lotNumber']) ? 'Lot ' . $r['lotNumber'] : null,
                isset($r['protocolApplied'][0]['doseNumberPositiveInt']) ? 'Dose ' . $r['protocolApplied'][0]['doseNumberPositiveInt'] : null,
            ])) ?: null,
            'performer'   => $r['performer'][0]['actor']['display'] ?? null,
            'facility'    => $r['location']['display'] ?? null,
        ], fn ($v) => $v !== null));
    }

    private function encounter(array $r, string $id): ?Normalised
    {
        $type = $this->concept($r['type'][0] ?? null) ?? ($r['class']['display'] ?? $r['class']['code'] ?? 'Visit');
        $reason = $this->concept($r['reasonCode'][0] ?? null);
        return new Normalised('encounter', $id, $this->ref($r['subject'] ?? null), array_filter([
            'occurred_at' => $this->datetime($r['period']['start'] ?? null),
            'title'       => mb_substr(ucfirst($type), 0, 255),
            'detail'      => $reason ? 'Reason: ' . $reason : null,
            'performer'   => $r['participant'][0]['individual']['display'] ?? null,
            'facility'    => $r['serviceProvider']['display'] ?? $r['location'][0]['location']['display'] ?? null,
        ], fn ($v) => $v !== null));
    }

    private function report(array $r, string $id): ?Normalised
    {
        $title = $this->concept($r['code'] ?? null);
        if (!$title) return null;
        return new Normalised('observation', 'DiagnosticReport/' . $id, $this->ref($r['subject'] ?? null), array_filter([
            'occurred_at' => $this->datetime($r['effectiveDateTime'] ?? $r['issued'] ?? null),
            'title'       => mb_substr($title, 0, 255),
            'detail'      => $r['conclusion'] ?? null,
            'performer'   => $r['performer'][0]['display'] ?? null,
        ], fn ($v) => $v !== null));
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function observationValue(array $r): ?string
    {
        $q = $r['valueQuantity'] ?? null;
        $val = match (true) {
            is_array($q) => trim(($q['value'] ?? '') . ' ' . ($q['unit'] ?? $q['code'] ?? '')),
            isset($r['valueString']) => $r['valueString'],
            isset($r['valueCodeableConcept']) => $this->concept($r['valueCodeableConcept']),
            isset($r['valueBoolean']) => $r['valueBoolean'] ? 'Yes' : 'No',
            default => null,
        };
        $interp = $this->concept($r['interpretation'][0] ?? null);
        $range = $r['referenceRange'][0]['text'] ?? (isset($r['referenceRange'][0]['low']['value'], $r['referenceRange'][0]['high']['value'])
            ? $r['referenceRange'][0]['low']['value'] . '–' . $r['referenceRange'][0]['high']['value'] : null);
        $out = implode(' · ', array_filter([$val, $interp ? "($interp)" : null, $range ? "ref $range" : null]));
        return $out !== '' ? mb_substr($out, 0, 2000) : null;
    }

    private function pickName(array $names): array
    {
        foreach ($names as $n) if (($n['use'] ?? '') === 'official') return $n;
        return $names[0] ?? [];
    }

    private function identifier(array $r, ?string $system, array $typeCodes): ?string
    {
        foreach ($r['identifier'] ?? [] as $i) {
            if ($system && ($i['system'] ?? null) === $system) return $i['value'] ?? null;
        }
        foreach ($r['identifier'] ?? [] as $i) {
            $codes = array_column($i['type']['coding'] ?? [], 'code');
            if (array_intersect($codes, $typeCodes)) return $i['value'] ?? null;
        }
        return null;
    }

    private function concept(?array $c): ?string
    {
        if (!$c) return null;
        if (!empty($c['text'])) return trim($c['text']);
        foreach ($c['coding'] ?? [] as $cd) if (!empty($cd['display'])) return trim($cd['display']);
        return isset($c['coding'][0]['code']) ? (string) $c['coding'][0]['code'] : null;
    }

    private function code(?array $c): ?string
    {
        return $c['coding'][0]['code'] ?? null;
    }

    private function ref(?array $ref): ?string
    {
        $r = $ref['reference'] ?? null;
        if (!$r) return null;
        $r = preg_replace('#^.*/(Patient/[^/]+)(/_history/.*)?$#', '$1', $r);
        return str_starts_with($r, 'Patient/') ? substr($r, 8) : null;
    }

    private function date(?string $v): ?string
    {
        if (!$v) return null;
        try { return CarbonImmutable::parse(strlen($v) === 4 ? "$v-01-01" : (strlen($v) === 7 ? "$v-01" : $v))->toDateString(); }
        catch (\Throwable) { return null; }
    }

    private function datetime(?string $v): ?string
    {
        if (!$v) return null;
        try { return CarbonImmutable::parse($v)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'); }
        catch (\Throwable) { return null; }
    }
}
