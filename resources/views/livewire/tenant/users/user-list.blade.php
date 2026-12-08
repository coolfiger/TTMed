@php $sel = 'rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm'; @endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
  <div class="page-topbar">
    <div>
      <h1 class="text-lg font-bold">Users</h1>
      <p class="text-xs mt-0.5 opacity-50">Logins for this centre, their roles and any extra permissions</p>
    </div>
    <div class="flex items-center gap-3">
      @if(auth('tenant')->user()?->hasPermission('roles.manage'))<a href="{{ route('tenant.roles.index') }}" class="text-sm opacity-80 hover:opacity-100">Roles & permissions →</a>@endif
      <a href="{{ route('tenant.users.create') }}" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">New user</a>
    </div>
  </div>

  <div class="flex-1 overflow-y-auto px-4 lg:px-6 py-5 space-y-4">
    <div class="flex flex-wrap items-end gap-3">
      <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Search</span>
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Name, username or email" class="{{ $sel }} w-64"></label>
      <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Role</span>
        <select wire:model.live="role" class="{{ $sel }}"><option value="">All roles</option>@foreach($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select></label>
      <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Who can…</span>
        <select wire:model.live="can" class="{{ $sel }} max-w-xs">
          <option value="">Any permission</option>
          @foreach($permissionGroups as $module => $perms)
            <optgroup label="{{ ucwords(str_replace('_', ' ', $module)) }}">
              @foreach($perms as $p)<option value="{{ $p->slug }}">{{ $p->name }}</option>@endforeach
            </optgroup>
          @endforeach
        </select></label>
      <label class="flex items-center gap-1.5 text-sm text-slate-600 pb-1.5"><input type="checkbox" wire:model.live="inactive" class="rounded"> Include inactive</label>
    </div>

    @if($perm)
      <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-2.5 text-sm text-blue-800">
        Showing {{ $users->total() }} {{ \Illuminate\Support\Str::plural('user', $users->total()) }} who can <strong>{{ strtolower($perm->name) }}</strong>, and how they got it.
      </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
          <th class="px-4 py-2.5">User</th><th class="px-4 py-2.5">Roles</th><th class="px-4 py-2.5">{{ $perm ? 'Has it through' : 'Extra permissions' }}</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5"></th>
        </tr></thead>
        <tbody class="divide-y divide-slate-100">
          @forelse($users as $u)
            <tr class="hover:bg-slate-50 {{ $u->is_active ? '' : 'opacity-60' }}">
              <td class="px-4 py-2.5"><a href="{{ route('tenant.users.edit', $u->id) }}" class="font-medium text-blue-700 hover:underline">{{ $u->name }}</a>
                <p class="text-xs font-mono text-slate-500">{{ $u->username }}</p></td>
              <td class="px-4 py-2.5"><div class="flex flex-wrap gap-1">
                @forelse($u->roles->sortBy('name') as $r)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $r->name }}</span>@empty<span class="text-xs text-slate-400">None</span>@endforelse
              </div></td>
              <td class="px-4 py-2.5 text-xs">
                @if($perm)
                  <div class="flex flex-wrap gap-1">@foreach($via[$u->id] ?? [] as $v)<span class="rounded px-1.5 py-0.5 {{ $v === 'Added individually' ? 'bg-violet-50 text-violet-700' : 'bg-blue-50 text-blue-700' }}">{{ $v }}</span>@endforeach</div>
                @elseif($u->directPermissions->count())
                  <span class="rounded bg-violet-50 px-1.5 py-0.5 text-violet-700">+{{ $u->directPermissions->count() }} individual</span>
                @else
                  <span class="text-slate-400">—</span>
                @endif
              </td>
              <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $u->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span></td>
              <td class="px-4 py-2.5 text-right"><a href="{{ route('tenant.users.edit', $u->id) }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800">Manage</a></td>
            </tr>
          @empty
            <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No users match.</td></tr>
          @endforelse
        </tbody>
      </table>
      <div class="px-4 py-2">{{ $users->links() }}</div>
    </div>
  </div>
</div>
