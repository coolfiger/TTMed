<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The imaging screens checked imaging.view / imaging.review, but those permissions were never
 * created, so no one could open them. Create them for doctors and administrators, who review
 * imaging reports (now also from the results inbox).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::connection('tenant')->hasTable('permissions')) return;
        $db = DB::connection('tenant');
        foreach (['imaging.view' => 'View imaging orders and reports', 'imaging.review' => 'Review imaging reports'] as $slug => $name) {
            $id = $db->table('permissions')->where('slug', $slug)->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'module' => 'imaging', 'name' => $name]);
            foreach ($db->table('roles')->whereIn('slug', ['tenant.admin', 'tenant.doctor'])->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void {}
};
