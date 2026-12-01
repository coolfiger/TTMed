<?php

namespace App\Integrations\Records;

/**
 * One record pulled from an outside system, mapped to TTMed's vocabulary.
 *
 * resource_type: patient | allergy | condition | medication | vital | immunization | encounter | observation
 * payload keys by type:
 *   patient     first_name, last_name, middle_name, gender (M/F/O), date_of_birth (Y-m-d), national_id,
 *               passport_number, phone_primary, email, address, city, blood_type
 *   allergy     allergen, reaction, severity (mild|moderate|severe|life_threatening)
 *   condition   condition_name, diagnosed_date, status (active|resolved|in_remission|chronic), notes
 *   medication  medication_name, dosage, frequency, route, start_date, end_date, is_current, prescribed_by
 *   vital       recorded_at, systolic_bp, diastolic_bp, pulse_rate, respiratory_rate, oxygen_saturation,
 *               temperature, weight_kg, height_cm, blood_glucose
 *   immunization/encounter/observation (read-only history)  occurred_at, title, detail, performer, facility
 */
final class Normalised
{
    public function __construct(
        public string $resourceType,
        public string $externalId,
        public ?string $externalPatientId,
        public array $payload,
    ) {}

    public function hash(): string
    {
        $p = $this->payload;
        ksort($p);
        return hash('sha256', $this->resourceType . '|' . json_encode($p));
    }
}
