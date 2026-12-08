<?php

namespace App\Livewire\Tenant\Roles;

use App\Access\AccessService;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class RoleForm extends Component
{
    #[Locked] public ?int $roleId = null;
    #[Locked] public bool $isSystem = false;

    public string $name = '';
    public string $description = '';
    public array $selectedPermissions = [];
    public string $error = '';

    public function mount(?int $role = null): void
    {
        abort_unless($this->actor()?->hasPermission('roles.manage'), 403);
        $source = $role ? Role::with('permissions')->findOrFail($role)
            : (request()->integer('from') ? Role::with('permissions')->find(request()->integer('from')) : null);
        if ($role) {
            $this->roleId = $source->id;
            $this->isSystem = (bool) $source->is_system;
        }
        if ($source) {
            $this->name = $role ? $source->name : 'Copy of ' . $source->name;
            $this->description = (string) $source->description;
            $this->selectedPermissions = $source->permissions->pluck('id')->map(fn ($i) => (string) $i)->all();
        }
    }

    private function actor(): ?User
    {
        return Auth::guard('tenant')->user();
    }

    public function save()
    {
        $actor = $this->actor();
        abort_unless($actor?->hasPermission('roles.manage'), 403);
        $this->error = '';
        if ($this->isSystem) { $this->error = 'Standard roles cannot be changed. Duplicate it to make your own version.'; return null; }

        $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('tenant.roles', 'name')->ignore($this->roleId)],
            'description' => 'nullable|string|max:255',
            'selectedPermissions' => 'array',
            'selectedPermissions.*' => ['integer', Rule::exists('tenant.permissions', 'id')],
        ]);

        $role = $this->roleId ? Role::findOrFail($this->roleId) : null;
        $before = $role ? $role->permissions()->pluck('permissions.id')->all() : [];
        $after = array_map('intval', $this->selectedPermissions);
        $changed = array_merge(array_diff($after, $before), array_diff($before, $after));
        $slugs = Permission::whereIn('id', $changed)->pluck('slug');
        if ($missing = app(AccessService::class)->missing($actor, $slugs)) {
            $this->error = 'You can only add or remove permissions you hold yourself (' . Permission::whereIn('slug', $missing)->pluck('name')->take(3)->implode(', ') . ').';
            return null;
        }

        $data = ['name' => $this->name, 'description' => $this->description ?: null];
        if (!$role) {
            $slug = 'custom.' . Str::slug($this->name, '_');
            $base = $slug; $n = 2;
            while (Role::where('slug', $slug)->exists()) $slug = $base . '_' . $n++;
            $role = Role::create($data + ['slug' => $slug, 'is_system' => false]);
        } else {
            $role->update($data);
        }
        $role->permissions()->sync($after);

        app(AuditService::class)->logTenant($this->roleId ? 'role.updated' : 'role.created', 'role', $role->id,
            $this->roleId ? ['permissions' => Permission::whereIn('id', $before)->pluck('slug')->all()] : null,
            ['name' => $role->name, 'permissions' => Permission::whereIn('id', $after)->pluck('slug')->all()],
            ($this->roleId ? 'Updated' : 'Created') . " role {$role->name}");

        session()->flash('message', "Saved {$role->name}.");
        return $this->redirectRoute('tenant.roles.index', navigate: false);
    }

    public function render(): \Illuminate\View\View
    {
        $held = $this->actor()->getAllPermissions()->pluck('slug')->all();
        return view('livewire.tenant.roles.role-form', [
            'permissionGroups' => Permission::orderBy('module')->orderBy('name')->get()->groupBy('module'),
            'held' => $held,
            'members' => $this->roleId ? User::whereHas('roles', fn ($q) => $q->where('roles.id', $this->roleId))->orderBy('name')->get(['id', 'name', 'username', 'is_active']) : collect(),
        ]);
    }
}
