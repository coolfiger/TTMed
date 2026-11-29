@php
    $context = $mode === 'context';
    $badge = function ($r) {
        if ($r->status === 'amended') return ['Amended', 'bg-slate-200 text-slate-600'];
        if ($r->isSigned()) return ['Signed', 'bg-emerald-100 text-emerald-700'];
        return ['Draft', 'bg-amber-100 text-amber-700'];
    };
@endphp
<div class="{{ $context ? '' : 'p-5 space-y-4' }}">
    @unless($context)
        <div>
            <h3 class="text-sm font-semibold text-slate-800">Specialty records</h3>
            <p class="text-xs text-slate-500 mt-0.5">Structured records from all specialty modules, with the attending doctor for each entry.</p>
        </div>
    @endunless

    @forelse($sections as $s)
        @php
            $m = $s['module']; $recs = $s['records'];
            $open = $expanded[$m->key()] ?? false;
            $shown = ($context && !$open) ? $recs->take(3) : $recs;
            $titles = collect($m->forms())->pluck('title', 'key');
        @endphp
        <div class="{{ $context ? 'border-b border-slate-100' : 'rounded-lg border border-slate-200' }}" wire:key="sh-{{ $m->key() }}">
            <div class="{{ $context ? 'px-4 py-2.5' : 'px-4 py-2.5 bg-slate-50 rounded-t-lg border-b border-slate-200' }} flex items-center justify-between">
                <span class="text-xs font-semibold text-indigo-700 uppercase tracking-wide">{{ $m->name() }}</span>
                <span class="text-[11px] text-slate-400">{{ $recs->count() }} record{{ $recs->count() === 1 ? '' : 's' }}</span>
            </div>
            <div class="{{ $context ? 'px-4 pb-3' : '' }}">
                @forelse($shown as $r)
                    @php [$st, $stc] = $badge($r); @endphp
                    <button type="button" wire:click="view({{ $r->id }})"
                        class="w-full text-left {{ $context ? 'py-1.5' : 'px-4 py-2.5 border-b border-slate-100 last:border-0' }} hover:bg-slate-50 rounded">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium text-slate-800">{{ $titles[$r->form_key] ?? $r->form_key }}</span>
                            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $stc }}">{{ $st }}</span>
                        </div>
                        <p class="text-[11px] text-slate-500">{{ $r->recorded_at->format('d M Y') }} · Attending: {{ $r->attendingDoctor?->name ?? 'Unknown' }}</p>
                        @if($r->summary)<p class="text-[11px] text-slate-600">{{ \Illuminate\Support\Str::limit($r->summary, $context ? 110 : 220) }}</p>@endif
                    </button>
                @empty
                    <p class="text-[11px] text-slate-400 {{ $context ? '' : 'px-4 py-3' }}">No records yet.</p>
                @endforelse
                @if($context && $recs->count() > 3)
                    <button type="button" wire:click="toggle('{{ $m->key() }}')" class="text-[11px] font-medium text-blue-600">{{ $open ? 'Show fewer' : 'Show all ' . $recs->count() }}</button>
                @endif
            </div>
        </div>
    @empty
        @unless($context)
            <p class="text-sm text-slate-500">No specialty records for this patient.</p>
        @endunless
    @endforelse

    @if($viewing && $viewingModule)
        <div class="fixed inset-0 z-[70] flex items-center justify-center p-4" wire:key="sh-viewer-{{ $viewing->id }}" x-data @keydown.escape.window="$wire.closeView()">
            <div class="absolute inset-0 bg-black/50" wire:click="closeView"></div>
            <div class="relative z-10 w-full max-w-3xl max-h-[88vh] overflow-y-auto rounded-2xl bg-white shadow-2xl">
                <div class="p-5">
                    @include('livewire.tenant.specialty.partials.record-view', ['record' => $viewing, 'module' => $viewingModule])
                </div>
                <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-3">
                    @if($viewing->superseded_by_id)
                        <button type="button" wire:click="view({{ $viewing->superseded_by_id }})" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">View current version</button>
                    @endif
                    @if($viewing->amends_record_id)
                        <button type="button" wire:click="view({{ $viewing->amends_record_id }})" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">View original</button>
                    @endif
                    <button type="button" wire:click="closeView" class="rounded-md bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white">Close</button>
                </div>
            </div>
        </div>
    @endif
</div>
