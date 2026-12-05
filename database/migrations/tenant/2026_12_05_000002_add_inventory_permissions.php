<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Inventory access levels for existing centres. New centres get them from TenantDefaultRolesSeeder. */
return new class extends Migration
{
    private const PERMS = [
        // Everyone clinical or front-desk can look stock up.
        'inventory.view'       => ['inventory', 'View and search inventory',
            ['tenant.admin', 'tenant.manager', 'tenant.senior_medical', 'tenant.doctor', 'tenant.specialist', 'tenant.nurse', 'tenant.junior_medical', 'tenant.receptionist', 'tenant.records_clerk']],
        'inventory.count'      => ['inventory', 'Count stock, record use and request adjustments',
            ['tenant.admin', 'tenant.manager', 'tenant.senior_medical', 'tenant.nurse']],
        'inventory.manage'     => ['inventory', 'Inventory master: receive, upload, transfer, adjust and approve',
            ['tenant.admin', 'tenant.manager']],
        'inventory.controlled' => ['inventory', 'Handle controlled drugs (Dangerous Drugs Act)',
            ['tenant.admin']],
    ];

    public function up(): void
    {
        $db = DB::connection('tenant');
        foreach (self::PERMS as $slug => [$module, $name, $roles]) {
            $id = $db->table('permissions')->where('slug', $slug)->value('id');
            if ($id) $db->table('permissions')->where('id', $id)->update(['name' => $name]);
            else $id = $db->table('permissions')->insertGetId(['slug' => $slug, 'module' => $module, 'name' => $name]);
            foreach ($db->table('roles')->whereIn('slug', $roles)->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        DB::connection('tenant')->table('permissions')->whereIn('slug', ['inventory.count', 'inventory.controlled'])->delete();
    }
};
