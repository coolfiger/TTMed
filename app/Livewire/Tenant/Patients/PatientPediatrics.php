<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\Patient;
use App\Models\Tenant\VitalSign;
use Livewire\Component;

class PatientPediatrics extends Component
{
    public Patient $patient;
    public string  $chartType    = 'weight'; // weight | height | head
    public string  $sex          = 'M';
    public array   $measurements = [];

    public function mount(Patient $patient): void
    {
        $this->patient = $patient;
        $this->sex     = strtolower($patient->gender ?? '') === 'female' ? 'F' : 'M';
        $this->loadMeasurements();
    }

    protected function loadMeasurements(): void
    {
        $dob = $this->patient->date_of_birth;

        $this->measurements = VitalSign::on('tenant')
            ->where('patient_id', $this->patient->id)
            ->whereNotNull('recorded_at')
            ->orderBy('recorded_at')
            ->get(['recorded_at', 'weight_kg', 'height_cm', 'head_circumference_cm', 'bmi'])
            ->map(function ($v) use ($dob) {
                $ageMonths = $dob ? (int) $dob->diffInMonths($v->recorded_at) : null;
                return [
                    'date'       => $v->recorded_at->format('d M Y'),
                    'age_months' => $ageMonths,
                    'weight_kg'  => $v->weight_kg  ? (float) $v->weight_kg  : null,
                    'height_cm'  => $v->height_cm  ? (float) $v->height_cm  : null,
                    'head_cm'    => $v->head_circumference_cm ? (float) $v->head_circumference_cm : null,
                    'bmi'        => $v->bmi ? (float) $v->bmi : null,
                ];
            })
            ->filter(fn ($m) => $m['age_months'] !== null && $m['age_months'] <= 228)
            ->values()
            ->toArray();
    }

    public function render(): \Illuminate\View\View
    {
        $dob = $this->patient->date_of_birth;

        return view('livewire.tenant.patients.patient-pediatrics', [
            'dobFormatted' => $dob?->format('d M Y'),
            'ageInMonths'  => $dob ? (int) $dob->diffInMonths(now()) : null,
        ]);
    }
}
