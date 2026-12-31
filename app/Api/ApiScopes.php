<?php

namespace App\Api;

/** What a credential may read, and how patients are identified in what it reads. */
class ApiScopes
{
    /** area => [label, what it includes, sensitive] */
    public const AREAS = [
        'patients' => ['Patients', 'The patient list with their details, at the identity level chosen below.', true],
        'appointments' => ['Appointments', 'Bookings: date, time, doctor, branch, type and status.', false],
        'visits' => ['Visits and diagnoses', 'Visit dates, doctor, presenting complaint, and diagnoses with ICD-10 codes.', true],
        'prescriptions' => ['Prescriptions', 'Issued prescriptions: each medicine with strength, dose, frequency and instructions.', true],
        'labs' => ['Lab results', 'Lab orders and their results, with reference ranges, flags and critical values.', true],
        'billing' => ['Billing', 'Finalised invoices with their lines, and payments. Invoice lines name the services, which can reveal health information.', true],
        'reference' => ['Centre reference lists', 'Branches, doctors and the price list. No patient information.', false],
    ];

    /** level => [label, explanation] */
    public const IDENTITY = [
        'none' => ['Anonymous', 'Each patient appears as a code made only for this software. No name, number or details, and the code means nothing to any other software.'],
        'basic' => ['Name and number', "Patient's id, name, patient number, date of birth and sex."],
        'full' => ['Full details', 'Name and number, plus phone numbers, email, address, ID number, employer and insurance.'],
    ];

    public static function valid(array $scopes): array
    {
        return array_values(array_intersect(array_keys(self::AREAS), array_map('strval', $scopes)));
    }
}
