@php
    $num = fn ($type) => in_array($type ?? 'text', ['int', 'money', 'decimal', 'percent', 'minutes'], true);
    $level = ['alert' => 'border-red-200 bg-red-50', 'warn' => 'border-amber-200 bg-amber-50', 'normal' => 'border-slate-200 bg-white'];
    $levelText = ['alert' => 'text-red-700', 'warn' => 'text-amber-700', 'normal' => 'text-slate-900'];
    $catColour = ['Financial' => 'text-emerald-700', 'Operations' => 'text-blue-700', 'Clinical activity' => 'text-violet-700'];
@endphp
<div class="flex h-full min-h-0">
    {{-- Report list --}}
    <aside class="w-72 shrink-0 border-r border-slate-200 bg-white overflow-y-auto">
        <div class="px-4 py-4 border-b border-slate-200">
            <h1 class="text-base font-semibold text-slate-900">Reports</h1>
            <p class="text-xs text-slate-500 mt-0.5">Only reports your role allows are shown.</p>
        </div>
        @foreach($grouped as $label => $list)
            <div class="px-3 pt-4">
                <p class="px-2 text-[11px] font-semibold uppercase tracking-wider {{ $catColour[$label] ?? 'text-slate-500' }}">{{ $label }}</p>
                <ul class="mt-1.5 space-y-0.5">
                    @foreach($list as $r)
                        <li>
                            <button type="button" wire:click="selectReport('{{ $r->key() }}')"
                                class="w-full text-left rounded-md px-2 py-1.5 text-sm transition {{ $r->key() === $report->key() ? 'bg-blue-50 text-blue-700 font-medium' : 'text-slate-700 hover:bg-slate-50' }}">
                                {{ $r->title() }}
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
        <div class="h-6"></div>
    </aside>

    {{-- Report --}}
    <section class="flex-1 min-w-0 overflow-y-auto">
        <div class="px-6 py-5 border-b border-slate-200 bg-white">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-slate-900">{{ $report->title() }}</h2>
                    <p class="text-sm text-slate-500 mt-0.5 max-w-3xl">{{ $report->description() }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ $printUrl }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 9V3h12v6M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v7H6z"/></svg>
                        Print / PDF
                    </a>
                    @if($exportUrl)
                        <a href="{{ $exportUrl }}"
                           class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                            Export CSV
                        </a>
                    @endif
                </div>
            </div>

            {{-- Filters --}}
            <div class="mt-4 flex flex-wrap items-end gap-3">
                @if($report->usesDateRange())
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">Period</span>
                        <select wire:model.live="preset" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                            @foreach($presets as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">From</span>
                        <input type="date" wire:model.live.debounce.500ms="from" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm">
                    </label>
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">To</span>
                        <input type="date" wire:model.live.debounce.500ms="to" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm">
                    </label>
                @else
                    <p class="text-sm text-slate-500 pb-1.5">As of today, {{ now()->format('d M Y') }}</p>
                @endif
                @if($report->usesBranch())
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">Branch</span>
                        <select wire:model.live="branchId" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                            <option value="0">All branches</option>
                            @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}{{ $b->is_active ? '' : ' (inactive)' }}</option>@endforeach
                        </select>
                    </label>
                @endif
                @if($report->usesDoctor())
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">Doctor</span>
                        <select wire:model.live="doctorId" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                            <option value="0">All doctors</option>
                            @foreach($doctors as $d)<option value="{{ $d->id }}">Dr. {{ $d->first_name }} {{ $d->last_name }}</option>@endforeach
                        </select>
                    </label>
                @endif
                @if($report->usesSearch())
                    <label class="block">
                        <span class="block text-xs font-medium text-slate-500 mb-1">Search</span>
                        <input type="search" wire:model.live.debounce.400ms="search" maxlength="100" placeholder="{{ $report->searchHint() }}" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm w-72">
                    </label>
                @endif
                <span wire:loading class="text-xs text-slate-400 pb-2">Updating…</span>
            </div>
        </div>

        <div class="px-6 py-5 space-y-5">
            @if($error)
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
            @elseif($result)
                @if($report->identifiesPatients())
                    <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-800">
                        This report names individual patients. Printed and exported copies are confidential; viewing, printing and exporting are recorded in the audit log.
                    </div>
                @endif

                @if($result['cards'])
                    <div class="grid grid-cols-2 lg:grid-cols-{{ min(5, count($result['cards'])) }} gap-3">
                        @foreach($result['cards'] as $c)
                            <div class="rounded-lg border px-4 py-3 {{ $level[$c['level'] ?? 'normal'] ?? $level['normal'] }}">
                                <p class="text-xs font-medium text-slate-500">{{ $c['label'] }}</p>
                                <p class="mt-1 text-xl font-semibold {{ $levelText[$c['level'] ?? 'normal'] ?? '' }} truncate" title="{{ $runner->format($c['value'], $c['type'] ?? 'int') }}">{{ $runner->format($c['value'], $c['type'] ?? 'int') }}</p>
                                @if(!empty($c['hint']))<p class="text-xs text-slate-500 mt-0.5">{{ $c['hint'] }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if(!empty($result['chart']) && count($result['rows']))
                    <div class="rounded-lg border border-slate-200 bg-white p-4" wire:key="chart-{{ md5(json_encode($result['chart'])) }}">
                        <div style="position:relative;height:{{ !empty($result['chart']['horizontal']) ? max(220, 26 * count($result['chart']['labels'])) : 260 }}px">
                            <canvas x-data x-init="$nextTick(() => window.ReportChart && ReportChart($el, @js($result['chart'])))"></canvas>
                        </div>
                    </div>
                @endif

                <div class="rounded-lg border border-slate-200 bg-white overflow-hidden">
                    @if(count($result['rows']))
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 border-b border-slate-200">
                                    <tr>
                                        @foreach($result['columns'] as $col)
                                            <th class="px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500 whitespace-nowrap {{ $num($col['type'] ?? null) ? 'text-right' : 'text-left' }}">{{ $col['label'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($result['rows'] as $row)
                                        <tr class="hover:bg-slate-50">
                                            @foreach($result['columns'] as $k => $col)
                                                <td class="px-3 py-2 text-slate-700 {{ $num($col['type'] ?? null) ? 'text-right tabular-nums whitespace-nowrap' : '' }}">{{ $runner->format($row[$k] ?? null, $col['type'] ?? 'text') }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                                @if($totals = $runner->totals($result))
                                    <tfoot class="bg-slate-50 border-t-2 border-slate-200">
                                        <tr>
                                            @foreach($result['columns'] as $k => $col)
                                                <td class="px-3 py-2.5 font-semibold text-slate-900 {{ array_key_exists($k, $totals) ? 'text-right tabular-nums whitespace-nowrap' : '' }}">{{ $loop->first && !array_key_exists($k, $totals) ? 'Total' : (array_key_exists($k, $totals) ? $runner->format($totals[$k], $col['type']) : '') }}</td>
                                            @endforeach
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    @else
                        <p class="px-4 py-10 text-center text-sm text-slate-500">No data for the selected filters.</p>
                    @endif
                </div>

                @if($result['notes'])
                    <div class="text-xs text-slate-500 space-y-1">@foreach($result['notes'] as $n)<p>{{ $n }}</p>@endforeach</div>
                @endif
                <p class="text-xs text-slate-400">{{ $filters?->label() }} · Amounts in {{ $runner->currency() }}</p>
            @endif
        </div>
    </section>
</div>
