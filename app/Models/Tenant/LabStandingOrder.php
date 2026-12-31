<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tests that repeat on a schedule, for example HbA1c every 3 months. */
class LabStandingOrder extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['test_ids' => 'array', 'panel_ids' => 'array', 'next_due' => 'date'];

    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function orderedBy(): BelongsTo { return $this->belongsTo(User::class, 'ordered_by'); }

    public function describe(): string
    {
        $names = LabPanel::on('tenant')->whereIn('id', $this->panel_ids ?? [])->pluck('name')
            ->concat(LabTest::on('tenant')->whereIn('id', $this->test_ids ?? [])->pluck('name'));
        return $names->implode(', ') . ' every ' . ($this->every === 1 ? $this->unit : "{$this->every} {$this->unit}s");
    }
}
