<div class="flex flex-col h-full overflow-hidden">

    {{-- Top bar --}}
    <div class="page-topbar flex-shrink-0">
        <div>
            <h1 class="topbar-title">Specialties</h1>
            <p class="topbar-sub">Manage the specialty list used on doctor profiles</p>
        </div>
    </div>

    <div class="flex-1 overflow-y-auto p-6">
        <div class="max-w-2xl space-y-5">

            @if(session('success'))
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-700 flex items-center gap-2">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ session('success') }}
            </div>
            @endif

            {{-- Add new --}}
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="bg-slate-800 px-5 py-3">
                    <h3 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Add Specialty</h3>
                </div>
                <div class="p-5">
                    <form wire:submit="addSpecialty" class="flex gap-3">
                        <div class="flex-1">
                            <input wire:model="newName" type="text" placeholder="e.g. Sports Medicine"
                                class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 {{ $errors->has('newName') ? 'border-red-400 ring-1 ring-red-300' : '' }}">
                            @error('newName')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 shadow-sm transition-colors whitespace-nowrap">
                            Add
                        </button>
                    </form>
                </div>
            </div>

            {{-- List --}}
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="bg-slate-800 px-5 py-3 flex items-center justify-between">
                    <h3 class="text-xs font-semibold text-slate-300 uppercase tracking-wider">All Specialties</h3>
                    <span class="text-xs text-slate-500">{{ $specialties->count() }} total</span>
                </div>

                @if($specialties->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-400 text-center">No specialties yet.</p>
                @else
                <ul class="divide-y divide-slate-100">
                    @foreach($specialties as $s)
                    <li class="px-5 py-3 flex items-center gap-3 {{ $s->is_active ? '' : 'opacity-50' }}">

                        @if($editingId === $s->id)
                        {{-- Inline edit --}}
                        <div class="flex-1 flex gap-2">
                            <input wire:model="editingName" type="text"
                                class="flex-1 rounded-lg border border-blue-400 bg-white px-3 py-1.5 text-sm text-slate-900 focus:outline-none focus:ring-1 focus:ring-blue-500 {{ $errors->has('editingName') ? 'border-red-400' : '' }}">
                            @error('editingName')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <button wire:click="saveEdit"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 transition-colors">
                            Save
                        </button>
                        <button wire:click="cancelEdit"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50 transition-colors">
                            Cancel
                        </button>

                        @else
                        <span class="flex-1 text-sm text-slate-800">{{ $s->name }}</span>

                        @if(!$s->is_active)
                        <span class="text-xs text-slate-400 italic">inactive</span>
                        @endif

                        <button wire:click="startEdit({{ $s->id }})"
                            class="text-xs text-slate-400 hover:text-blue-600 transition-colors px-1">
                            Edit
                        </button>
                        <button wire:click="toggleActive({{ $s->id }})"
                            class="text-xs {{ $s->is_active ? 'text-slate-400 hover:text-amber-600' : 'text-slate-400 hover:text-emerald-600' }} transition-colors px-1">
                            {{ $s->is_active ? 'Disable' : 'Enable' }}
                        </button>
                        <button wire:click="delete({{ $s->id }})"
                            wire:confirm="Remove '{{ $s->name }}'? This cannot be undone."
                            class="text-xs text-slate-400 hover:text-red-600 transition-colors px-1">
                            Delete
                        </button>
                        @endif

                    </li>
                    @endforeach
                </ul>
                @endif
            </div>

        </div>
    </div>
</div>
