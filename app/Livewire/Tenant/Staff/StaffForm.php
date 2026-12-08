<?php

namespace App\Livewire\Tenant\Staff;

use App\Models\Tenant\Branch;
use App\Models\Tenant\Doctor;
use App\Models\Tenant\DoctorOperatingHour;
use App\Models\Tenant\Role;
use App\Models\Tenant\Specialty;
use App\Models\Tenant\StaffProfile;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app-workspace')]
class StaffForm extends Component
{
    use WithFileUploads;

    public ?StaffProfile $staffProfile = null;

    // User account
    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public array $selectedRoles = [];
    public bool $userActive = true;

    // Staff profile
    public string $title = '';
    public string $firstName = '';
    public string $lastName = '';
    public string $gender = '';
    public string $dateOfBirth = '';
    public string $phone = '';
    public string $mobile = '';
    public string $address = '';
    public string $emergencyContactName = '';
    public string $emergencyContactPhone = '';
    public ?int $branchId = null;
    public bool $staffActive = true;

    // Doctor profile
    public bool $isDoctor = false;
    public string $registrationNumber = '';
    public string $specialty = '';
    public string $qualifications = '';
    public string $prescriptionHeader = '';
    public string $prescriptionFooter = '';
    public bool $availableForAppointments = true;

    // Doctor modules
    public bool $vaccineModuleEnabled   = false;
    public bool $pediatricModuleEnabled = false;
    /** @var string[] keys of App\\Specialties modules enabled for this doctor */
    public array $specialtyModules = [];

    // Doctor operating hours
    public array $doctorHours = [];

    // File uploads
    public $signatureUpload = null;
    public $stampUpload = null;
    public $prescriptionLogoUpload = null;

    public function mount(?int $staff = null): void
    {
        $this->initDoctorHours();

        if ($staff) {
            $this->staffProfile = StaffProfile::with(['user.roles', 'doctor.operatingHours'])->findOrFail($staff);
            $user = $this->staffProfile->user;
            $doctor = $this->staffProfile->doctor;

            $this->fill([
                'name'          => $user->name,
                'username'      => $user->username,
                'email'         => $user->email ?? '',
                'selectedRoles' => $user->roles->pluck('id')->toArray(),
                'userActive'    => $user->is_active,
                'title'         => $this->staffProfile->title ?? '',
                'firstName'     => $this->staffProfile->first_name,
                'lastName'      => $this->staffProfile->last_name,
                'gender'        => $this->staffProfile->gender ?? '',
                'dateOfBirth'   => $this->staffProfile->date_of_birth?->format('Y-m-d') ?? '',
                'phone'         => $this->staffProfile->phone ?? '',
                'mobile'        => $this->staffProfile->mobile ?? '',
                'address'       => $this->staffProfile->address ?? '',
                'emergencyContactName'  => $this->staffProfile->emergency_contact_name ?? '',
                'emergencyContactPhone' => $this->staffProfile->emergency_contact_phone ?? '',
                'branchId'      => $this->staffProfile->branch_id,
                'staffActive'   => $this->staffProfile->is_active,
                'isDoctor'               => $doctor !== null,
                'vaccineModuleEnabled'   => (bool) $user->vaccine_module_enabled,
                'pediatricModuleEnabled' => \App\Specialties\SpecialtyRegistry::hasPediatrics($user),
                'specialtyModules'       => array_values(array_diff((array) ($user->specialty_modules ?? []), [\App\Specialties\SpecialtyRegistry::PEDIATRICS])),
            ]);

            if ($doctor) {
                $this->fill([
                    'registrationNumber'      => $doctor->registration_number ?? '',
                    'specialty'               => $doctor->specialty ?? '',
                    'qualifications'          => $doctor->qualifications ?? '',
                    'prescriptionHeader'      => $doctor->prescription_header ?? '',
                    'prescriptionFooter'      => $doctor->prescription_footer ?? '',
                    'availableForAppointments' => $doctor->available_for_appointments,
                ]);

                foreach ($doctor->operatingHours as $hour) {
                    $this->doctorHours[$hour->day_of_week] = [
                        'start_time' => $hour->start_time,
                        'end_time'   => $hour->end_time,
                        'is_active'  => $hour->is_active,
                    ];
                }
            }
        }
    }

    /** Choosing a specialty ticks its module (the doctor can still untick it). */
    public function updatedSpecialty(string $value): void
    {
        $module = \App\Specialties\SpecialtyRegistry::forSpecialtyName($value);
        if ($module && $module->key() !== \App\Specialties\SpecialtyRegistry::PEDIATRICS && !in_array($module->key(), $this->specialtyModules, true)) {
            $this->specialtyModules[] = $module->key();
        }
        if (mb_strtolower(trim($value)) === 'paediatrics') {
            $this->pediatricModuleEnabled = true;
        }
    }

    public function save(): void
    {
        $rules = [
            'firstName'    => 'required|string|max:100',
            'lastName'     => 'required|string|max:100',
            'name'         => 'required|string|max:150',
            'username'     => 'required|string|max:50|alpha_dash',
            'email'        => 'nullable|email|max:150',
            'selectedRoles' => 'required|array|min:1',
        ];

        if (!$this->staffProfile) {
            $rules['password'] = 'required|string|min:8';
        } else {
            $rules['password'] = 'nullable|string|min:8';
        }

        if ($this->signatureUpload) {
            $rules['signatureUpload'] = 'image|max:2048';
        }

        $this->validate($rules);

        // Roles may only include access the person saving holds themselves.
        $actor = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        $access = app(\App\Access\AccessService::class);
        try {
            $access->assertRolesGrantable($actor, $this->selectedRoles);
            if ($this->staffProfile && $this->staffProfile->user && $this->staffProfile->user->id !== $actor->id
                && $access->missing($actor, $this->staffProfile->user->getAllPermissions()->pluck('slug'))) {
                throw new \App\Access\AccessException("{$this->staffProfile->user->name} has access you do not have, so you cannot change their account.");
            }
        } catch (\App\Access\AccessException $e) {
            $this->addError('selectedRoles', $e->getMessage());
            return;
        }

        // 1. Create/update user account
        $userData = [
            'name'                     => $this->name,
            'username'                 => $this->username,
            'email'                    => $this->email ?: null,
            'is_active'                => $this->userActive,
            'vaccine_module_enabled'   => $this->isDoctor && $this->vaccineModuleEnabled,
            'pediatric_module_enabled' => $this->isDoctor && $this->pediatricModuleEnabled,
            // Only known module keys are stored; non-doctors get none.
            // Pediatric assessments follow the single Pediatrics switch above.
            'specialty_modules'        => $this->isDoctor
                ? array_values(array_merge(
                    array_diff(array_intersect($this->specialtyModules, array_keys(\App\Specialties\SpecialtyRegistry::all())), [\App\Specialties\SpecialtyRegistry::PEDIATRICS]),
                    $this->pediatricModuleEnabled ? [\App\Specialties\SpecialtyRegistry::PEDIATRICS] : []))
                : [],
        ];

        if ($this->password) {
            $userData['password'] = Hash::make($this->password);
        }

        if ($this->staffProfile) {
            $user = $this->staffProfile->user;
            $user->update($userData);
        } else {
            $user = User::create($userData);
        }

        try {
            $access->setRolesFromStaff($actor, $user, $this->selectedRoles);
        } catch (\App\Access\AccessException $e) {
            $this->addError('selectedRoles', $e->getMessage());
            return;
        }

        // 2. Create/update staff profile
        $profileData = [
            'user_id'                 => $user->id,
            'branch_id'               => $this->branchId,
            'title'                   => $this->title ?: null,
            'first_name'              => $this->firstName,
            'last_name'               => $this->lastName,
            'gender'                  => $this->gender ?: null,
            'date_of_birth'           => $this->dateOfBirth ?: null,
            'phone'                   => $this->phone ?: null,
            'mobile'                  => $this->mobile ?: null,
            'address'                 => $this->address ?: null,
            'emergency_contact_name'  => $this->emergencyContactName ?: null,
            'emergency_contact_phone' => $this->emergencyContactPhone ?: null,
            'is_active'               => $this->staffActive,
        ];

        if ($this->staffProfile) {
            $this->staffProfile->update($profileData);
            $profile = $this->staffProfile;
        } else {
            $profile = StaffProfile::create($profileData);
        }

        // 3. Doctor profile
        if ($this->isDoctor) {
            $doctorData = [
                'staff_profile_id'         => $profile->id,
                'registration_number'      => $this->registrationNumber ?: null,
                'specialty'                => $this->specialty ?: null,
                'qualifications'           => $this->qualifications ?: null,
                'prescription_header'      => $this->prescriptionHeader ?: null,
                'prescription_footer'      => $this->prescriptionFooter ?: null,
                'available_for_appointments' => $this->availableForAppointments,
            ];

            $doctor = Doctor::updateOrCreate(['staff_profile_id' => $profile->id], $doctorData);

            $this->handleFileUpload($doctor);
            $this->saveDoctorHours($doctor->id);
        }

        app(AuditService::class)->logTenant(
            auth()->guard('tenant')->id(),
            $this->staffProfile ? 'staff.updated' : 'staff.created',
            'StaffProfile',
            $profile->id
        );

        session()->flash('message', 'Staff member saved.');
        $this->redirectRoute('tenant.staff.index', navigate: true);
    }

    public function deactivate(): void
    {
        if (!$this->staffProfile) return;

        $user = $this->staffProfile->user;

        // Revoke login access and mark both records inactive — never hard-delete
        $user->update(['is_active' => false]);
        $this->staffProfile->update(['is_active' => false]);

        app(\App\Services\AuditService::class)->log(
            auth()->guard('tenant')->id(),
            'staff.deactivated',
            'StaffProfile',
            $this->staffProfile->id
        );

        session()->flash('message', 'Staff member deactivated. Their records are retained.');
        $this->redirectRoute('tenant.staff.index', navigate: true);
    }

    public function reactivate(): void
    {
        if (!$this->staffProfile) return;

        $this->staffProfile->user->update(['is_active' => true]);
        $this->staffProfile->update(['is_active' => true]);

        app(\App\Services\AuditService::class)->log(
            auth()->guard('tenant')->id(),
            'staff.reactivated',
            'StaffProfile',
            $this->staffProfile->id
        );

        session()->flash('message', 'Staff member reactivated.');
        $this->redirectRoute('tenant.staff.index', navigate: true);
    }

    private function handleFileUpload(Doctor $doctor): void
    {
        $storagePath = app(\App\Tenancy\TenantContext::class)->storagePath('images');

        if ($this->signatureUpload) {
            $path = $this->signatureUpload->store('', ['disk' => 'tenant_private', 'path' => $storagePath]);
            $doctor->update(['signature_path' => $path]);
        }

        if ($this->stampUpload) {
            $path = $this->stampUpload->store('', ['disk' => 'tenant_private', 'path' => $storagePath]);
            $doctor->update(['stamp_path' => $path]);
        }

        if ($this->prescriptionLogoUpload) {
            $path = $this->prescriptionLogoUpload->store('', ['disk' => 'tenant_private', 'path' => $storagePath]);
            $doctor->update(['prescription_logo_path' => $path]);
        }
    }

    private function saveDoctorHours(int $doctorId): void
    {
        foreach ($this->doctorHours as $day => $hour) {
            DoctorOperatingHour::updateOrCreate(
                ['doctor_id' => $doctorId, 'day_of_week' => $day],
                [
                    'start_time' => $hour['is_active'] ? ($hour['start_time'] ?: '08:00') : '08:00',
                    'end_time'   => $hour['is_active'] ? ($hour['end_time'] ?: '17:00') : '17:00',
                    'is_active'  => $hour['is_active'],
                ]
            );
        }
    }

    private function initDoctorHours(): void
    {
        for ($i = 0; $i <= 6; $i++) {
            $this->doctorHours[$i] = [
                'start_time' => '08:00',
                'end_time'   => '17:00',
                'is_active'  => $i >= 1 && $i <= 5,
            ];
        }
    }

    public function render(): \Illuminate\View\View
    {
        return view('livewire.tenant.staff.staff-form', [
            'roles'       => Role::orderBy('name')->get(),
            'branches'    => Branch::where('is_active', true)->orderBy('name')->get(),
            'specialties' => Specialty::active()->orderBy('name')->get(),
            'dayNames'    => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        ]);
    }
}
