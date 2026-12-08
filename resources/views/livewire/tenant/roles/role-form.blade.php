<div class="flex flex-col h-full min-h-0 bg-slate-100">
  <div class="page-topbar">
    <div>
      <h1 class="text-lg font-bold">{{ $roleId ? $name : 'New role' }}</h1>
      <p class="text-xs mt-0.5 opacity-50">{{ $isSystem ? 'Standard role · read only' : ($roleId ? 'Custom role' : 'Choose what people with this role can do') }}</p>
    </div>
    <div class="flex items-center gap-3">
      @if($roleId)<a href="{{ route('tenant.roles.create', ['from' => $roleId]) }}" class="text-sm opacity-80 hover:opacity-100">Duplicate</a>@endif
      <a href="{{ route('tenant.roles.index') }}" class="text-sm opacity-80 hover:opacity-100">← All roles</a>
    </div>
  </div>
  <div class="flex-1 overflow-y-auto px-4 lg:px-6 py-5">
    <form wire:submit="save" class="grid gap-5 xl:grid-cols-3 max-w-7xl">
      <div class="xl:col-span-2 space-y-5">
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $error }}</div>@endif
        @if($isSystem)<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-800">Standard roles can't be edited. Use <strong>Duplicate</strong> to make a version you can change.</div>@endif
        <div class="bg-white rounded-xl border border-slate-200 p-5 grid sm:grid-cols-2 gap-4">
          <label class="block"><span class="block text-xs font-semibold text-slate-600">Name</span>
            <input wire:model="name" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" @disabled($isSystem)>
            @error('name')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
          <label class="block"><span class="block text-xs font-semibold text-slate-600">Description</span>
            <input wire:model="description" type="text" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" @disabled($isSystem)></label>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
          <p class="text-sm font-semibold text-slate-800">Permissions <span class="font-normal text-slate-400">({{ count($selectedPermissions) }})</span></p>
          <div class="grid md:grid-cols-2 gap-4">
            @foreach($permissionGroups as $module => $permissions)
              <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">{{ ucwords(str_replace('_', ' ', $module)) }}</p>
                @foreach($permissions as $p)
                  @php $mine = in_array($p->slug, $held, true); @endphp
                  <label class="flex items-start gap-2 py-0.5 text-sm {{ $isSystem || !$mine ? 'text-slate-500' : 'text-slate-700 cursor-pointer' }}" title="{{ $mine ? $p->slug : 'You do not hold this permission, so you cannot change it' }}">
                    <input wire:model="selectedPermissions" type="checkbox" value="{{ $p->id }}" class="mt-0.5 rounded border-slate-300" @disabled($isSystem || !$mine)>
                    {{ $p->name }}
                  </label>
                @endforeach
              </div>
            @endforeach
          </div>
        </div>
        @unless($isSystem)
          <div class="flex gap-3">
            <button type="submit" class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">{{ $roleId ? 'Save role' : 'Create role' }}</button>
            <a href="{{ route('tenant.roles.index') }}" class="rounded-lg px-4 py-2 text-sm text-slate-600 hover:text-slate-900">Cancel</a>
          </div>
        @endunless
      </div>
      <div class="space-y-5">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <p class="text-sm font-semibold text-slate-800 mb-2">People with this role</p>
          @forelse($members as $m)
            <a href="{{ route('tenant.users.edit', $m->id) }}" class="flex items-center justify-between py-1 text-sm hover:text-blue-700 {{ $m->is_active ? '' : 'opacity-50' }}">
              <span>{{ $m->name }}</span><span class="font-mono text-xs text-slate-400">{{ $m->username }}</span></a>
          @empty
            <p class="text-sm text-slate-400">{{ $roleId ? 'Nobody yet.' : 'Assign the role from a user page once it is created.' }}</p>
          @endforelse
        </div>
      </div>
    </form>
  </div>
</div>
