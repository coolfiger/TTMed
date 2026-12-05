<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCount extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_counts';

    protected $guarded = ['id'];

    protected $casts = ['submitted_at' => 'datetime', 'approved_at' => 'datetime'];

    public function lines(): HasMany { return $this->hasMany(InventoryCountLine::class, 'count_id'); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function starter(): BelongsTo { return $this->belongsTo(User::class, 'started_by'); }
    public function submitter(): BelongsTo { return $this->belongsTo(User::class, 'submitted_by'); }
}
