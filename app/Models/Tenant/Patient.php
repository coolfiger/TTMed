<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = [
        'patient_number',
        'title',
        'first_name',
        'last_name',
        'middle_name',
        'preferred_name',
        'gender',
        'date_of_birth',
        'national_id',
        'passport_number',
        'id_type',
        'id_number',
        'id_foreign',
        'phone_primary',
        'phone_secondary',
        'email',
        'address',
        'city',
        'country',
        'occupation',
        'employer',
        'marital_status',
        'blood_type',
        'insurance_provider_id',
        'insurance_policy_number',
        'insurance_group_number',
        'registered_by',
        'primary_doctor_id',
        'branch_id',
        'is_active',
        'is_deceased',
        'deceased_date',
        'notes',
    ];

    protected $casts = [
        'date_of_birth'  => 'date',
        'deceased_date'  => 'date',
        'is_active'      => 'boolean',
        'is_deceased'    => 'boolean',
        'photo_updated_at' => 'datetime',
        'id_foreign'     => 'boolean',
        'api_opt_out'    => 'boolean',
    ];

    /** Whether this centre's database has the API id column yet (checked once per database). */
    private static function hasPublicId(): bool
    {
        static $known = [];
        $db = (string) config('database.connections.tenant.database');
        if ($db === ':memory:') return \Illuminate\Support\Facades\Schema::connection('tenant')->hasColumn('patients', 'public_id');
        return $known[$db] ??= \Illuminate\Support\Facades\Schema::connection('tenant')->hasColumn('patients', 'public_id');
    }

    protected static function booted(): void
    {
        static::creating(function (Patient $p) {
            // The id other software sees through the API: random, so it reveals nothing and can't be guessed.
            if (blank($p->public_id) && self::hasPublicId()) $p->public_id = 'pat_' . strtolower((string) \Illuminate\Support\Str::ulid());
        });
        static::saving(function (Patient $p) {
            // Phones are stored as +18687771234 so SMS and WhatsApp can use them directly.
            // Something unreadable is kept as typed; the screens and the importer reject it before this.
            foreach (['phone_primary', 'phone_secondary'] as $f) {
                if ($p->isDirty($f) || ($p->isDirty('country') && filled($p->$f) && !\App\Support\PhoneNumber::isE164($p->$f))) {
                    $n = \App\Support\PhoneNumber::normalize($p->$f, $p->country);
                    if ($n !== false) $p->$f = $n;
                }
            }
            // Records written by the importer or older code only fill national_id / passport_number.
            if (blank($p->id_number) && !$p->isDirty('id_number')) {
                if (filled($p->national_id)) { $p->id_type = 'national_id'; $p->id_number = $p->national_id; }
                elseif (filled($p->passport_number)) { $p->id_type = 'passport'; $p->id_number = $p->passport_number; }
            }
            // Only when the ID itself changes: a patient flagged as sharing an ID keeps saving other details.
            if ($p->isDirty(['id_type', 'id_number', 'id_foreign'])) {
                $n = \App\Patients\PatientIdentity::normalise($p->id_number);
                $p->id_number  = $n !== '' ? $n : null;
                $p->id_type    = $p->id_number ? ($p->id_type ?: 'national_id') : null;
                $p->id_foreign = $p->id_number ? (bool) $p->id_foreign : false;
                $p->id_key     = \App\Patients\PatientIdentity::key($p->id_type, $p->id_number, $p->id_foreign);
                // Keep the older columns in step for search, imports and document matching.
                // national_id means a T&T national ID to the importer, so foreign IDs are not copied there.
                $wasType = $p->getOriginal('id_type');
                if ($p->id_type === 'national_id' && !$p->id_foreign) $p->national_id = $p->id_number;
                elseif ($wasType === 'national_id') $p->national_id = null;
                if ($p->id_type === 'passport') $p->passport_number = $p->id_number;
                elseif ($wasType === 'passport') $p->passport_number = null;
            }
        });
    }

    /** 1-868-777-1234, for people. The stored value (+18687771234) is what SMS and WhatsApp use. */
    public function getPhoneDisplayAttribute(): string
    {
        return \App\Support\PhoneNumber::display($this->phone_primary);
    }

    public function getPhoneSecondaryDisplayAttribute(): string
    {
        return \App\Support\PhoneNumber::display($this->phone_secondary);
    }

    public function getIdLabelAttribute(): string
    {
        return ($this->id_foreign ? 'Foreign ' . mb_strtolower(\App\Patients\PatientIdentity::label($this->id_type)) : \App\Patients\PatientIdentity::label($this->id_type));
    }

    public function getGenderLabelAttribute(): ?string
    {
        return ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'][$this->gender] ?? ($this->gender ? ucfirst($this->gender) : null);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? route('tenant.patients.photo', ['id' => $this->id, 'v' => $this->photo_updated_at?->timestamp])
            : null;
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->title,
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])));
    }

    public function getDisplayNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getAgeAttribute(): ?int
    {
        return $this->date_of_birth?->age;
    }

    public function insuranceProvider(): BelongsTo
    {
        return $this->belongsTo(InsuranceProvider::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function primaryDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'primary_doctor_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class)->where('is_active', true)->orderBy('allergen');
    }

    public function allAllergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class)->orderBy('allergen');
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(PatientCondition::class)->orderByRaw("CASE status WHEN 'active' THEN 1 WHEN 'chronic' THEN 2 WHEN 'in_remission' THEN 3 WHEN 'resolved' THEN 4 ELSE 0 END");
    }

    public function medications(): HasMany
    {
        return $this->hasMany(PatientMedication::class)->where('is_current', true)->orderBy('medication_name');
    }

    public function allMedications(): HasMany
    {
        return $this->hasMany(PatientMedication::class)->orderBy('medication_name');
    }

    public function surgeries(): HasMany
    {
        return $this->hasMany(PatientSurgery::class)->orderByRaw('surgery_year IS NULL')->orderByDesc('surgery_year')->orderBy('procedure_name');
    }

    public function medicalHistory(): HasOne
    {
        return $this->hasOne(PatientMedicalHistory::class);
    }

    public function familyHistories(): HasMany
    {
        return $this->hasMany(PatientFamilyHistory::class)->orderBy('relationship');
    }

    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class)->orderBy('consent_date', 'desc');
    }

    public function physicalFile(): HasOne
    {
        return $this->hasOne(PatientPhysicalFile::class);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('patient_number', 'like', "%{$term}%")
              ->orWhere('first_name', 'like', "%{$term}%")
              ->orWhere('last_name', 'like', "%{$term}%")
              ->orWhere('phone_primary', 'like', "%{$term}%")
              ->orWhere('email', 'like', "%{$term}%")
              ->orWhere('national_id', 'like', "%{$term}%")
              ->orWhere('id_number', 'like', "%{$term}%");
            // Phones are stored without dashes (+18687771234), so "777-1234" is searched as its digits.
            $digits = preg_replace('/\D/', '', $term);
            if (strlen($digits) >= 4 && preg_match('/^[\d\s\-().+]+$/', $term)) {
                $q->orWhere('phone_primary', 'like', "%{$digits}%")->orWhere('phone_secondary', 'like', "%{$digits}%");
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
