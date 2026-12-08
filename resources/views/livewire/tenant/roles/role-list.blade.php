<div class="flex flex-col h-full min-h-0 bg-slate-100">
  <div class="page-topbar">
    <div>
      <h1 class="text-lg font-bold">Roles & permissions</h1>
      <p class="text-xs mt-0.5 opacity-50">Standard access groups. Give people roles, and individual permissions, from their user page.</p>
    </div>
    <div class="flex items-center gap-3">
      <a href="{{ route('tenant.users.index') }}" class="text-sm opacity-80 hover:opacity-100">Users →</a>
      <a href="{{ route('tenant.roles.create') }}" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">New role</a>
    </div>
  </div>
  <div class="flex-1 overflow-y-auto px-4 lg:px-6 py-5">
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden max-w-5xl">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
          <th class="px-4 py-2.5">Role</th><th class="px-4 py-2.5 text-right">Permissions</th><th class="px-4 py-2.5 text-right">Active users</th><th class="px-4 py-2.5">Type</th><th class="px-4 py-2.5"></th></tr></thead>
        <tbody class="divide-y divide-slate-100">
          @foreach($roles as $role)
            <tr class="hover:bg-slate-50">
              <td class="px-4 py-2.5"><a href="{{ route('tenant.roles.edit', $role->id) }}" class="font-medium text-blue-700 hover:underline">{{ $role->name }}</a>
                @if($role->description)<p class="text-xs text-slate-500">{{ $role->description }}</p>@endif</td>
              <td class="px-4 py-2.5 text-right tabular-nums">{{ $role->permissions_count }}</td>
              <td class="px-4 py-2.5 text-right tabular-nums"><a href="{{ route('tenant.users.index', ['role' => $role->id]) }}" class="hover:underline">{{ $role->members }}</a></td>
              <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $role->is_system ? 'bg-blue-50 text-blue-700' : 'bg-violet-50 text-violet-700' }}">{{ $role->is_system ? 'Standard' : 'Custom' }}</span></td>
              <td class="px-4 py-2.5 text-right whitespace-nowrap text-xs">
                <a href="{{ route('tenant.roles.edit', $role->id) }}" class="font-semibold text-blue-600 hover:text-blue-800">{{ $role->is_system ? 'View' : 'Edit' }}</a>
                <a href="{{ route('tenant.roles.create', ['from' => $role->id]) }}" class="ml-3 text-slate-500 hover:text-slate-800">Duplicate</a>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <p class="mt-3 text-xs text-slate-500 max-w-5xl">Standard roles come with the system and can't be edited, so updates can keep them correct. To change one, duplicate it and give people the copy instead.</p>
  </div>
</div>
