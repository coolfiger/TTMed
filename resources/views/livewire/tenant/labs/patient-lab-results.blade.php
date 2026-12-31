@php
    $flagStyle = ['normal' => 'text-slate-500', 'low' => 'text-blue-700', 'high' => 'text-amber-700', 'abnormal' => 'text-amber-700', 'critical_low' => 'text-red-700 font-bold', 'critical_high' => 'text-red-700 font-bold'];
    $spark = function ($nums) {
        if ($nums->count() < 2) return '';
        $min = $nums->min(); $max = $nums->max(); $span = ($max - $min) ?: 1; $w = 120; $h = 30; $n = $nums->count();
        $pts = $nums->map(fn ($v, $i) => round($i * $w / ($n - 1), 1) . ',' . round($h - 3 - ($v - $min) / $span * ($h - 6), 1))->implode(' ');
        $last = explode(',', explode(' ', $pts)[$n - 1]);
        return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="w-32 h-8" aria-hidden="true"><polyline points="' . $pts . '" fill="none" stroke="#2563eb" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/><circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="3" fill="#2563eb"/></svg>';
    };
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Lab results: {{ $patient?->first_name }} {{ $patient?->last_name }}</h1>
            <p class="text-xs mt-0.5 opacity-50">{{ $patient?->patient_number }} · each test's latest result and trend</p>
        </div>
        <a href="{{ route('tenant.labs.index') }}" class="text-sm font-medium opacity-80 hover:opacity-100">Labs →</a>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5 max-w-6xl">
        <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            @if($tests->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">No results yet.</p>
            @else
            <table class="w-full text-sm" data-trends>
                <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-4 py-2 font-medium">Test</th><th class="px-4 py-2 font-medium">Latest</th><th class="px-4 py-2 font-medium">Date</th><th class="px-4 py-2 font-medium">Trend</th><th></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($tests as $t)
                    <tr wire:key="t-{{ $t['code'] }}" data-trend-row="{{ $t['code'] }}">
                        <td class="px-4 py-2 text-slate-900">{{ $t['name'] }}</td>
                        <td class="px-4 py-2"><span class="font-semibold {{ $flagStyle[$t['latest']->flag] ?? '' }}">{{ $t['latest']->value }} {{ $t['latest']->value_unit }}</span>
                            @if($t['latest']->flag !== 'normal')<span class="ml-1 text-xs {{ $flagStyle[$t['latest']->flag] ?? '' }}">{{ \App\Labs\LabResults::FLAGS[$t['latest']->flag] ?? '' }}</span>@endif
                            @if($t['latest']->reference_range)<span class="block text-[11px] text-slate-400">range {{ $t['latest']->reference_range }}</span>@endif</td>
                        <td class="px-4 py-2 text-slate-600 whitespace-nowrap">{{ $t['latest']->result_datetime?->format('d M Y') }}</td>
                        <td class="px-4 py-2">{!! $spark($t['numbers']) !!}</td>
                        <td class="px-4 py-2 text-right">@if($t['count'] > 1)<button type="button" wire:click="$set('openTest', '{{ $openTest === $t['code'] ? '' : $t['code'] }}')" class="text-xs text-blue-600 hover:underline">{{ $t['count'] }} results</button>@endif</td>
                    </tr>
                    @if($openTest === $t['code'])
                        <tr><td colspan="5" class="bg-slate-50 px-6 py-2">
                            <ul class="text-xs text-slate-700 space-y-0.5">@foreach($t['history']->reverse() as $h)<li>{{ $h->result_datetime?->format('d M Y') }}: <span class="font-semibold {{ $flagStyle[$h->flag] ?? '' }}">{{ $h->value }} {{ $h->value_unit }}</span></li>@endforeach</ul>
                        </td></tr>
                    @endif
                @endforeach
                </tbody>
            </table>
            @endif
        </section>
        @if($standing->isNotEmpty())
            <section class="bg-white rounded-xl border border-slate-200" data-standing>
                <h2 class="px-5 py-3 border-b border-slate-100 text-sm font-bold text-slate-900">Repeating tests</h2>
                @error('standing')<p class="px-5 pt-2 text-xs text-red-600">{{ $message }}</p>@enderror
                <ul class="divide-y divide-slate-100">
                    @foreach($standing as $s)
                        <li class="px-5 py-2 flex flex-wrap items-center justify-between gap-3 text-sm" wire:key="so-{{ $s->id }}">
                            <span>{{ $s->describe() }} <span class="text-xs text-slate-500">· next due {{ $s->next_due->format('j M Y') }}@if($s->remaining !== null) · {{ $s->remaining }} more @endif · set up by {{ $s->orderedBy?->name }}</span>
                                @if($s->status === 'paused')<span class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Paused</span>@endif</span>
                            @if($canOrder)
                                <span class="flex gap-3 text-xs">
                                    <button type="button" wire:click="setStanding({{ $s->id }}, '{{ $s->status === 'paused' ? 'active' : 'paused' }}')" class="text-blue-600 hover:underline">{{ $s->status === 'paused' ? 'Resume' : 'Pause' }}</button>
                                    <button type="button" wire:click="setStanding({{ $s->id }}, 'ended')" wire:confirm="Stop repeating these tests?" class="text-red-600 hover:underline">Stop</button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="bg-white rounded-xl border border-slate-200">
            <h2 class="px-5 py-3 border-b border-slate-100 text-sm font-bold text-slate-900">Orders</h2>
            <ul class="divide-y divide-slate-100">
                @forelse($orders as $o)
                    <li class="px-5 py-2 flex items-center justify-between gap-3 text-sm">
                        <span>{{ $o->ordered_at?->format('d M Y') }} · {{ $o->items->pluck('test_name')->implode(', ') }}</span>
                        <a href="{{ route('tenant.labs.order', $o->id) }}" class="shrink-0 text-blue-600 hover:underline">{{ \App\Labs\LabWorkflow::STAGES[\App\Labs\LabWorkflow::stage($o)] ?? $o->status_label }} →</a>
                    </li>
                @empty
                    <li class="px-5 py-6 text-sm text-slate-500">No lab orders.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
