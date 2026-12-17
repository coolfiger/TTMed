<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Store existing patient phones as E.164 (+18687771234), read against each patient's country
 * (Trinidad and Tobago when blank). Only the format changes, never the number; anything that
 * can't be read as a phone number is left exactly as it was, to be fixed by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('tenant');
        $db->table('patients')
            ->where(fn ($q) => $q->whereNotNull('phone_primary')->orWhereNotNull('phone_secondary'))
            ->select(['id', 'country', 'phone_primary', 'phone_secondary'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($db) {
                foreach ($rows as $r) {
                    $set = [];
                    foreach (['phone_primary', 'phone_secondary'] as $f) {
                        if ($r->$f === null || $r->$f === '' || PhoneNumber::isE164($r->$f)) continue;
                        $n = PhoneNumber::normalize($r->$f, $r->country);
                        if ($n !== false && $n !== null) $set[$f] = $n;
                    }
                    if ($set) $db->table('patients')->where('id', $r->id)->update($set);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the screens show both formats correctly.
    }
};
