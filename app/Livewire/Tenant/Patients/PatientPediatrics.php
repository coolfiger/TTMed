<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\Patient;
use App\Models\Tenant\VitalSign;
use Livewire\Component;

class PatientPediatrics extends Component
{
    public Patient $patient;

    public function mount(Patient $patient): void
    {
        $this->patient = $patient;
    }

    public function render(): \Illuminate\View\View
    {
        $dob          = $this->patient->date_of_birth;
        $sex          = str_starts_with(strtolower($this->patient->gender ?? ''), 'f') ? 'F' : 'M';
        $ageInMonths  = $dob ? (int) $dob->diffInMonths(now()) : null;

        $rows = VitalSign::on('tenant')
            ->where('patient_id', $this->patient->id)
            ->whereNotNull('recorded_at')
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'weight_kg', 'height_cm', 'head_circumference_cm', 'bmi'])
            ->map(function ($v) use ($dob) {
                $ageM = $dob ? (int) $dob->diffInMonths($v->recorded_at) : null;
                return [
                    'date'       => $v->recorded_at->format('d M Y'),
                    'age_months' => $ageM,
                    'weight_kg'  => $v->weight_kg  ? (float) $v->weight_kg  : null,
                    'height_cm'  => $v->height_cm  ? (float) $v->height_cm  : null,
                    'head_cm'    => $v->head_circumference_cm ? (float) $v->head_circumference_cm : null,
                    'bmi'        => $v->bmi ? (float) $v->bmi : null,
                ];
            })
            ->filter(fn ($m) => $m['age_months'] !== null)
            ->values();

        return view('livewire.tenant.patients.patient-pediatrics', [
            'measurements' => $rows,
            'sex'          => $sex,
            'dobFormatted' => $dob?->format('d M Y'),
            'ageInMonths'  => $ageInMonths,
        ]);
    }
}
