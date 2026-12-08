<?php

namespace App\Livewire\Tenant\Roles;

use App\Models\Tenant\Role;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app-workspace')]
class RoleList extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::guard('tenant')->user()?->hasPermission('roles.manage'), 403);
    }

    public function render(): \Illuminate\View\View
    {
        return view('livewire.tenant.roles.role-list', [
            'roles' => Role::withCount(['permissions', 'users as members' => fn ($q) => $q->where('is_active', true)])
                ->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }
}
