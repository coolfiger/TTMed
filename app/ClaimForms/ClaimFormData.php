<?php

namespace App\ClaimForms;

use App\Branding\Branding;
use App\Models\Tenant\Invoice;
use App\Support\PhoneNumber;

/** Everything a claim form can ask for, taken from one invoice and its visit. Raw values; ClaimFields formats them. */
class ClaimFormData
{
    public function __construct(private Branding $branding) {}

    public function forInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing(['patient.insuranceProvider', 'branch', 'items', 'encounter.diagnoses', 'encounter.doctor.staffProfile']);
        $p = $invoice->patient;
        $enc = $invoice->encounter;
        $dx = $enc?->diagnoses?->where('certainty', '!=', 'ruled_out')
            ->sortBy(fn ($d) => $d->diagnosis_type === 'primary' ? 0 : 1)->values() ?? collect();
        $main = $dx->first();
        $items = $invoice->items->values();
        $fee = $items->first(fn ($i) => preg_match('/consult/i', (string) $i->description));
        $doctor = $enc?->doctor;
        $doctorName = trim((string) $doctor?->name);
        if ($doctorName !== '' && !preg_match('/^dr\.?\s/i', $doctorName)) $doctorName = 'Dr. ' . $doctorName;
        $date = $invoice->created_at?->toDateString();
        $provider = $invoice->insuranceProvider ?? $p?->insuranceProvider;

        return [
            'patient.surname' => $p?->last_name,
            'patient.first_name' => $p?->first_name,
            'patient.full_name' => trim($p?->first_name . ' ' . $p?->last_name),
            'patient.dob' => $p?->date_of_birth?->toDateString(),
            'patient.age' => $p?->date_of_birth ? (string) $p->date_of_birth->age : null,
            'patient.sex' => $p?->gender,
            'patient.sex_word' => ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'][$p?->gender] ?? null,
            'patient.national_id' => $p?->national_id,
            'patient.address' => $p?->address ? preg_replace('/\s*\n\s*/', ', ', trim($p->address)) : null,
            'patient.phone' => PhoneNumber::display($p?->phone_primary) ?: null,
            'patient.email' => $p?->email,
            'patient.employer' => $p?->employer,
            'patient.number' => $p?->patient_number,
            'policy.insurer' => $provider?->name,
            'policy.number' => $p?->insurance_policy_number,
            'policy.group_number' => $p?->insurance_group_number,
            'visit.date' => $enc?->encounter_date?->toDateString() ?? $date,
            'visit.complaint' => $enc?->chief_complaint,
            'diagnosis.code' => $main?->icd10_code,
            'diagnosis.text' => $main?->diagnosis_text,
            'diagnosis.code_text' => $main ? trim($main->icd10_code . ' ' . $main->diagnosis_text) : null,
            'diagnosis.all_codes' => $dx->pluck('icd10_code')->filter()->implode(', ') ?: null,
            'diagnosis.all' => $dx->map(fn ($d) => trim($d->icd10_code . ' ' . $d->diagnosis_text))->implode('; ') ?: null,
            'invoice.number' => $invoice->invoice_number,
            'invoice.date' => $date,
            'invoice.visit_fee' => $fee?->line_total,
            'invoice.subtotal' => $invoice->subtotal,
            'invoice.total' => $invoice->total,
            'invoice.paid' => $invoice->amount_paid,
            'invoice.due' => $invoice->amount_due,
            'invoice.insurance_portion' => $invoice->insurance_portion ?: null,
            'doctor.name' => $doctorName ?: null,
            'doctor.registration' => $doctor?->registration_number,
            'doctor.specialty' => $doctor?->specialty,
            'centre.name' => $this->branding->centreName(),
            'centre.branch' => $invoice->branch?->name,
            'centre.address' => $invoice->branch?->address ? preg_replace('/\s*\n\s*/', ', ', trim($invoice->branch->address)) : null,
            'centre.phone' => PhoneNumber::display($invoice->branch?->phone) ?: null,
            'centre.email' => $invoice->branch?->email,
            'today' => today()->toDateString(),
            'services.description' => $items->pluck('description')->all(),
            'services.date' => $items->map(fn () => $date)->all(),
            'services.quantity' => $items->map(fn ($i) => (string) $i->quantity)->all(),
            'services.amount' => $items->pluck('line_total')->all(),
            'diagnoses.code' => $dx->pluck('icd10_code')->map(fn ($c) => (string) $c)->all(),
            'diagnoses.text' => $dx->pluck('diagnosis_text')->all(),
            'diagnoses.code_text' => $dx->map(fn ($d) => trim($d->icd10_code . ' ' . $d->diagnosis_text))->all(),
        ];
    }
}
