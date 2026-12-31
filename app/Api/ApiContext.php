<?php

namespace App\Api;

use App\Models\Tenant\ApiClient;
use App\Models\Tenant\Patient;

/**
 * The credential behind the current API request, and what the request sent out (for the log).
 * Bound per request; empty outside the API.
 */
class ApiContext
{
    public ?ApiClient $client = null;
    public string $requestId = '';
    public int $records = 0;
    /** @var array<int, true> internal ids of patients whose data went out */
    public array $patients = [];

    /** How a patient appears to this credential. Also records that their data went out. */
    public function patient(?Patient $p): ?array
    {
        if (!$p || !$this->client) return null;
        $this->patients[$p->id] = true;
        $level = $this->client->identity;
        if ($level === 'none') {
            return ['id' => 'anon_' . substr(hash_hmac('sha256', 'patient:' . $p->id, config('app.key') . '|' . $this->client->client_id), 0, 24)];
        }
        $out = [
            'id' => $p->public_id,
            'patient_number' => $p->patient_number,
            'first_name' => $p->first_name,
            'last_name' => $p->last_name,
            'date_of_birth' => $p->date_of_birth?->toDateString(),
            'sex' => $p->gender,
        ];
        if ($level === 'full') {
            $out += [
                'phone' => $p->phone_primary,
                'phone_secondary' => $p->phone_secondary,
                'email' => $p->email,
                'address' => $p->address,
                'id_type' => $p->id_type,
                'id_number' => $p->id_number ?? $p->national_id,
                'employer' => $p->employer,
                'insurance' => $p->insurance_provider_id ? [
                    'insurer' => $p->insuranceProvider?->name,
                    'policy_number' => $p->insurance_policy_number,
                    'group_number' => $p->insurance_group_number,
                ] : null,
            ];
        }
        return $out;
    }
}
