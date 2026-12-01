<?php

namespace Tests\Feature\Integrations;

use App\Models\Platform\Tenant;
use App\Models\Tenant\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected int $branch;
    protected string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->branch = DB::connection('tenant')->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->storage = sys_get_temp_dir() . '/ttmed-int-' . uniqid();
        config(['tenancy.storage_root' => $this->storage]);
        $t = new Tenant();
        $t->uuid = 'tenant-' . uniqid();
        $t->code = 'test';
        app(TenantContext::class)->set($t);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->storage));
        parent::tearDown();
    }

    protected function user(array $permissions): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Tester', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($u->id)->byDefault();
        Auth::shouldReceive('user')->andReturn($u->fresh())->byDefault();
        return $u->fresh();
    }

    protected function patient(array $attrs = []): int
    {
        return DB::connection('tenant')->table('patients')->insertGetId($attrs + [
            'patient_number' => 'PT-' . uniqid(), 'first_name' => 'Anita', 'last_name' => 'Ramdial', 'gender' => 'F',
            'date_of_birth' => '1985-04-12', 'national_id' => '19850412001', 'phone_primary' => '868-555-1234',
            'branch_id' => $this->branch, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function encounter(int $patientId): int
    {
        return DB::connection('tenant')->table('encounters')->insertGetId([
            'patient_id' => $patientId, 'branch_id' => $this->branch, 'encounter_date' => now()->toDateString(),
            'status' => 'with_doctor', 'chief_complaint' => 'Cough for 5 days', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
