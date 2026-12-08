@php
  $in  = 'mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none';
  $lbl = 'block text-xs font-semibold text-slate-600';
  $card = 'bg-white rounded-xl border border-slate-200 p-5';
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
  <div class="page-topbar">
    <div>
      <h1 class="text-lg font-bold">{{ $target ? $target->name : 'New user' }}</h1>
      <p class="text-xs mt-0.5 opacity-50">{{ $target ? '@' . $target->username . ' · ' . ($target->is_active ? 'Active' : 'Inactive') : 'Create a login and choose what this person can do' }}</p>
    </div>
    <a href="{{ route('tenant.users.index') }}" class="text-sm opacity-80 hover:opacity-100">← All users</a>
  </div>

  <div class="flex-1 overflow-y-auto px-4 lg:px-6 py-5">
    @if(session('message'))<div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ session('message') }}</div>@endif
    @if($notice)<div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $notice }}</div>@endif
    @if($accessError)<div class="mb-4 rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $accessError }}</div>@endif
    @if($target && !$canEdit)
      <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-800">{{ $target->name }} has access you do not have, so you can view this account but not change it.</div>
    @endif

    <div class="grid gap-5 xl:grid-cols-5 max-w-7xl">

      {{-- ── Details ───────────────────────────────── --}}
      <form wire:submit="save" class="xl:col-span-2 space-y-5">
        <div class="{{ $card }} space-y-4">
          <p class="text-sm font-semibold text-slate-800">Details</p>
          <label class="block"><span class="{{ $lbl }}">Full name</span><input wire:model="name" type="text" class="{{ $in }}" @disabled(!$canEdit)>
            @error('name')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block"><span class="{{ $lbl }}">Username</span><input wire:model="username" type="text" class="{{ $in }} font-mono" @disabled(!$canEdit)>
              @error('username')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
            <label class="block"><span class="{{ $lbl }}">Email (optional)</span><input wire:model="email" type="email" class="{{ $in }}" @disabled(!$canEdit)>
              @error('email')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block"><span class="{{ $lbl }}">{{ $target ? 'New password' : 'Password' }}</span>
              <input wire:model="password" type="password" autocomplete="new-password" class="{{ $in }}" placeholder="{{ $target ? 'Leave blank to keep' : 'At least 8 characters' }}" @disabled(!$canEdit)>
              @error('password')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
            <label class="block"><span class="{{ $lbl }}">Home branch</span>
              <select wire:model="branchId" class="{{ $in }} bg-white" @disabled(!$canEdit)><option value="">None</option>@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
          </div>
          @if($target)
            <label class="flex items-center gap-2 text-sm text-slate-700"><input wire:model="isActive" type="checkbox" class="rounded border-slate-300" @disabled(!$canEdit)> Account active <span class="text-xs text-slate-400">(inactive users cannot sign in)</span></label>
          @endif
        </div>

        @unless($target)
          <div class="{{ $card }} space-y-3">
            <div>
              <p class="text-sm font-semibold text-slate-800">Roles</p>
              <p class="text-xs text-slate-500">Pick one or more. You can add individual permissions after the user is created.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-2">
              @foreach($roles as $role)
                <label class="flex items-start gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm {{ $role->grantable ? 'cursor-pointer hover:bg-slate-50' : 'opacity-50' }}" title="{{ $role->description }}">
                  <input wire:model="selectedRoles" type="checkbox" value="{{ $role->id }}" class="mt-0.5 rounded border-slate-300" @disabled(!$role->grantable)>
                  <span><span class="font-medium text-slate-800">{{ $role->name }}</span><span class="block text-xs text-slate-400">{{ $role->permissions_count }} permissions{{ $role->grantable ? '' : ' · beyond your access' }}</span></span>
                </label>
              @endforeach
            </div>
            @error('selectedRoles')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
          </div>
        @endunless

        @if($canEdit)
          <div class="flex gap-3">
            <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">{{ $target ? 'Save details' : 'Create user' }}</button>
            <a href="{{ route('tenant.users.index') }}" class="rounded-lg px-4 py-2 text-sm text-slate-600 hover:text-slate-900">Cancel</a>
          </div>
        @endif
      </form>

      {{-- ── Access ────────────────────────────────── --}}
      @if($target)
      <div class="xl:col-span-3 space-y-5">

        {{-- Roles --}}
        <div class="{{ $card }} space-y-3">
          <div>
            <p class="text-sm font-semibold text-slate-800">Roles</p>
            <p class="text-xs text-slate-500">The standard access groups this person belongs to.</p>
          </div>
          <div class="flex flex-wrap gap-2">
            @foreach($target->roles->sortBy('name') as $r)
              <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 border border-blue-200 pl-3 pr-1.5 py-1 text-sm text-blue-800" title="{{ $r->description }}">
                {{ $r->name }} <span class="text-xs text-blue-500">{{ $r->permissions->count() }}</span>
                @if($canEdit && $target->roles->count() > 1)
                  <button type="button" wire:click="removeRole({{ $r->id }})" wire:confirm="Remove the {{ $r->name }} role from {{ $target->name }}?"
                          class="ml-0.5 w-5 h-5 rounded-full text-blue-500 hover:bg-blue-200 hover:text-blue-900" title="Remove role">✕</button>
                @endif
              </span>
            @endforeach
          </div>
          @if($canEdit)
            @php $available = $roles->whereNotIn('id', $target->roles->pluck('id')); @endphp
            <div class="flex flex-wrap items-center gap-2 pt-1">
              <select wire:model="addRoleId" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                <option value="">Add a role…</option>
                @foreach($available as $r)<option value="{{ $r->id }}" @disabled(!$r->grantable)>{{ $r->name }}{{ $r->grantable ? '' : ' (beyond your access)' }}</option>@endforeach
              </select>
              <button type="button" wire:click="addRole" class="rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-sm font-semibold text-blue-700 hover:bg-blue-50">+ Add role</button>
            </div>
          @endif
        </div>

        {{-- Individual permissions --}}
        <div class="{{ $card }} space-y-3">
          <div>
            <p class="text-sm font-semibold text-slate-800">Additional permissions</p>
            <p class="text-xs text-slate-500">Extra access for this person only, on top of their roles. For example, let one nurse approve purchase orders without making them a manager.</p>
          </div>
          @if($direct->isEmpty())
            <p class="text-sm text-slate-400">None. This person has exactly what their roles give.</p>
          @else
            <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200">
              @foreach($direct->sortBy('name') as $p)
                <li class="flex items-start justify-between gap-3 px-3 py-2">
                  <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-800">{{ $p->name }} <span class="text-xs font-normal text-slate-400">{{ $moduleLabel($p->module) }}</span></p>
                    <p class="text-xs text-slate-500">Added by {{ $grantors[$p->pivot->granted_by] ?? 'unknown' }} · {{ \Carbon\Carbon::parse($p->pivot->created_at)->format('d M Y') }}@if($p->pivot->reason) · “{{ $p->pivot->reason }}”@endif</p>
                  </div>
                  @if($canEdit)
                    <button type="button" wire:click="revokePermission({{ $p->id }})" wire:confirm="Remove “{{ $p->name }}” from {{ $target->name }}?" class="text-xs text-red-500 hover:text-red-700 flex-shrink-0">Remove</button>
                  @endif
                </li>
              @endforeach
            </ul>
          @endif

          @if($canEdit)
            <div x-data="{ open: false }" class="pt-1">
              <button type="button" @click="open = !open" class="rounded-lg border border-blue-200 bg-white px-3 py-1.5 text-sm font-semibold text-blue-700 hover:bg-blue-50">+ Add permission</button>
              <div x-show="open" x-cloak class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 space-y-3">
                <input wire:model.live.debounce.250ms="permissionSearch" type="search" placeholder="Search permissions, e.g. approve, inventory, reports" class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                <div class="max-h-64 overflow-y-auto rounded-lg border border-slate-200 bg-white">
                  @forelse($addable as $module => $perms)
                    <p class="sticky top-0 bg-slate-100 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ $moduleLabel($module) }}</p>
                    @foreach($perms as $p)
                      <label class="flex items-start gap-2 px-3 py-1.5 text-sm cursor-pointer hover:bg-blue-50 {{ (string) $addPermissionId === (string) $p->id ? 'bg-blue-50' : '' }}">
                        <input type="radio" wire:model.live="addPermissionId" value="{{ $p->id }}" class="mt-1">
                        <span><span class="text-slate-800">{{ $p->name }}</span>@if($p->description)<span class="block text-xs text-slate-400">{{ $p->description }}</span>@endif</span>
                      </label>
                    @endforeach
                  @empty
                    <p class="px-3 py-4 text-sm text-slate-400">{{ $permissionSearch ? 'No matching permissions.' : 'This person already has every permission you can give.' }}</p>
                  @endforelse
                </div>
                <div class="flex flex-wrap items-center gap-2">
                  <input wire:model="grantReason" type="text" maxlength="255" placeholder="Reason (optional), e.g. covers purchasing while the manager is on leave" class="flex-1 min-w-[16rem] rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                  <button type="button" wire:click="grantPermission" @disabled(!$addPermissionId) class="rounded-lg bg-blue-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-blue-500 disabled:opacity-50">Add</button>
                </div>
                <p class="text-xs text-slate-400">Only permissions this person does not already have, and that you hold yourself, are listed.</p>
              </div>
            </div>
          @endif
        </div>

        {{-- Effective access --}}
        <div class="{{ $card }} space-y-3">
          <div class="flex items-baseline justify-between gap-2">
            <p class="text-sm font-semibold text-slate-800">Everything {{ $target->name }} can do</p>
            <span class="text-xs text-slate-500">{{ $totalEffective }} permissions</span>
          </div>
          <div class="divide-y divide-slate-100 rounded-lg border border-slate-200">
            @foreach($effective as $module => $perms)
              <details class="group">
                <summary class="flex cursor-pointer items-center justify-between px-3 py-2 text-sm hover:bg-slate-50">
                  <span class="font-medium text-slate-700">{{ $moduleLabel($module) }}</span>
                  <span class="text-xs text-slate-400">{{ $perms->count() }} <span class="group-open:hidden">▸</span><span class="hidden group-open:inline">▾</span></span>
                </summary>
                <ul class="px-3 pb-2 space-y-1">
                  @foreach($perms as $p)
                    <li class="flex flex-wrap items-center justify-between gap-2 text-sm">
                      <span class="text-slate-700">{{ $p->name }}</span>
                      <span class="flex flex-wrap gap-1">
                        @foreach($viaRole[$p->id] ?? [] as $rn)<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600">{{ $rn }}</span>@endforeach
                        @if($direct->has($p->id))<span class="rounded bg-violet-50 px-1.5 py-0.5 text-[11px] text-violet-700">Added individually</span>@endif
                      </span>
                    </li>
                  @endforeach
                </ul>
              </details>
            @endforeach
          </div>
        </div>
      </div>
      @endif
    </div>
  </div>
</div>
