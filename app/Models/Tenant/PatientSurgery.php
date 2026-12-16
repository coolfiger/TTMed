<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientSurgery extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = ['patient_id', 'procedure_name', 'surgery_year', 'hospital', 'notes', 'encounter_id', 'recorded_by', 'removed_by'];

    protected $casts = ['surgery_year' => 'integer'];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
