<?php

namespace App\Livewire\Tenant\Inventory\Concerns;

use App\Inventory\InventoryException;
use App\Models\Tenant\InventoryLocation;
use App\Models\Tenant\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

trait InventoryContext
{
    public string $flash = '';
    public string $flashError = '';

    protected function user(): User
    {
        $u = Auth::guard('tenant')->user();
        abort_unless($u?->hasPermission('inventory.view'), 403);
        return $u;
    }

    protected function can(string $perm): bool
    {
        return (bool) Auth::guard('tenant')->user()?->hasPermission($perm);
    }

    /** Active locations in the selected branch (or all), with branch names. */
    protected function locations(int $branchId = 0): Collection
    {
        return InventoryLocation::on('tenant')->with('branch:id,name')->where('is_active', true)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('branch_id')->orderBy('sort_order')->orderBy('name')->get();
    }

    protected function location(int $id): InventoryLocation
    {
        return InventoryLocation::on('tenant')->with('branch:id,name')->where('is_active', true)->findOrFail($id);
    }

    /** Run an inventory action, turning rule errors into a message for the screen. */
    protected function attempt(callable $fn, string $ok): bool
    {
        $this->reset('flash', 'flashError');
        try {
            $fn();
            $this->flash = $ok;
            $this->dispatch('inventory-changed');
            return true;
        } catch (InventoryException $e) {
            $this->flashError = $e->getMessage();
            return false;
        }
    }
}
