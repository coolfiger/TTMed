<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PediatricMilestone extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'patient_id', 'encounter_id', 'recorded_by', 'age_months',
        'gross_motor', 'fine_motor', 'language_communication', 'social_emotional',
        'developmental_concerns', 'recorded_at',
    ];

    protected $casts = [
        'developmental_concerns' => 'boolean',
        'recorded_at'            => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
