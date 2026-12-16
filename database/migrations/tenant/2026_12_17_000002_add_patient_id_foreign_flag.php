<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign resident flag for patient IDs, and ID numbers stored without spaces or symbols
 * ("19680314-001" → "19680314001"). The unique key was already normalised, so no patient
 * changes which ID they hold; only how the number is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        if (!$s->hasColumn('patients', 'id_foreign')) {
            $s->table('patients', fn (Blueprint $t) => $t->boolean('id_foreign')->default(false)->after('id_number'));
        }

        $db = DB::connection('tenant');
        $changed = 0;
        $db->table('patients')->whereNotNull('id_number')->select('id', 'id_number')->orderBy('id')
            ->chunkById(500, function ($rows) use ($db, &$changed) {
                foreach ($rows as $r) {
                    $clean = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($r->id_number));
                    if ($clean !== $r->id_number) {
                        $db->table('patients')->where('id', $r->id)->update(['id_number' => $clean !== '' ? $clean : null]);
                        $changed++;
                    }
                }
            });

        if ($changed && $s->hasTable('audit_logs')) {
            $db->table('audit_logs')->insert([
                'action' => 'patient.id_numbers_tidied', 'resource_type' => 'Patient',
                'description' => "Removed spaces and symbols from $changed patient ID numbers (the numbers themselves are unchanged).",
                'new_values' => json_encode(['count' => $changed]), 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('patients', fn (Blueprint $t) => $t->dropColumn('id_foreign'));
    }
};
