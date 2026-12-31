<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/** An outside laboratory the centre sends specimens to. */
class LabPartner extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['name', 'phone', 'email', 'address', 'account_number', 'notes', 'is_active',
        'feed_enabled', 'feed_format', 'feed_secret', 'last_received_at', 'last_feed_error'];

    protected $hidden = ['feed_secret'];

    protected $casts = ['is_active' => 'boolean', 'feed_enabled' => 'boolean', 'feed_secret' => 'encrypted', 'last_received_at' => 'datetime'];

    /** The lab signs each message with HMAC-SHA256 of the body using this secret. */
    public function verifies(string $body, string $signature): bool
    {
        return $this->feed_enabled && $this->feed_secret && $signature !== ''
            && hash_equals(hash_hmac('sha256', $body, $this->feed_secret), strtolower(trim($signature)));
    }
}
