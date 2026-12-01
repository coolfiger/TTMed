@php $typeLabel = ['encounter' => 'Visit', 'immunization' => 'Immunisation', 'observation' => 'Result']; @endphp
<div class="space-y-4">
    <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 text-xs text-sky-900">
        Read-only information received from other EMR/EHR systems. It is kept separate from this centre's own consultation records.
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-4">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Linked external records</p>
        @forelse($links as $l)
            <p class="text-sm text-slate-700">{{ $sources[$l->source_id]->name ?? 'Removed source' }} <span class="text-xs text-slate-400">({{ strtoupper($sources[$l->source_id]->kind ?? '') }})</span> · ID {{ $l->external_id }} · {{ ['auto' => 'matched automatically', 'manual' => 'linked by staff', 'created' => 'patient created from import'][$l->method] ?? $l->method }} {{ $l->created_at->format('d M Y') }}</p>
        @empty
            <p class="text-sm text-slate-500">No linked systems.</p>
        @endforelse
    </div>

    @if($merged || $vitals)
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Merged into this file</p>
            <ul class="text-sm text-slate-700 space-y-0.5">
                @foreach($merged as $m)<li>{{ $m['type'] }}: <b>{{ $m['name'] }}</b> <span class="text-xs text-slate-400">from {{ $m['source'] }}, {{ \Carbon\Carbon::parse($m['at'])->format('d M Y') }}</span></li>@endforeach
                @if($vitals)<li>{{ $vitals }} vital sign {{ \Illuminate\Support\Str::plural('reading', $vitals) }} (shown with the patient's vitals history)</li>@endif
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">External history</p>
            <select wire:model.live="filter" class="text-xs border border-slate-300 rounded-md px-2 py-1 bg-white">
                <option value="all">All</option><option value="encounter">Visits</option><option value="observation">Results</option><option value="immunization">Immunisations</option>
            </select>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse($history as $h)
                <div class="px-4 py-2.5 flex gap-4">
                    <div class="w-24 shrink-0 text-xs text-slate-500">{{ $h->occurred_at?->format('d M Y') ?? '—' }}</div>
                    <div class="min-w-0">
                        <p class="text-sm text-slate-800"><span class="text-[11px] font-semibold uppercase text-slate-400 mr-1">{{ $typeLabel[$h->resource_type] ?? $h->resource_type }}</span> {{ $h->title }}</p>
                        @if($h->detail)<p class="text-xs text-slate-600 mt-0.5">{{ $h->detail }}</p>@endif
                        <p class="text-[11px] text-slate-400 mt-0.5">{{ collect([$h->performer, $h->facility, $sources[$h->source_id]->name ?? null])->filter()->unique()->implode(' · ') }}</p>
                    </div>
                </div>
            @empty
                <p class="px-4 py-6 text-sm text-slate-500 text-center">No external history.</p>
            @endforelse
        </div>
    </div>
</div>
