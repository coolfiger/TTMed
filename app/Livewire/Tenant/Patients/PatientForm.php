<?php

namespace App\Livewire\Tenant\Patients;

use App\Models\Tenant\Branch;
use App\Models\Tenant\Doctor;
use App\Models\Tenant\InsuranceProvider;
use App\Models\Tenant\Patient;
use App\Models\Tenant\PatientFamilyHistory;
use App\Services\AuditService;
use App\Patients\PatientIdentity;
use App\Services\PatientNumberService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app-workspace')]
class PatientForm extends Component
{
    use WithFileUploads;

    public ?Patient $patient = null;

    /** Optional photo taken while registering; stored once the patient exists. */
    public $photoUpload = null;
    /** Editing: remove the patient's current photo on save. */
    public bool $photoRemove = false;

    // Personal
    public string $title = '';
    public string $firstName = '';
    public string $lastName = '';
    public string $middleName = '';
    public string $preferredName = '';
    public string $gender = '';
    public string $dateOfBirth = '';
    public string $idType = 'national_id';
    public string $idNumber = '';
    public bool $idForeign = false;
    public string $maritalStatus = '';
    public string $bloodType = '';

    // Contact
    public string $phonePrimary = '';
    public string $phoneSecondary = '';
    public string $email = '';
    public string $address = '';
    public string $city = '';
    public string $country = 'Trinidad and Tobago';
    public string $occupation = '';
    public string $employer = '';

    // Insurance
    public string $insuranceProviderId = '';
    public string $insurancePolicyNumber = '';
    public string $insuranceGroupNumber = '';

    // Clinical
    public string $primaryDoctorId = '';
    public string $branchId = '';
    public string $notes = '';

    // Family history
    public array $familyHistories = [];

    // Duplicate detection state
    public bool $showDuplicateWarning = false;
    public array $duplicates = [];
    public bool $confirmedNoDuplicate = false;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $this->patient = Patient::findOrFail($id);
            $this->fill([
                'title'                  => $this->patient->title ?? '',
                'firstName'              => $this->patient->first_name,
                'lastName'               => $this->patient->last_name,
                'middleName'             => $this->patient->middle_name ?? '',
                'preferredName'          => $this->patient->preferred_name ?? '',
                'gender'                 => $this->patient->gender ?? '',
                'dateOfBirth'            => $this->patient->date_of_birth?->format('Y-m-d') ?? '',
                'idType'                 => $this->patient->id_type ?: 'national_id',
                'idNumber'               => $this->patient->id_number ?? '',
                'idForeign'              => (bool) $this->patient->id_foreign,
                'maritalStatus'          => $this->patient->marital_status ?? '',
                'bloodType'              => $this->patient->blood_type ?? '',
                'phonePrimary'           => \App\Support\PhoneNumber::local($this->patient->phone_primary, $this->patient->country),
                'phoneSecondary'         => \App\Support\PhoneNumber::local($this->patient->phone_secondary, $this->patient->country),
                'email'                  => $this->patient->email ?? '',
                'address'                => $this->patient->address ?? '',
                'city'                   => $this->patient->city ?? '',
                'country'                => $this->patient->country ?? 'Trinidad and Tobago',
                'occupation'             => $this->patient->occupation ?? '',
                'employer'               => $this->patient->employer ?? '',
                'insuranceProviderId'    => (string) ($this->patient->insurance_provider_id ?? ''),
                'insurancePolicyNumber'  => $this->patient->insurance_policy_number ?? '',
                'insuranceGroupNumber'   => $this->patient->insurance_group_number ?? '',
                'primaryDoctorId'        => (string) ($this->patient->primary_doctor_id ?? ''),
                'branchId'               => (string) ($this->patient->branch_id ?? ''),
                'notes'                  => $this->patient->notes ?? '',
            ]);

            $this->familyHistories = PatientFamilyHistory::on('tenant')
                ->where('patient_id', $this->patient->id)
                ->orderBy('relationship')
                ->get()
                ->map(fn ($h) => [
                    'id'           => $h->id,
                    'relationship' => $h->relationship,
                    'condition'    => $h->condition,
                    'notes'        => $h->notes ?? '',
                ])
                ->toArray();
        }

        if (empty($this->familyHistories)) {
            $this->familyHistories = [['id' => null, 'relationship' => '', 'condition' => '', 'notes' => '']];
        }
    }

    public function addFamilyHistory(): void
    {
        $this->familyHistories[] = ['id' => null, 'relationship' => '', 'condition' => '', 'notes' => ''];
    }

    public function removeFamilyHistory(int $index): void
    {
        $entry = $this->familyHistories[$index] ?? null;
        if ($entry && $entry['id']) {
            PatientFamilyHistory::on('tenant')
                ->where('id', $entry['id'])
                ->where('patient_id', $this->patient?->id)
                ->delete();
        }
        array_splice($this->familyHistories, $index, 1);
    }

    /** Live check as soon as the ID is typed: a wrong format or a taken ID shows straight away. */
    public function updatedIdNumber(): void
    {
        $this->resetErrorBag('idNumber');
        if (trim($this->idNumber) !== '') $this->checkId();
    }

    public function updatedIdType(): void { $this->updatedIdNumber(); }
    public function updatedIdForeign(): void { $this->updatedIdNumber(); }

    /** Format rules first (from Settings → Patient IDs), then uniqueness. */
    private function checkId(): bool
    {
        if ($msg = PatientIdentity::formatError($this->idType, $this->idNumber, $this->idForeign, $this->dateOfBirth ?: null)) {
            $this->addError('idNumber', $msg);
            return false;
        }
        $owner = app(PatientIdentity::class)->owner($this->idType, $this->idNumber, $this->patient?->id, $this->idForeign);
        if ($owner) {
            $this->addError('idNumber', PatientIdentity::takenMessage($owner));
            return false;
        }
        return true;
    }

    public function checkDuplicates(): void
    {
        $this->validate($this->rules());
        if (!$this->checkId()) return;

        if ($this->patient) {
            // Editing — the ID check above still applies; name matches are not re-asked.
            $this->save();
            return;
        }

        $found = app(PatientIdentity::class)->possibleMatches([
            'first_name' => $this->firstName, 'last_name' => $this->lastName, 'date_of_birth' => $this->dateOfBirth ?: null,
            'phone_primary' => $this->phonePrimary, 'phone_secondary' => $this->phoneSecondary, 'email' => $this->email,
            'id_type' => $this->idType, 'id_number' => $this->idNumber, 'id_foreign' => $this->idForeign,
        ]);

        if ($found->isNotEmpty() && !$this->confirmedNoDuplicate) {
            $this->duplicates = $found->map(fn ($h) => [
                'id'             => $h['patient']->id,
                'patient_number' => $h['patient']->patient_number,
                'display_name'   => $h['patient']->display_name,
                'date_of_birth'  => $h['patient']->date_of_birth?->format('d M Y'),
                'phone_primary'  => $h['patient']->phone_display,
                'id_label'       => $h['patient']->id_number ? $h['patient']->id_label : null,
                'id_number'      => $h['patient']->id_number,
                'photo_url'      => $h['patient']->photo_url,
                'reasons'        => $h['reasons'],
            ])->all();

            $this->showDuplicateWarning = true;
            return;
        }

        $this->save();
    }

    public function confirmAndSave(): void
    {
        $this->confirmedNoDuplicate = true;
        $this->showDuplicateWarning = false;
        $this->save();
    }

    private function rules(): array
    {
        return [
            'photoUpload'  => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192',
            'firstName'    => 'required|string|max:80',
            'lastName'     => 'required|string|max:80',
            'dateOfBirth'  => 'nullable|date|before:today',
            'email'        => 'nullable|email|max:150',
            'phonePrimary' => ['nullable', 'string', 'max:30', \App\Support\PhoneNumber::rule($this->country)],
            'phoneSecondary' => ['nullable', 'string', 'max:30', \App\Support\PhoneNumber::rule($this->country)],
            'country'      => 'nullable|string|max:80',
            'gender'       => 'nullable|in:M,F,O',
            'idType'       => 'required|in:' . implode(',', array_keys(PatientIdentity::TYPES)),
            'idNumber'     => 'nullable|string|max:50',
            'idForeign'    => 'boolean',
            'familyHistories.*.relationship' => 'nullable|in:mother,father,maternal_grandmother,maternal_grandfather,paternal_grandmother,paternal_grandfather,sibling,other',
            'familyHistories.*.condition'    => 'nullable|string|max:200',
        ];
    }

    public function save(): void
    {
        $this->authorizeSave();
        $this->validate($this->rules());
        if (!$this->checkId()) {
            $this->showDuplicateWarning = false;
            return;
        }

        $data = [
            'title'                  => $this->title ?: null,
            'first_name'             => $this->firstName,
            'last_name'              => $this->lastName,
            'middle_name'            => $this->middleName ?: null,
            'preferred_name'         => $this->preferredName ?: null,
            'gender'                 => $this->gender ?: null,
            'date_of_birth'          => $this->dateOfBirth ?: null,
            'id_type'                => $this->idNumber !== '' ? $this->idType : null,
            'id_number'              => $this->idNumber !== '' ? $this->idNumber : null,
            'id_foreign'             => $this->idNumber !== '' && $this->idForeign,
            'marital_status'         => $this->maritalStatus ?: null,
            'blood_type'             => $this->bloodType ?: null,
            'phone_primary'          => $this->phonePrimary ?: null,
            'phone_secondary'        => $this->phoneSecondary ?: null,
            'email'                  => $this->email ?: null,
            'address'                => $this->address ?: null,
            'city'                   => $this->city ?: null,
            'country'                => $this->country ?: 'Trinidad and Tobago',
            'occupation'             => $this->occupation ?: null,
            'employer'               => $this->employer ?: null,
            'insurance_provider_id'  => $this->insuranceProviderId ?: null,
            'insurance_policy_number'=> $this->insurancePolicyNumber ?: null,
            'insurance_group_number' => $this->insuranceGroupNumber ?: null,
            'primary_doctor_id'      => $this->primaryDoctorId ?: null,
            'branch_id'              => $this->branchId ?: null,
            'notes'                  => $this->notes ?: null,
        ];

        if ($this->patient) {
            $this->patient->update($data);
            $patientId = $this->patient->id;
        } else {
            $data['patient_number'] = app(PatientNumberService::class)->generate();
            $data['registered_by']  = auth()->guard('tenant')->id();
            try {
                $patient = Patient::create($data);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // Someone else saved the same ID a moment ago.
                $this->checkId();
                $this->showDuplicateWarning = false;
                return;
            }
            $patientId = $patient->id;
        }

        $userId = auth()->guard('tenant')->id();

        // Sync family histories
        $keptIds = [];
        foreach ($this->familyHistories as $entry) {
            if (empty($entry['relationship']) || empty($entry['condition'])) {
                continue;
            }
            if (!empty($entry['id'])) {
                PatientFamilyHistory::on('tenant')
                    ->where('id', $entry['id'])
                    ->where('patient_id', $patientId)
                    ->update([
                        'relationship' => $entry['relationship'],
                        'condition'    => $entry['condition'],
                        'notes'        => $entry['notes'] ?: null,
                    ]);
                $keptIds[] = $entry['id'];
            } else {
                $h = PatientFamilyHistory::on('tenant')->create([
                    'patient_id'   => $patientId,
                    'relationship' => $entry['relationship'],
                    'condition'    => $entry['condition'],
                    'notes'        => $entry['notes'] ?: null,
                    'recorded_by'  => $userId,
                ]);
                $keptIds[] = $h->id;
            }
        }
        // Remove any deleted rows not in $keptIds
        $deleteQuery = PatientFamilyHistory::on('tenant')->where('patient_id', $patientId);
        if (!empty($keptIds)) {
            $deleteQuery->whereNotIn('id', $keptIds);
        }
        $deleteQuery->delete();

        app(AuditService::class)->logTenant(
            $this->patient ? 'patient.updated' : 'patient.registered',
            'Patient',
            $patientId
        );

        $photos = app(\App\Patients\PatientPhotoService::class);
        if ($this->photoUpload) {
            try {
                $photos->store(Patient::find($patientId), $this->photoUpload);
            } catch (\Throwable $e) {
                // The patient is saved; the photo can be added again from their profile.
                report($e);
            }
        } elseif ($this->photoRemove && $this->patient?->photo_path) {
            $photos->remove($this->patient);
        }

        $this->redirectRoute('tenant.patients.show', ['id' => $patientId], navigate: false);
    }

    public function removePhotoUpload(): void
    {
        if (!$this->photoUpload && $this->patient?->photo_path) $this->photoRemove = true;
        $this->photoUpload = null;
    }

    public function updatedPhotoUpload(): void
    {
        $this->photoRemove = false;
    }

    /** Server-side check: the page's route permission is not enough on its own. */
    private function authorizeSave(): void
    {
        $user = auth()->guard('tenant')->user();
        abort_unless($user && $user->hasPermission($this->patient ? 'patients.edit' : 'patients.create'), 403);
    }

    public function render(): \Illuminate\View\View
    {
        return view('livewire.tenant.patients.patient-form', [
            'branches'  => Branch::where('is_active', true)->orderBy('name')->get(),
            'doctors'   => Doctor::with('staffProfile')->get(),
            'insurers'  => InsuranceProvider::where('is_active', true)->orderBy('name')->get(),
            'idTypes'   => PatientIdentity::TYPES,
            'idRule'    => PatientIdentity::rule($this->idType, $this->idForeign),
            'idRequired'=> PatientIdentity::required($this->dateOfBirth ?: null),
        ]);
    }
}
