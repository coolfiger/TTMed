<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Read-only API access for other software. Everything lives in the centre's own database:
 * credentials, the short-lived tokens issued for them, and a log of every request.
 * Secrets and tokens are stored only as hashes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $s = Schema::connection('tenant');
        $s->create('api_clients', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('purpose', 500)->nullable();
            $t->string('client_id', 40)->unique();              // public, e.g. ttm_cl_…
            $t->string('secret_hash', 255);
            $t->char('secret_hint', 4);                         // last 4 characters, to tell secrets apart
            $t->string('previous_secret_hash', 255)->nullable(); // still accepted until previous_secret_until, while software switches over
            $t->timestamp('previous_secret_until')->nullable();
            $t->json('scopes');                                 // data areas it may read
            $t->string('identity', 10)->default('none');        // how patients appear: none, basic, full
            $t->json('branch_ids')->nullable();                 // null = all branches
            $t->json('ip_allowlist');                           // IPs / CIDR ranges allowed to call
            $t->unsignedSmallInteger('rate_limit')->default(120); // requests per minute
            $t->date('expires_on');
            $t->boolean('is_active')->default(true);
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->string('last_used_ip', 45)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        $s->create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('api_client_id')->index();
            $t->char('token_hash', 64)->unique();               // sha256 of the token
            $t->string('ip', 45)->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        $s->create('api_request_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('api_client_id')->nullable()->index();
            $t->string('client_ref', 40)->nullable();           // the client_id presented, even if unknown
            $t->string('method', 8);
            $t->string('path', 255);
            $t->string('query', 500)->nullable();
            $t->unsignedSmallInteger('status');
            $t->string('outcome', 30)->nullable();              // ok, bad_secret, ip_blocked, scope_denied …
            $t->string('ip', 45)->nullable();
            $t->unsignedInteger('records')->default(0);
            $t->json('patient_ids')->nullable();                // which patients' data went out
            $t->unsignedInteger('duration_ms')->default(0);
            $t->char('request_id', 26)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        $s->table('patients', function (Blueprint $t) {
            $t->string('public_id', 30)->nullable()->unique();  // id given to other software, never the internal number
            $t->boolean('api_opt_out')->default(false);         // patient asked not to be shared with other software
        });

        $db = DB::connection('tenant');
        $db->table('patients')->whereNull('public_id')->orderBy('id')->select('id')->chunkById(500, function ($rows) use ($db) {
            foreach ($rows as $r) $db->table('patients')->where('id', $r->id)->update(['public_id' => 'pat_' . strtolower((string) Str::ulid())]);
        });

        if ($s->hasTable('permissions')) {
            $id = $db->table('permissions')->where('slug', 'api.manage')->value('id')
                ?? $db->table('permissions')->insertGetId(['slug' => 'api.manage', 'module' => 'settings', 'name' => 'Manage API access for other software']);
            foreach ($db->table('roles')->whereIn('slug', ['tenant.admin'])->pluck('id') as $roleId) {
                $db->table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        $s = Schema::connection('tenant');
        $s->dropIfExists('api_request_logs');
        $s->dropIfExists('api_tokens');
        $s->dropIfExists('api_clients');
        $s->table('patients', function (Blueprint $t) {
            $t->dropUnique(['public_id']);
            $t->dropColumn(['public_id', 'api_opt_out']);
        });
    }
};
