@php
    $status = function ($r) {
        if ($r->status === 'amended') return ['Amended', 'bg-slate-200 text-slate-600'];
        if ($r->isSigned()) return ['Signed', 'bg-emerald-100 text-emerald-700'];
        return ['Draft', 'bg-amber-100 text-amber-700'];
    };
    $formTitles = collect($module->forms())->pluck('title', 'key');
    $consult = $mode === 'consult';
@endphp
<div class="{{ $consult ? 'space-y-3' : 'p-5 space-y-5' }}">

    @unless($consult)
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-800">{{ $module->name() }}</h3>
                <p class="text-xs text-slate-500 mt-0.5 max-w-3xl">{{ $module->description() }}</p>
            </div>
            @unless($canRecord)
                <span class="text-xs text-slate-400">Read-only — module not enabled on your staff profile</span>
            @endunless
        </div>
    @endunless

    @if($flash)<div class="rounded-md bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs text-emerald-800">{{ $flash }}</div>@endif
    @if($error)<div class="rounded-md bg-red-50 border border-red-200 px-3 py-2 text-xs text-red-800">{{ $error }}</div>@endif

    {{-- New record --}}
    @if($canRecord && !$form)
        <div>
            <p class="text-xs font-medium text-slate-500 mb-1.5">New record</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach($module->forms() as $f)
                    <button type="button" wire:click="startForm('{{ $f['key'] }}')"
                        class="rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 hover:bg-blue-100">
                        + {{ $f['title'] }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Form editor --}}
    @if($form)
        <div class="rounded-xl border border-blue-200 bg-white shadow-sm">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                <div>
                    <h4 class="text-sm font-semibold text-slate-800">
                        {{ $amending ? 'Amend: ' : ($editingId ? 'Edit draft: ' : '') }}{{ $form['title'] }}
                    </h4>
                    @if(!empty($form['description']))<p class="text-xs text-slate-500">{{ $form['description'] }}</p>@endif
                </div>
                <button type="button" wire:click="cancelForm" class="text-xs text-slate-500 hover:text-slate-700">Cancel</button>
            </div>
            <div class="p-4">
                @include('livewire.tenant.specialty.partials.fields', ['fields' => $form['fields'], 'path' => 'data', 'values' => $data, 'liveKeys' => $liveKeys])

                @if($amending)
                    <div class="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3">
                        <label class="block text-xs font-semibold text-amber-800 mb-1">Reason for amendment <span class="text-red-500">*</span></label>
                        <textarea wire:model="amendReason" rows="2" class="w-full rounded-md border border-amber-300 px-2.5 py-1.5 text-sm"></textarea>
                        @error('amendReason')<p class="mt-0.5 text-xs text-red-600">{{ $message }}</p>@enderror
                        <p class="text-xs text-amber-700 mt-1">The signed original stays unchanged and is marked as amended. This correction is signed by you and audited.</p>
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 px-4 py-3 border-t border-slate-100 bg-slate-50 rounded-b-xl">
                @if($amending)
                    <button type="button" wire:click="save(true)" wire:loading.attr="disabled" class="rounded-md bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700">Sign amendment</button>
                @else
                    <button type="button" wire:click="save(false)" wire:loading.attr="disabled" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Save draft</button>
                    <button type="button" wire:click="save(true)" wire:loading.attr="disabled" class="rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">Save &amp; sign</button>
                @endif
            </div>
        </div>
    @endif

    {{-- Record viewer --}}
    @if($viewing && !$form)
        <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="p-4">
                @include('livewire.tenant.specialty.partials.record-view', ['record' => $viewing, 'module' => $module])
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 px-4 py-3 border-t border-slate-100 bg-slate-50 rounded-b-xl">
                @if($viewing->isEditable() && $viewing->recorded_by === $userId)
                    <button type="button" wire:click="discard({{ $viewing->id }})" wire:confirm="Discard this unsigned draft?" class="rounded-md px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">Discard draft</button>
                    <button type="button" wire:click="editDraft({{ $viewing->id }})" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">Edit draft</button>
                @endif
                @if($viewing->isEditable() && $viewing->attending_doctor_id === $userId && $canRecord)
                    <button type="button" wire:click="sign({{ $viewing->id }})" wire:confirm="Sign this record? Signed records cannot be edited, only amended." class="rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">Sign</button>
                @endif
                @if($viewing->isSigned() && !$viewing->superseded_by_id && $canRecord)
                    <button type="button" wire:click="startAmend({{ $viewing->id }})" class="rounded-md border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50">Amend</button>
                @endif
                <button type="button" wire:click="closeView" class="rounded-md px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100">Close</button>
            </div>
        </div>
    @endif

    {{-- This visit (consultation) --}}
    @if($consult)
        <div>
            <p class="text-xs font-medium text-slate-500 mb-1">Recorded this visit</p>
            @forelse($encounterRecords as $r)
                @php [$st, $stc] = $status($r); @endphp
                <button type="button" wire:click="view({{ $r->id }})" class="w-full text-left flex items-center justify-between gap-2 rounded-md px-2 py-1.5 hover:bg-slate-50">
                    <span class="text-xs text-slate-700"><span class="font-medium">{{ $formTitles[$r->form_key] ?? $r->form_key }}</span> — {{ \Illuminate\Support\Str::limit($r->summary, 90) }}</span>
                    <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $stc }}">{{ $st }}</span>
                </button>
            @empty
                <p class="text-xs text-slate-400 px-2">Nothing recorded yet.</p>
            @endforelse
        </div>
        @if(count($module->charts()))
            <button type="button" wire:click="$toggle('showCharts')" class="text-xs font-medium text-blue-600 hover:text-blue-800">
                {{ $showCharts ? 'Hide charts' : 'Show charts' }}
            </button>
        @endif
    @endif

    {{-- Charts --}}
    @if($showCharts)
        @if(count($charts))
            <div class="grid grid-cols-1 {{ $consult ? '' : 'xl:grid-cols-2' }} gap-4" wire:key="sp-charts-{{ md5(json_encode($charts)) }}">
                @foreach($charts as $c)
                    <div class="rounded-lg border border-slate-200 bg-white p-3">
                        <div style="position:relative;height:260px">
                            <canvas x-data x-init="$nextTick(() => window.SpecialtyCharts && SpecialtyCharts.render($el, @js($c)))"></canvas>
                        </div>
                        @if($c['note'])<p class="mt-1.5 text-[11px] text-slate-400">{{ $c['note'] }}</p>@endif
                    </div>
                @endforeach
            </div>
        @elseif(count($module->charts()))
            <p class="text-xs text-slate-400">Charts appear once records with chartable measurements are saved.</p>
        @endif
    @endif

    {{-- History --}}
    <div>
        <p class="text-xs font-medium text-slate-500 mb-1.5">{{ $consult ? 'History' : 'Records' }}</p>
        @php $list = ($consult && !$showAll) ? $records->take(5) : $records; @endphp
        @if($records->isEmpty())
            <p class="text-xs text-slate-400">No {{ strtolower($module->name()) }} records for this patient yet.</p>
        @elseif($consult)
            <div class="divide-y divide-slate-100 rounded-md border border-slate-200">
                @foreach($list as $r)
                    @php [$st, $stc] = $status($r); @endphp
                    <button type="button" wire:click="view({{ $r->id }})" class="w-full text-left px-2.5 py-2 hover:bg-slate-50">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium text-slate-700">{{ $formTitles[$r->form_key] ?? $r->form_key }}</span>
                            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $stc }}">{{ $st }}</span>
                        </div>
                        <p class="text-[11px] text-slate-500">{{ $r->recorded_at->format('d M Y') }} · {{ $r->attendingDoctor?->name }}</p>
                        <p class="text-[11px] text-slate-600">{{ \Illuminate\Support\Str::limit($r->summary, 120) }}</p>
                    </button>
                @endforeach
            </div>
            @if($records->count() > 5)
                <button type="button" wire:click="$toggle('showAll')" class="mt-1 text-xs font-medium text-blue-600">{{ $showAll ? 'Show fewer' : 'Show all ' . $records->count() }}</button>
            @endif
        @else
            <div class="rounded-lg border border-slate-200 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-slate-500">Date</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-slate-500">Record</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-slate-500">Summary</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-slate-500">Attending doctor</th>
                            <th class="px-3 py-2 text-left text-xs font-medium text-slate-500">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($list as $r)
                            @php [$st, $stc] = $status($r); @endphp
                            <tr wire:click="view({{ $r->id }})" class="cursor-pointer hover:bg-slate-50 {{ $viewingId === $r->id ? 'bg-blue-50' : '' }}">
                                <td class="px-3 py-2 text-xs text-slate-600 whitespace-nowrap">{{ $r->recorded_at->format('d M Y') }}</td>
                                <td class="px-3 py-2 text-xs font-medium text-slate-800">{{ $formTitles[$r->form_key] ?? $r->form_key }}</td>
                                <td class="px-3 py-2 text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($r->summary, 160) }}</td>
                                <td class="px-3 py-2 text-xs text-slate-700 whitespace-nowrap">{{ $r->attendingDoctor?->name }}</td>
                                <td class="px-3 py-2"><span class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $stc }}">{{ $st }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
