<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the AI scribe and record-import permissions to existing centres. New centres get them
 * from TenantDefaultRolesSeeder.
 */
return new class extends Migration
{
    private const PERMS = [
        'ai_scribe.use'       => ['consultation', 'Use the AI scribe in consultations',
                                  ['tenant.admin', 'tenant.senior_medical', 'tenant.doctor', 'tenant.specialist', 'tenant.junior_medical']],
        'integrations.review' => ['settings', 'Review and import external EMR/EHR records',
                                  ['tenant.admin', 'tenant.manager', 'tenant.records_clerk']],
    ];

    public function up(): void
    {
        $db = DB::connection('tenant');
        foreach (self::PERMS as $slug => [$module, $name, $roles]) {
            $id = $db->table('permissions')->where('slug', $slug)->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'module' => $module, 'name' => $name]);
            foreach ($db->table('roles')->whereIn('slug', $roles)->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        DB::connection('tenant')->table('permissions')->whereIn('slug', array_keys(self::PERMS))->delete();
    }
};
