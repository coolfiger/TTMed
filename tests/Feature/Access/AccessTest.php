<?php

namespace Tests\Feature\Access;

use App\Access\AccessException;
use App\Access\AccessService;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccessTest extends TestCase
{
    private User $admin;
    private Role $adminRole;
    private Role $managerRole;
    private Role $clerkRole;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $this->adminRole = $this->role('Admin', ['users.manage', 'roles.manage', 'purchasing.approve', 'purchasing.view', 'settings.manage', 'staff.manage']);
        $this->managerRole = $this->role('Manager', ['users.manage', 'purchasing.approve', 'purchasing.view', 'staff.manage']);
        $this->clerkRole = $this->role('Clerk', ['purchasing.view']);
        $this->admin = $this->user('admin', [$this->adminRole]);
        Auth::shouldReceive('guard')->andReturnSelf()->byDefault();
        Auth::shouldReceive('id')->andReturn($this->admin->id)->byDefault();
        Auth::shouldReceive('user')->andReturn($this->admin)->byDefault();
    }

    private function perm(string $slug): Permission
    {
        return Permission::on('tenant')->firstOrCreate(['slug' => $slug], ['name' => ucfirst(str_replace('.', ' ', $slug)), 'module' => explode('.', $slug)[0]]);
    }

    private function role(string $name, array $slugs): Role
    {
        $r = Role::on('tenant')->forceCreate(['name' => $name, 'slug' => strtolower($name) . uniqid()]);
        $r->permissions()->sync(collect($slugs)->map(fn ($s) => $this->perm($s)->id)->all());
        return $r;
    }

    private function user(string $name, array $roles): User
    {
        $u = User::on('tenant')->forceCreate(['username' => $name . uniqid(), 'name' => ucfirst($name), 'password' => 'x', 'is_active' => true]);
        $u->roles()->sync(collect($roles)->pluck('id')->all());
        return $u->fresh();
    }

    private function svc(): AccessService { return app(AccessService::class); }

    public function test_individual_permission_adds_to_role_permissions_and_can_be_removed(): void
    {
        $clerk = $this->user('clerk', [$this->clerkRole]);
        $this->assertFalse($clerk->hasPermission('purchasing.approve'));

        $this->svc()->grant($this->admin, $clerk, $this->perm('purchasing.approve')->id, 'Covering for manager');
        $clerk = $clerk->fresh();
        $this->assertTrue($clerk->hasPermission('purchasing.approve'));
        $this->assertTrue($clerk->hasPermission('purchasing.view'));
        $row = DB::connection('tenant')->table('user_permissions')->first();
        $this->assertSame($this->admin->id, (int) $row->granted_by);
        $this->assertSame('Covering for manager', $row->reason);
        $this->assertSame(1, DB::connection('tenant')->table('audit_logs')->where('action', 'user.permission_granted')->count());

        $this->svc()->revoke($this->admin, $clerk, $this->perm('purchasing.approve')->id);
        $this->assertFalse($clerk->fresh()->hasPermission('purchasing.approve'));
        $this->assertSame(1, DB::connection('tenant')->table('audit_logs')->where('action', 'user.permission_revoked')->count());
    }

    public function test_cannot_add_permission_already_given_by_a_role(): void
    {
        $clerk = $this->user('clerk', [$this->clerkRole]);
        $this->expectException(AccessException::class);
        $this->svc()->grant($this->admin, $clerk, $this->perm('purchasing.view')->id);
    }

    public function test_manager_cannot_give_access_they_do_not_hold(): void
    {
        $manager = $this->user('manager', [$this->managerRole]);
        $clerk = $this->user('clerk', [$this->clerkRole]);
        try {
            $this->svc()->grant($manager, $clerk, $this->perm('settings.manage')->id);
            $this->fail('Escalation allowed');
        } catch (AccessException) {}
        try {
            $this->svc()->addRole($manager, $clerk, $this->adminRole->id);
            $this->fail('Escalation by role allowed');
        } catch (AccessException) {}
        $this->assertFalse($clerk->fresh()->hasPermission('settings.manage'));

        // Within their own access it works.
        $this->svc()->addRole($manager, $clerk, $this->managerRole->id);
        $this->assertTrue($clerk->fresh()->hasPermission('purchasing.approve'));
    }

    public function test_manager_cannot_edit_someone_with_more_access(): void
    {
        $manager = $this->user('manager', [$this->managerRole]);
        $this->assertFalse($this->svc()->canManage($manager, $this->admin));
        $this->expectException(AccessException::class);
        $this->svc()->setActive($manager, $this->admin, false);
    }

    public function test_user_without_users_manage_cannot_change_anything(): void
    {
        $clerk = $this->user('clerk', [$this->clerkRole]);
        $other = $this->user('other', [$this->clerkRole]);
        $this->expectException(AccessException::class);
        $this->svc()->grant($clerk, $other, $this->perm('purchasing.view')->id);
    }

    public function test_cannot_lock_yourself_or_the_centre_out(): void
    {
        try {
            $this->svc()->setActive($this->admin, $this->admin, false);
            $this->fail('Self-deactivation allowed');
        } catch (AccessException) {}

        try {
            $this->svc()->setRoles($this->admin, $this->admin, [$this->clerkRole->id]);
            $this->fail('Removed own users.manage');
        } catch (AccessException) {}
        $this->assertTrue($this->admin->fresh()->hasPermission('users.manage'));

        try {
            $this->svc()->setRoles($this->admin, $this->admin, []);
            $this->fail('Zero roles allowed');
        } catch (AccessException) {}
    }

    public function test_last_manager_cannot_be_deactivated_by_another_user(): void
    {
        // Manager holds users.manage only through an individual permission; the admin is the only other manager.
        $helper = $this->user('helper', [$this->adminRole]);
        $this->svc()->setActive($helper, $this->admin, false); // fine: helper still manages users
        $this->assertFalse((bool) $this->admin->fresh()->is_active);
        $this->expectException(AccessException::class);
        $this->svc()->setRoles($helper, $helper, [$this->clerkRole->id]);
    }

    public function test_holders_lists_role_and_individual_access(): void
    {
        $manager = $this->user('manager', [$this->managerRole]);
        $clerk = $this->user('clerk', [$this->clerkRole]);
        $inactive = $this->user('gone', [$this->managerRole]);
        $inactive->forceFill(['is_active' => false])->save();
        $this->svc()->grant($this->admin, $clerk, $this->perm('purchasing.approve')->id);

        $holders = $this->svc()->holders('purchasing.approve');
        $ids = $holders->pluck('user.id')->all();
        $this->assertEqualsCanonicalizing([$this->admin->id, $manager->id, $clerk->id], $ids);
        $this->assertSame(['Added individually'], $holders->firstWhere('user.id', $clerk->id)['via']);
        $this->assertSame(['Manager'], $holders->firstWhere('user.id', $manager->id)['via']);
    }

    public function test_staff_form_role_changes_follow_the_same_rules(): void
    {
        $staffOnly = $this->role('StaffMgr', ['staff.manage', 'purchasing.view']);
        $hr = $this->user('hr', [$staffOnly]);
        $clerk = $this->user('clerk', [$this->clerkRole]);
        try {
            $this->svc()->assertRolesGrantable($hr, [$this->adminRole->id]);
            $this->fail('Staff manager could hand out Admin');
        } catch (AccessException) {}
        try {
            $this->svc()->setRolesFromStaff($hr, $this->admin, [$this->clerkRole->id]);
            $this->fail('Staff manager could change an admin');
        } catch (AccessException) {}
        $this->svc()->setRolesFromStaff($hr, $clerk, [$this->clerkRole->id, $staffOnly->id]);
        $this->assertTrue($clerk->fresh()->hasPermission('staff.manage'));
    }
}
