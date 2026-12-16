<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One identity document per patient (national ID, driver's permit or passport) with a
 * normalised key that is unique per document type, plus an optional photo.
 *
 * Existing national_id / passport_number values are copied, not removed: the importer and
 * older records still read them. If two patients already share a number, the oldest keeps
 * the unique key and the others are listed in the audit log for the centre to review.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        if ($s->hasColumn('patients', 'id_key')) {
            $s->table('patients', function (Blueprint $t) {
                $t->dropUnique('patients_id_key_unique');
                $t->dropColumn(['id_type', 'id_number', 'id_key']);
            });
        }
        if ($s->hasColumn('patients', 'photo_path')) {
            $s->table('patients', fn (Blueprint $t) => $t->dropColumn(['photo_path', 'photo_updated_at']));
        }

        $s->table('patients', function (Blueprint $t) {
            $t->string('id_type', 20)->nullable()->after('passport_number');
            $t->string('id_number', 50)->nullable()->after('id_type');
            $t->string('id_key', 80)->nullable()->after('id_number');
            $t->string('photo_path', 255)->nullable();
            $t->timestamp('photo_updated_at')->nullable();
        });

        $db = DB::connection('tenant');
        $seen = [];
        $clashes = [];
        $db->table('patients')->select('id', 'patient_number', 'national_id', 'passport_number')->orderBy('id')
            ->chunkById(500, function ($rows) use ($db, &$seen, &$clashes) {
                foreach ($rows as $r) {
                    [$type, $number] = filled($r->national_id) ? ['national_id', $r->national_id]
                        : (filled($r->passport_number) ? ['passport', $r->passport_number] : [null, null]);
                    if (!$type) continue;
                    $key = \App\Patients\PatientIdentity::key($type, $number);
                    $update = ['id_type' => $type, 'id_number' => trim($number)];
                    if ($key && !isset($seen[$key])) {
                        $seen[$key] = $r->patient_number;
                        $update['id_key'] = $key;
                    } elseif ($key) {
                        $clashes[] = "{$r->patient_number} shares ID " . trim($number) . " with {$seen[$key]}";
                    }
                    $db->table('patients')->where('id', $r->id)->update($update);
                }
            });

        $s->table('patients', fn (Blueprint $t) => $t->unique('id_key', 'patients_id_key_unique'));

        if ($clashes && $s->hasTable('audit_logs')) {
            $db->table('audit_logs')->insert([
                'action' => 'patient.duplicate_ids_found', 'resource_type' => 'Patient',
                'description' => 'Patients sharing an ID number when IDs became unique — please review: ' . implode('; ', array_slice($clashes, 0, 50)),
                'new_values' => json_encode(['count' => count($clashes)]), 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('patients', function (Blueprint $t) {
            $t->dropUnique('patients_id_key_unique');
            $t->dropColumn(['id_type', 'id_number', 'id_key', 'photo_path', 'photo_updated_at']);
        });
    }
};
