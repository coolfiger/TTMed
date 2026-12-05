<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Purchasing access for existing centres. New centres get these from TenantDefaultRolesSeeder. */
return new class extends Migration
{
    private const PERMS = [
        'purchasing.view'    => ['View purchase orders and suppliers', ['tenant.admin', 'tenant.manager', 'tenant.accountant', 'tenant.auditor']],
        'purchasing.create'  => ['Create purchase orders and manage suppliers', ['tenant.admin', 'tenant.manager']],
        'purchasing.approve' => ['Approve purchase orders', ['tenant.admin', 'tenant.manager', 'tenant.accountant']],
        'purchasing.receive' => ['Receive deliveries against purchase orders', ['tenant.admin', 'tenant.manager']],
    ];

    public function up(): void
    {
        $db = DB::connection('tenant');
        foreach (self::PERMS as $slug => [$name, $roles]) {
            $id = $db->table('permissions')->where('slug', $slug)->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'module' => 'purchasing', 'name' => $name]);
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
