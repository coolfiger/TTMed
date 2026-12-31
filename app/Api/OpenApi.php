<?php

namespace App\Api;

/** The OpenAPI 3.1 description of the API, for tools that generate clients or test requests. */
class OpenApi
{
    public static function spec(string $base): array
    {
        $str = ['type' => 'string'];
        $nstr = ['type' => ['string', 'null']];
        $int = ['type' => 'integer'];
        $nint = ['type' => ['integer', 'null']];
        $bool = ['type' => 'boolean'];
        $ts = ['type' => ['string', 'null'], 'format' => 'date-time'];
        $date = ['type' => ['string', 'null'], 'format' => 'date'];
        $money = ['type' => 'integer', 'description' => 'Amount in cents (TTD). 36500 = TT$365.00.'];
        $ref = fn ($n) => ['$ref' => "#/components/schemas/{$n}"];
        $named = ['type' => ['object', 'null'], 'properties' => ['id' => $int, 'name' => $nstr]];

        $list = fn (string $schema) => ['type' => 'object', 'required' => ['data', 'has_more', 'next_cursor'], 'properties' => [
            'data' => ['type' => 'array', 'items' => $ref($schema)], 'has_more' => $bool, 'next_cursor' => $nstr]];

        $paging = [
            ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50], 'description' => 'Records per page.'],
            ['name' => 'cursor', 'in' => 'query', 'schema' => $str, 'description' => 'next_cursor from the previous page.'],
            ['name' => 'updated_since', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date-time'], 'description' => 'Only records created or changed at or after this time. Use it to sync changes.'],
        ];
        $patientFilter = ['name' => 'patient', 'in' => 'query', 'schema' => $str, 'description' => 'Only this patient (a pat_… id). Not available with anonymous identity.'];
        $dateFilters = [
            ['name' => 'from', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'On or after this date.'],
            ['name' => 'to', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'On or before this date.'],
        ];
        $errors = ['401' => ['$ref' => '#/components/responses/Unauthorized'], '403' => ['$ref' => '#/components/responses/Forbidden'],
            '429' => ['$ref' => '#/components/responses/TooMany'], '503' => ['$ref' => '#/components/responses/Disabled']];
        $get = function (string $summary, string $scope, string $schema, array $params = [], string $desc = '') use ($list, $paging, $errors) {
            return ['get' => ['summary' => $summary, 'description' => $desc, 'tags' => [ApiScopes::AREAS[$scope][0] ?? $scope],
                'security' => [['bearer' => [$scope]]], 'parameters' => array_merge($paging, $params),
                'responses' => ['200' => ['description' => 'A page of records, oldest change first.', 'content' => ['application/json' => ['schema' => $list($schema)]]],
                    '400' => ['$ref' => '#/components/responses/BadRequest']] + $errors]];
        };

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'TTMed API', 'version' => '1.0.0',
                'description' => "Read-only access to one medical centre's records. Each centre issues its own credentials, chooses what each may read and how patients are identified, and can revoke them at any time. Full guide: {$base}/docs"],
            'servers' => [['url' => $base]],
            'components' => [
                'securitySchemes' => [
                    'bearer' => ['type' => 'oauth2', 'description' => 'OAuth 2.0 client credentials. Tokens last 15 minutes.',
                        'flows' => ['clientCredentials' => ['tokenUrl' => $base . '/oauth/token', 'scopes' => array_map(fn ($a) => $a[1], ApiScopes::AREAS)]]],
                ],
                'responses' => [
                    'BadRequest' => ['description' => 'A parameter is wrong.', 'content' => ['application/json' => ['schema' => $ref('Error')]]],
                    'Unauthorized' => ['description' => 'No token, or it is invalid or expired.', 'content' => ['application/json' => ['schema' => $ref('Error')]]],
                    'Forbidden' => ['description' => 'Not allowed from this IP address, or this credential may not read this information.', 'content' => ['application/json' => ['schema' => $ref('Error')]]],
                    'TooMany' => ['description' => 'Rate limit reached. See Retry-After.', 'content' => ['application/json' => ['schema' => $ref('Error')]]],
                    'Disabled' => ['description' => "The centre's API is switched off.", 'content' => ['application/json' => ['schema' => $ref('Error')]]],
                ],
                'schemas' => [
                    'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $str, 'message' => $str]], 'request_id' => $str]],
                    'Token' => ['type' => 'object', 'properties' => ['access_token' => $str, 'token_type' => ['const' => 'Bearer'], 'expires_in' => $int, 'scope' => $str]],
                    'Patient' => ['type' => 'object', 'description' => 'Fields depend on the identity level the centre chose. Anonymous: only id (anon_…). Name and number: id (pat_…) to sex. Full details: everything.',
                        'properties' => ['id' => $str, 'patient_number' => $str, 'first_name' => $str, 'last_name' => $str, 'date_of_birth' => $date, 'sex' => ['type' => ['string', 'null'], 'enum' => ['M', 'F', 'O', null]],
                            'phone' => ['type' => ['string', 'null'], 'description' => 'E.164, e.g. +18687771234'], 'phone_secondary' => $nstr, 'email' => $nstr, 'address' => $nstr,
                            'id_type' => $nstr, 'id_number' => $nstr, 'employer' => $nstr,
                            'insurance' => ['type' => ['object', 'null'], 'properties' => ['insurer' => $nstr, 'policy_number' => $nstr, 'group_number' => $nstr]],
                            'is_active' => $bool, 'created_at' => $ts, 'updated_at' => $ts]],
                    'Appointment' => ['type' => 'object', 'properties' => ['id' => $int, 'appointment_number' => $str, 'date' => $date, 'time' => $nstr, 'duration_minutes' => $nint,
                        'type' => $nstr, 'status' => $str, 'reason' => ['type' => ['string', 'null'], 'description' => 'Only when the credential may also read visits.'],
                        'patient' => $ref('Patient'), 'doctor' => $named, 'branch' => $named, 'cancelled_at' => $ts, 'created_at' => $ts, 'updated_at' => $ts]],
                    'Visit' => ['type' => 'object', 'properties' => ['id' => $int, 'date' => $date, 'status' => $str, 'patient' => $ref('Patient'), 'doctor' => $named, 'branch' => $named,
                        'presenting_complaint' => $nstr, 'diagnoses' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'icd10_code' => $nstr, 'description' => $str, 'type' => ['enum' => ['primary', 'secondary', 'differential']], 'certainty' => ['enum' => ['confirmed', 'probable', 'suspected', 'ruled_out']]]]],
                        'created_at' => $ts, 'updated_at' => $ts]],
                    'Prescription' => ['type' => 'object', 'properties' => ['id' => $int, 'prescription_number' => $str, 'status' => ['enum' => ['issued', 'cancelled']], 'issued_at' => $ts,
                        'patient' => $ref('Patient'), 'doctor' => $named, 'visit_id' => $nint, 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'medication' => $str, 'strength' => $nstr, 'form' => $nstr, 'route' => $nstr, 'dose' => $nstr, 'frequency' => $nstr, 'duration' => $nint,
                            'duration_unit' => $nstr, 'quantity' => $nstr, 'instructions' => $nstr, 'refills' => $nint]]],
                        'cancelled_at' => $ts, 'created_at' => $ts, 'updated_at' => $ts]],
                    'LabOrder' => ['type' => 'object', 'properties' => ['id' => $int, 'order_number' => $str, 'status' => $str, 'priority' => ['enum' => ['routine', 'urgent']],
                        'ordered_at' => $ts, 'specimen_collected_at' => $ts, 'results_received_at' => $ts, 'reviewed_at' => $ts, 'patient' => $ref('Patient'),
                        'ordered_by' => $nstr, 'branch' => $named, 'visit_id' => $nint, 'results' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                            'test_code' => $nstr, 'test_name' => $str, 'loinc_code' => $nstr, 'value' => $nstr, 'unit' => $nstr, 'reference_range' => $nstr,
                            'flag' => ['enum' => ['normal', 'low', 'high', 'abnormal', 'critical_low', 'critical_high']], 'critical' => $bool,
                            'performing_lab' => $nstr, 'resulted_at' => $ts, 'amended_at' => $ts]]], 'created_at' => $ts, 'updated_at' => $ts]],
                    'Invoice' => ['type' => 'object', 'properties' => ['id' => $int, 'invoice_number' => $str, 'status' => $str, 'currency' => ['const' => 'TTD'], 'issued_at' => $ts,
                        'patient' => $ref('Patient'), 'branch' => $named, 'insurer' => $nstr, 'visit_id' => $nint, 'subtotal' => $money, 'tax' => $money, 'discount' => $money,
                        'total' => $money, 'amount_paid' => $money, 'amount_due' => $money, 'insurance_portion' => $money, 'patient_portion' => $money,
                        'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['description' => $str, 'quantity' => $int, 'unit_price' => $money,
                            'tax_rate' => ['type' => 'number'], 'tax' => $money, 'discount' => $money, 'total' => $money]]],
                        'cancelled_at' => $ts, 'created_at' => $ts, 'updated_at' => $ts]],
                    'Payment' => ['type' => 'object', 'properties' => ['id' => $int, 'reference' => $str, 'invoice_id' => $int, 'invoice_number' => $nstr, 'method' => $str,
                        'amount' => $money, 'currency' => ['const' => 'TTD'], 'received_at' => $ts, 'voided' => $bool, 'voided_at' => $ts, 'patient' => $ref('Patient'), 'branch' => $named, 'updated_at' => $ts]],
                    'Branch' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'address' => $nstr, 'phone' => $nstr, 'email' => $nstr, 'is_active' => $bool, 'updated_at' => $ts]],
                    'Doctor' => ['type' => 'object', 'properties' => ['id' => $int, 'name' => $str, 'specialty' => $nstr, 'registration_number' => $nstr, 'updated_at' => $ts]],
                    'Service' => ['type' => 'object', 'properties' => ['id' => $int, 'code' => $nstr, 'name' => $str, 'category' => $nstr, 'price' => $money, 'currency' => ['const' => 'TTD'],
                        'tax_rate' => ['type' => 'number'], 'is_active' => $bool, 'updated_at' => $ts]],
                ],
            ],
            'paths' => [
                '/oauth/token' => ['post' => ['summary' => 'Get an access token', 'tags' => ['Authentication'], 'security' => [],
                    'description' => 'Send the client id and secret with HTTP Basic authentication (recommended) or in the body. Tokens last 15 minutes; get a new one when it expires.',
                    'requestBody' => ['required' => true, 'content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'required' => ['grant_type'],
                        'properties' => ['grant_type' => ['const' => 'client_credentials'], 'client_id' => $str, 'client_secret' => $str]]]]],
                    'responses' => ['200' => ['description' => 'Token issued.', 'content' => ['application/json' => ['schema' => $ref('Token')]]],
                        '400' => ['description' => 'unsupported_grant_type'], '401' => ['description' => 'invalid_client'], '403' => ['description' => 'access_denied (IP address)'],
                        '429' => ['description' => 'Too many attempts'], '503' => ['description' => 'API switched off']]]],
                '/oauth/revoke' => ['post' => ['summary' => 'Revoke a token early', 'tags' => ['Authentication'], 'security' => [],
                    'requestBody' => ['content' => ['application/x-www-form-urlencoded' => ['schema' => ['type' => 'object', 'properties' => ['token' => $str]]]]],
                    'responses' => ['200' => ['description' => 'Revoked (also returned for unknown tokens).']]]],
                '/me' => ['get' => ['summary' => 'This credential: what it may read and until when', 'tags' => ['Authentication'], 'security' => [['bearer' => []]],
                    'responses' => ['200' => ['description' => 'The credential.']] + $errors]],
                '/patients' => $get('List patients', 'patients', 'Patient'),
                '/patients/{id}' => ['get' => ['summary' => 'One patient', 'tags' => ['Patients'], 'security' => [['bearer' => ['patients']]],
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'pattern' => '^pat_[a-z0-9]{26}$']]],
                    'responses' => ['200' => ['description' => 'The patient.', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => $ref('Patient')]]]]],
                        '404' => ['description' => 'Not found, or the patient asked not to be shared.']] + $errors]],
                '/appointments' => $get('List appointments', 'appointments', 'Appointment', array_merge([$patientFilter], $dateFilters)),
                '/visits' => $get('List visits with diagnoses', 'visits', 'Visit', array_merge([$patientFilter], $dateFilters)),
                '/prescriptions' => $get('List issued prescriptions', 'prescriptions', 'Prescription', [$patientFilter]),
                '/lab-results' => $get('List lab orders and results', 'labs', 'LabOrder', [$patientFilter], 'Orders whose specimen has been taken, with any results so far.'),
                '/invoices' => $get('List finalised invoices', 'billing', 'Invoice', [$patientFilter], 'Draft invoices are not included.'),
                '/payments' => $get('List payments', 'billing', 'Payment', [$patientFilter]),
                '/branches' => $get('List branches', 'reference', 'Branch'),
                '/doctors' => $get('List doctors', 'reference', 'Doctor'),
                '/services' => $get('List the price list', 'reference', 'Service'),
            ],
        ];
    }
}
