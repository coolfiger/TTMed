<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lab results, stage 2: critical limits per test (values that need a doctor straight away),
 * who entered each result, a doctor's review note, and an amendment trail so a result that has
 * been reviewed is never changed silently: the earlier value and the reason are kept.
 */
return new class extends Migration
{
    private const CRITICAL = [
        // code => [critical low, critical high]
        'FBS' => ['2.8', '22.2'], 'RBS' => ['2.8', '22.2'], 'PPBS' => ['2.8', '22.2'], 'CBG' => ['2.8', '22.2'], 'OGTT' => ['2.8', '22.2'],
        'HB' => ['7.0', '20.0'], 'POCHB' => ['7.0', '20.0'],
        'PTINR' => [null, '5.0'], 'CA' => ['1.75', '3.25'], 'MG' => ['0.4', null], 'PHOS' => ['0.3', null],
        'TROP' => [null, '52'], 'CREAT' => [null, '600'], 'HBA1C' => [null, '14.0'], 'POCA1C' => [null, '14.0'],
    ];

    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->table('lab_tests', function (Blueprint $t) {
            $t->string('critical_low', 20)->nullable();
            $t->string('critical_high', 20)->nullable();
        });
        $s->table('lab_results', function (Blueprint $t) {
            $t->unsignedBigInteger('entered_by')->nullable();
            $t->text('previous_value')->nullable();
            $t->timestamp('amended_at')->nullable();
            $t->unsignedBigInteger('amended_by')->nullable();
            $t->string('amend_reason', 255)->nullable();
        });
        $s->table('lab_orders', function (Blueprint $t) {
            $t->text('review_note')->nullable();
        });

        $db = DB::connection('tenant');
        foreach (self::CRITICAL as $code => [$low, $high]) {
            $db->table('lab_tests')->where('code', $code)->whereNull('critical_low')->whereNull('critical_high')
                ->update(['critical_low' => $low, 'critical_high' => $high]);
        }

        // Doctors and nurses enter results; doctors review them.
        if ($s->hasTable('permissions')) {
            $id = $db->table('permissions')->where('slug', 'lab.results.enter')->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => 'lab.results.enter', 'module' => 'laboratory', 'name' => 'Enter lab results']);
            foreach ($db->table('roles')->whereIn('slug', ['tenant.admin', 'tenant.doctor', 'tenant.nurse'])->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
            $ack = $db->table('permissions')->where('slug', 'lab.results.acknowledge')->value('id');
            if ($ack) foreach ($db->table('roles')->whereIn('slug', ['tenant.admin'])->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $ack]);
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->table('lab_orders', fn (Blueprint $t) => $t->dropColumn('review_note'));
        $s->table('lab_results', fn (Blueprint $t) => $t->dropColumn(['entered_by', 'previous_value', 'amended_at', 'amended_by', 'amend_reason']));
        $s->table('lab_tests', fn (Blueprint $t) => $t->dropColumn(['critical_low', 'critical_high']));
    }
};
