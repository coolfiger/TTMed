<?php

namespace App\Livewire\Tenant\Users;

use App\Access\AccessException;
use App\Access\AccessService;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create a user, or manage one: details, roles, individually added permissions,
 * and a summary of everything they can do. All access changes go through
 * AccessService, which enforces the rules and writes the audit log.
 */
#[Layout('layouts.app-workspace')]
class UserForm extends Component
{
    #[Locked] public ?int $userId = null;

    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $branchId = '';
    public bool $isActive = true;
    public array $selectedRoles = [];   // new users only

    // Access panel
    public string $addRoleId = '';
    public string $addPermissionId = '';
    public string $permissionSearch = '';
    public string $grantReason = '';

    public string $notice = '';
    public string $accessError = '';

    public function mount(?int $user = null): void
    {
        $actor = $this->actor();
        abort_unless(app(AccessService::class)->canManageUsers($actor), 403);
        if ($user) {
            $u = User::findOrFail($user);
            $this->userId = $u->id;
            $this->fill([
                'name' => $u->name, 'username' => $u->username, 'email' => $u->email ?? '',
                'branchId' => (string) ($u->branch_id ?? ''), 'isActive' => (bool) $u->is_active,
            ]);
        }
    }

    private function actor(): ?User
    {
        return Auth::guard('tenant')->user();
    }

    private function target(): ?User
    {
        return $this->userId ? User::with(['roles.permissions', 'directPermissions'])->findOrFail($this->userId) : null;
    }

    private function access(): AccessService
    {
        return app(AccessService::class);
    }

    public function save()
    {
        $actor = $this->actor();
        $svc = $this->access();
        $target = $this->target();
        $this->accessError = '';

        try {
            $svc->authorizeManage($actor, $target);
        } catch (AccessException $e) {
            $this->accessError = $e->getMessage();
            return null;
        }

        $this->username = strtolower(trim($this->username));
        $rules = [
            'name' => 'required|string|max:150',
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('tenant.users', 'username')->ignore($this->userId)],
            'email' => 'nullable|email|max:150',
            'branchId' => ['nullable', Rule::exists('tenant.branches', 'id')],
            'password' => $target ? 'nullable|string|min:8' : 'required|string|min:8',
        ];
        if (!$target) {
            $rules['selectedRoles'] = 'required|array|min:1';
            $rules['selectedRoles.*'] = ['integer', Rule::exists('tenant.roles', 'id')];
        }
        $this->validate($rules, ['selectedRoles.required' => 'Choose at least one role.']);

        $data = ['name' => $this->name, 'username' => $this->username, 'email' => $this->email ?: null, 'branch_id' => $this->branchId ?: null];
        if ($this->password) $data['password'] = Hash::make($this->password);

        try {
            if ($target) {
                $svc->setActive($actor, $target, $this->isActive);
                $before = $target->only(['name', 'username', 'email', 'branch_id']);
                $target->update($data);
                $changed = array_diff_assoc(array_map('strval', $target->only(array_keys($before))), array_map('strval', $before));
                if ($changed || $this->password) {
                    app(AuditService::class)->logTenant('user.updated', 'user', $target->id, array_intersect_key($before, $changed),
                        $changed + ($this->password ? ['password' => 'changed'] : []), "Updated user {$target->name}");
                }
                $this->password = '';
                $this->notice = 'Saved.';
                return null;
            }

            // New user: check the roles before creating anything.
            $slugs = Role::with('permissions')->whereIn('id', $this->selectedRoles)->get()->flatMap->permissions->pluck('slug')->unique();
            if ($missing = $svc->missing($actor, $slugs)) {
                throw new AccessException('You cannot give a role that includes access you do not have yourself.');
            }
            $new = DB::connection('tenant')->transaction(function () use ($data, $actor, $svc) {
                $u = User::create($data + ['is_active' => true]);
                $svc->setRoles($actor, $u, $this->selectedRoles);
                return $u;
            });
            app(AuditService::class)->logTenant('user.created', 'user', $new->id, null, ['username' => $new->username], "Created user {$new->name}");
            session()->flash('message', "Created {$new->name}. You can add more roles or individual permissions below.");
            return $this->redirectRoute('tenant.users.edit', $new->id, navigate: false);
        } catch (AccessException $e) {
            $this->accessError = $e->getMessage();
            return null;
        }
    }

    // ── Access changes (existing users) ─────────────────────────────

    private function run(callable $fn, string $ok): void
    {
        $this->accessError = ''; $this->notice = '';
        try {
            $fn($this->actor(), $this->target());
            $this->notice = $ok;
        } catch (AccessException $e) {
            $this->accessError = $e->getMessage();
        }
    }

    public function addRole(): void
    {
        if (!$this->userId || !$this->addRoleId) return;
        $role = Role::find((int) $this->addRoleId);
        if (!$role) return;
        $this->run(fn ($a, $t) => $this->access()->addRole($a, $t, $role->id), "Added the {$role->name} role.");
        $this->addRoleId = '';
    }

    public function removeRole(int $roleId): void
    {
        if (!$this->userId) return;
        $role = Role::find($roleId);
        if (!$role) return;
        $this->run(fn ($a, $t) => $this->access()->removeRole($a, $t, $role->id), "Removed the {$role->name} role.");
    }

    public function grantPermission(): void
    {
        if (!$this->userId || !$this->addPermissionId) return;
        $perm = Permission::find((int) $this->addPermissionId);
        if (!$perm) return;
        $this->run(fn ($a, $t) => $this->access()->grant($a, $t, $perm->id, $this->grantReason), "Added \"{$perm->name}\".");
        $this->addPermissionId = ''; $this->grantReason = ''; $this->permissionSearch = '';
    }

    public function revokePermission(int $permissionId): void
    {
        if (!$this->userId) return;
        $perm = Permission::find($permissionId);
        if (!$perm) return;
        $this->run(fn ($a, $t) => $this->access()->revoke($a, $t, $perm->id), "Removed \"{$perm->name}\".");
    }

    public function render()
    {
        $actor = $this->actor();
        $target = $this->target();
        $held = $actor->getAllPermissions()->pluck('slug')->all();
        $roles = Role::with('permissions:id,slug')->withCount('permissions')->orderBy('name')->get()
            ->each(fn ($r) => $r->setAttribute('grantable', !array_diff($r->permissions->pluck('slug')->all(), $held)));

        $view = ['roles' => $roles, 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'target' => $target,
                 'canEdit' => $target ? $this->access()->canManage($actor, $target) : true];

        if ($target) {
            $viaRole = [];
            foreach ($target->roles as $r) foreach ($r->permissions as $p) $viaRole[$p->id][] = $r->name;
            $direct = $target->directPermissions->keyBy('id');
            $grantors = User::whereIn('id', $direct->pluck('pivot.granted_by')->filter())->pluck('name', 'id');

            $all = Permission::orderBy('module')->orderBy('name')->get();
            $effective = $all->filter(fn ($p) => isset($viaRole[$p->id]) || $direct->has($p->id))->groupBy('module');
            $term = mb_strtolower(trim($this->permissionSearch));
            $addable = $all->reject(fn ($p) => isset($viaRole[$p->id]) || $direct->has($p->id))
                ->filter(fn ($p) => in_array($p->slug, $held, true))
                ->filter(fn ($p) => $term === '' || str_contains(mb_strtolower($p->name . ' ' . $p->module . ' ' . $p->slug), $term))
                ->groupBy('module');

            $view += compact('viaRole', 'direct', 'grantors', 'effective', 'addable');
            $view['totalEffective'] = $effective->flatten()->count();
            $view['moduleLabel'] = fn ($m) => ucwords(str_replace('_', ' ', $m));
        }

        return view('livewire.tenant.users.user-form', $view);
    }
}
