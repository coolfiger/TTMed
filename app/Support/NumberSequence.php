<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Gap-free running numbers kept in the current centre's own database, so each
 * centre's numbering is independent and can never overlap with another's.
 */
class NumberSequence
{
    public static function next(string $name): int
    {
        $db = DB::connection('tenant');
        return $db->transaction(function () use ($db, $name) {
            $row = $db->table('number_sequences')->where('name', $name)->lockForUpdate()->first();
            if (!$row) {
                $db->table('number_sequences')->insert(['name' => $name, 'last_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
                return 1;
            }
            $next = $row->last_number + 1;
            $db->table('number_sequences')->where('id', $row->id)->update(['last_number' => $next, 'updated_at' => now()]);
            return $next;
        });
    }
}
