<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LabPanel extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['name', 'code', 'description', 'is_active', 'service_id', 'performed_by', 'partner_id', 'fasting'];

    protected $casts = ['is_active' => 'boolean', 'fasting' => 'boolean'];

    public function service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(LabPartner::class, 'partner_id');
    }

    public function isInHouse(): bool
    {
        return $this->performed_by === 'in_house';
    }

    public function tests(): BelongsToMany
    {
        return $this->belongsToMany(LabTest::class, 'lab_panel_tests', 'panel_id', 'test_id')
                    ->orderBy('sort_order');
    }
}
