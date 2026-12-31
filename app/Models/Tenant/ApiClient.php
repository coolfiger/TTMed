<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A credential another piece of software uses to read this centre's data through the API. */
class ApiClient extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $hidden = ['secret_hash', 'previous_secret_hash'];

    protected $casts = [
        'scopes' => 'array', 'branch_ids' => 'array', 'ip_allowlist' => 'array', 'is_active' => 'boolean',
        'expires_on' => 'date', 'revoked_at' => 'datetime', 'last_used_at' => 'datetime', 'previous_secret_until' => 'datetime',
    ];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usable(): bool
    {
        return $this->status() === 'active';
    }

    public function status(): string
    {
        if ($this->revoked_at) return 'revoked';
        if ($this->expires_on && $this->expires_on->lt(today())) return 'expired';
        return $this->is_active ? 'active' : 'paused';
    }

    public function can(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }
}
