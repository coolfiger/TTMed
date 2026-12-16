<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A T&T driver's permit is now matched without its trailing letter (733149F = 733149).
 * Re-key existing permits. Where two patients turn out to hold the same permit, the older
 * file keeps it as its unique key and the clash is written to the audit log for review;
 * no ID number is changed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('tenant');
        $rows = $db->table('patients')->where('id_type', 'drivers_permit')->where('id_foreign', false)
            ->whereNotNull('id_number')->orderBy('id')->get(['id', 'patient_number', 'id_number', 'id_key']);
        $clashes = [];
        $done = [];
        foreach ($rows as $r) {
            if (isset($done[$r->id])) continue;
            $key = \App\Patients\PatientIdentity::key('drivers_permit', $r->id_number);
            if ($key === $r->id_key) continue;
            $holder = $db->table('patients')->where('id_key', $key)->where('id', '!=', $r->id)->first(['id', 'patient_number']);
            if ($holder && $holder->id < $r->id) {
                $clashes[] = "{$r->patient_number} has driver's permit {$r->id_number}, the same permit as {$holder->patient_number}";
                $db->table('patients')->where('id', $r->id)->update(['id_key' => null]);
                continue;
            }
            if ($holder) { // a newer file holds it: the older one wins
                $clashes[] = "{$holder->patient_number} has the same driver's permit as {$r->patient_number} ({$r->id_number})";
                $db->table('patients')->where('id', $holder->id)->update(['id_key' => null]);
                $done[$holder->id] = true;
            }
            $db->table('patients')->where('id', $r->id)->update(['id_key' => $key]);
        }

        if ($clashes && Schema::connection('tenant')->hasTable('audit_logs')) {
            $db->table('audit_logs')->insert([
                'action' => 'patient.duplicate_ids_found', 'resource_type' => 'Patient',
                'description' => "Patients sharing a driver's permit once the trailing letter is ignored. Please review: " . implode('; ', array_slice($clashes, 0, 50)),
                'new_values' => json_encode(['count' => count($clashes)]), 'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $db = DB::connection('tenant');
        foreach ($db->table('patients')->where('id_type', 'drivers_permit')->where('id_foreign', false)->whereNotNull('id_key')->get(['id', 'id_number']) as $r) {
            $db->table('patients')->where('id', $r->id)->update(['id_key' => 'DP:' . \App\Patients\PatientIdentity::normalise($r->id_number)]);
        }
    }
};
