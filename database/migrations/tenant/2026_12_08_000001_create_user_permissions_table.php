<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Individual permissions given to a user on top of their roles. Additive only:
 * a user's access is everything their roles give plus anything listed here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('user_permissions');
        $s->create('user_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->string('reason', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->primary(['user_id', 'permission_id']);
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $t->foreign('granted_by')->references('id')->on('users')->nullOnDelete();
        });

        // Make sure administrators can manage roles (the screen is now in Settings).
        $db = DB::connection('tenant');
        $perm = $db->table('permissions')->where('slug', 'roles.manage')->value('id')
            ?? $db->table('permissions')->insertGetId(['slug' => 'roles.manage', 'module' => 'users', 'name' => 'Manage roles and permissions']);
        foreach ($db->table('roles')->where('slug', 'tenant.admin')->pluck('id') as $roleId) {
            $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $perm]);
        }
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('user_permissions');
    }
};
