<?php

namespace App\Access;

use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * The only place a user's roles, individual permissions or active status change.
 * Works on the current centre's database only.
 *
 * Rules:
 *  - the person making the change needs users.manage
 *  - nobody can give or take away access they do not hold themselves, and nobody
 *    can manage someone whose access goes beyond their own (no privilege escalation)
 *  - the centre always keeps at least one active user who can manage users, and
 *    nobody can remove their own ability to manage users or deactivate themselves
 *  - every change is written to the audit log
 */
class AccessService
{
    public const MANAGE = 'users.manage';

    public function __construct(private AuditService $audit) {}

    // ── Checks ───────────────────────────────────────────────────────

    public function canManageUsers(?User $actor): bool
    {
        return (bool) $actor?->is_active && $actor->hasPermission(self::MANAGE);
    }

    /** Slugs the actor holds. */
    private function held(User $actor): array
    {
        return $this->fresh($actor)->getAllPermissions()->pluck('slug')->all();
    }

    /** Permission slugs the actor lacks from the given list. */
    public function missing(User $actor, iterable $slugs): array
    {
        return array_values(array_diff(collect($slugs)->all(), $this->held($actor)));
    }

    /** True when the actor may edit this user at all (their access is within the actor's). */
    public function canManage(User $actor, User $target): bool
    {
        if (!$this->canManageUsers($actor)) return false;
        if ($actor->id === $target->id) return true;
        return !$this->missing($actor, $this->fresh($target)->getAllPermissions()->pluck('slug'));
    }

    public function authorizeManage(User $actor, ?User $target = null): void
    {
        if (!$this->canManageUsers($actor)) {
            throw new AccessException('You do not have permission to manage users.');
        }
        if ($target && !$this->canManage($actor, $target)) {
            throw new AccessException("{$target->name} has access you do not have, so only someone with at least the same access can change their account.");
        }
    }

    private function requireHeld(User $actor, iterable $slugs, string $what): void
    {
        if ($missing = $this->missing($actor, $slugs)) {
            $names = Permission::whereIn('slug', $missing)->orderBy('name')->pluck('name')->take(3)->implode(', ');
            throw new AccessException("You cannot {$what} because it includes access you do not have yourself ({$names}" . (count($missing) > 3 ? ', …' : '') . ').');
        }
    }

    // ── Changes ──────────────────────────────────────────────────────

    /** Replace a user's roles. */
    public function setRoles(User $actor, User $target, array $roleIds): void
    {
        $this->authorizeManage($actor, $target);
        $this->applyRoles($actor, $target, $roleIds);
    }

    /**
     * Roles set from the Staff form, which needs staff.manage rather than users.manage.
     * The same no-escalation and no-lockout rules apply.
     */
    public function setRolesFromStaff(User $actor, User $target, array $roleIds): void
    {
        if (!$actor->is_active || !$actor->hasPermission('staff.manage')) throw new AccessException('You do not have permission to manage staff.');
        if ($actor->id !== $target->id && $this->missing($actor, $this->fresh($target)->getAllPermissions()->pluck('slug'))) {
            throw new AccessException("{$target->name} has access you do not have, so you cannot change their roles.");
        }
        $this->applyRoles($actor, $target, $roleIds);
    }

    /** Throws if the actor could not give these roles to a new user. */
    public function assertRolesGrantable(User $actor, array $roleIds): void
    {
        foreach (Role::with('permissions')->whereIn('id', array_map('intval', $roleIds))->get() as $r) {
            $this->requireHeld($actor, $r->permissions->pluck('slug'), "give the {$r->name} role");
        }
    }

    private function applyRoles(User $actor, User $target, array $roleIds): void
    {
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));
        $roles = Role::with('permissions')->whereIn('id', $roleIds)->get();
        if ($roles->count() !== count($roleIds)) throw new AccessException('One of the selected roles no longer exists.');
        if ($roles->isEmpty()) throw new AccessException('A user needs at least one role.');

        $current = $target->roles()->with('permissions')->get();
        $added = $roles->whereNotIn('id', $current->pluck('id'));
        $removed = $current->whereNotIn('id', $roles->pluck('id'));
        if ($added->isEmpty() && $removed->isEmpty()) return;

        foreach ($added as $r) $this->requireHeld($actor, $r->permissions->pluck('slug'), "give the {$r->name} role");
        foreach ($removed as $r) $this->requireHeld($actor, $r->permissions->pluck('slug'), "remove the {$r->name} role");

        $this->guarded($actor, $target, function () use ($target, $roleIds) {
            $target->roles()->sync($roleIds);
        });

        $this->audit->logTenant('user.roles_changed', 'user', $target->id,
            ['roles' => $current->pluck('name')->values()->all()],
            ['roles' => $roles->pluck('name')->values()->all(), 'added' => $added->pluck('name')->values()->all(), 'removed' => $removed->pluck('name')->values()->all()],
            "Changed roles for {$target->name}");
    }

    public function addRole(User $actor, User $target, int $roleId): void
    {
        $this->setRoles($actor, $target, array_merge($target->roles()->pluck('roles.id')->all(), [$roleId]));
    }

    public function removeRole(User $actor, User $target, int $roleId): void
    {
        $this->setRoles($actor, $target, array_diff($target->roles()->pluck('roles.id')->all(), [$roleId]));
    }

    /** Give one permission to a user on top of their roles. */
    public function grant(User $actor, User $target, int $permissionId, ?string $reason = null): void
    {
        $this->authorizeManage($actor, $target);
        $perm = Permission::findOrFail($permissionId);
        $this->requireHeld($actor, [$perm->slug], "give \"{$perm->name}\"");

        $viaRole = $target->roles()->whereHas('permissions', fn ($q) => $q->where('permissions.id', $perm->id))->value('name');
        if ($viaRole) throw new AccessException("{$target->name} already has \"{$perm->name}\" through the {$viaRole} role.");
        if ($target->directPermissions()->where('permissions.id', $perm->id)->exists()) return;

        $reason = $reason !== null ? mb_substr(trim($reason), 0, 255) : null;
        $target->directPermissions()->attach($perm->id, ['granted_by' => $actor->id, 'reason' => $reason ?: null, 'created_at' => now()]);
        $this->audit->logTenant('user.permission_granted', 'user', $target->id, null,
            ['permission' => $perm->slug, 'reason' => $reason], "Gave {$target->name} the \"{$perm->name}\" permission");
    }

    /** Take away an individually added permission. */
    public function revoke(User $actor, User $target, int $permissionId): void
    {
        $this->authorizeManage($actor, $target);
        $perm = Permission::findOrFail($permissionId);
        if (!$target->directPermissions()->where('permissions.id', $perm->id)->exists()) return;
        $this->requireHeld($actor, [$perm->slug], "remove \"{$perm->name}\"");

        $this->guarded($actor, $target, fn () => $target->directPermissions()->detach($perm->id));
        $this->audit->logTenant('user.permission_revoked', 'user', $target->id, ['permission' => $perm->slug], null,
            "Removed the \"{$perm->name}\" permission from {$target->name}");
    }

    public function setActive(User $actor, User $target, bool $active): void
    {
        $this->authorizeManage($actor, $target);
        if ((bool) $target->is_active === $active) return;
        if (!$active && $actor->id === $target->id) throw new AccessException('You cannot deactivate your own account.');
        $this->guarded($actor, $target, fn () => $target->forceFill(['is_active' => $active])->save());
        $this->audit->logTenant($active ? 'user.activated' : 'user.deactivated', 'user', $target->id, null, null,
            ($active ? 'Activated ' : 'Deactivated ') . $target->name);
    }

    // ── Who has what ─────────────────────────────────────────────────

    /** Active users holding a permission, with how they got it. */
    public function holders(string $slug)
    {
        $perm = Permission::where('slug', $slug)->first();
        if (!$perm) return collect();
        $viaRoles = User::where('is_active', true)->whereHas('roles.permissions', fn ($q) => $q->where('permissions.id', $perm->id))
            ->with(['roles' => fn ($q) => $q->whereHas('permissions', fn ($p) => $p->where('permissions.id', $perm->id))])->get();
        $direct = User::where('is_active', true)->whereHas('directPermissions', fn ($q) => $q->where('permissions.id', $perm->id))->get();

        $out = [];
        foreach ($viaRoles as $u) $out[$u->id] = ['user' => $u, 'via' => $u->roles->pluck('name')->all()];
        foreach ($direct as $u) {
            $out[$u->id] ??= ['user' => $u, 'via' => []];
            $out[$u->id]['via'][] = 'Added individually';
        }
        return collect($out)->sortBy(fn ($r) => $r['user']->name)->values();
    }

    // ── Internals ────────────────────────────────────────────────────

    /** Apply a change, then make sure nobody got locked out; undo it if they did. */
    private function guarded(User $actor, User $target, callable $change): void
    {
        DB::connection('tenant')->transaction(function () use ($actor, $target, $change) {
            $change();
            if ($actor->id === $target->id && !$this->fresh($target)->hasPermission(self::MANAGE)) {
                throw new AccessException('You cannot remove your own ability to manage users.');
            }
            $managers = User::where('is_active', true)->get()->filter(fn (User $u) => $u->hasPermission(self::MANAGE));
            if ($managers->isEmpty()) {
                throw new AccessException('This would leave nobody able to manage users. Give another active user that access first.');
            }
        });
    }

    private function fresh(User $u): User
    {
        return User::with(['roles.permissions', 'directPermissions'])->findOrFail($u->id);
    }
}
