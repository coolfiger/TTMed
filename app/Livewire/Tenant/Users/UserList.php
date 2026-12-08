<?php

namespace App\Livewire\Tenant\Users;

use App\Access\AccessService;
use App\Models\Tenant\Permission;
use App\Models\Tenant\Role;
use App\Models\Tenant\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app-workspace')]
class UserList extends Component
{
    use WithPagination;

    #[Url(as: 'q')] public string $search = '';
    #[Url] public string $role = '';
    #[Url(as: 'can')] public string $can = '';
    #[Url] public bool $inactive = false;

    public function mount(): void
    {
        abort_unless(app(AccessService::class)->canManageUsers(Auth::guard('tenant')->user()), 403);
    }

    public function updating(): void { $this->resetPage(); }

    public function render()
    {
        $term = trim($this->search);
        $perm = $this->can !== '' ? Permission::where('slug', $this->can)->first() : null;

        $users = User::query()
            ->with(['roles:id,name', 'directPermissions:id'])
            ->when(!$this->inactive, fn ($q) => $q->where('is_active', true))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('username', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->when($this->role !== '', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('roles.id', (int) $this->role)))
            ->when($perm, fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('roles.permissions', fn ($p) => $p->where('permissions.id', $perm->id))
                ->orWhereHas('directPermissions', fn ($p) => $p->where('permissions.id', $perm->id))))
            ->orderBy('name')
            ->paginate(25);

        // How each listed user got the filtered permission.
        $via = [];
        if ($perm) {
            foreach ($users as $u) {
                $u->loadMissing('roles.permissions:id');
                $via[$u->id] = $u->roles->filter(fn ($r) => $r->permissions->contains('id', $perm->id))->pluck('name')->all();
                if ($u->directPermissions->contains('id', $perm->id)) $via[$u->id][] = 'Added individually';
            }
        }

        return view('livewire.tenant.users.user-list', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(['id', 'name']),
            'permissionGroups' => Permission::orderBy('module')->orderBy('name')->get(['slug', 'name', 'module'])->groupBy('module'),
            'perm' => $perm,
            'via' => $via,
        ]);
    }
}
