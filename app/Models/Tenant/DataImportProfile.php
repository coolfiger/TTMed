<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class DataImportProfile extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['mapping' => 'array', 'options' => 'array'];

    public static function keyFor(?string $source): ?string
    {
        $k = trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $source)));
        return $k === '' ? null : mb_substr($k, 0, 120);
    }
}
