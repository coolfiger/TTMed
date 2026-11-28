<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\Patient;
use App\Models\Tenant\VitalSign;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class PatientPediatrics extends Component
{
    public Patient $patient;
    public string  $chartType = 'weight'; // weight | height | head
    public string  $sex       = 'M';

    public function mount(Patient $patient): void
    {
        $this->patient = $patient;
        $this->sex     = $patient->gender === 'Female' ? 'F' : 'M';
    }

    public function render(): \Illuminate\View\View
    {
        $dob = $this->patient->date_of_birth;

        $vitals = VitalSign::where('patient_id', $this->patient->id)
            ->whereNotNull('recorded_at')
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'weight_kg', 'height_cm', 'head_circumference_cm']);

        $measurements = $vitals->map(function ($v) use ($dob) {
            $ageMonths = $dob
                ? (int) $dob->diffInMonths($v->recorded_at)
                : null;

            return [
                'date'       => $v->recorded_at->format('d M Y'),
                'age_months' => $ageMonths,
                'weight_kg'  => $v->weight_kg,
                'height_cm'  => $v->height_cm,
                'head_cm'    => $v->head_circumference_cm,
            ];
        })->filter(fn($m) => $m['age_months'] !== null && $m['age_months'] <= 228)->values();

        return view('livewire.tenant.patients.patient-pediatrics', [
            'measurements' => $measurements,
            'dobFormatted' => $dob?->format('d M Y'),
            'ageInMonths'  => $dob ? (int) $dob->diffInMonths(now()) : null,
        ]);
    }
}
