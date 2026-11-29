{{--
    Read-only view of one specialty record.
    Vars: $record (SpecialtyRecord with attendingDoctor/signedBy/recordedBy), $module (SpecialtyModule)
--}}
@php
    $form = $module->form($record->form_key);
    $data = $record->data ?? [];
    $computed = array_values(array_filter($record->computed ?? [], fn ($c) => empty($c['hidden'])));
    $levelClass = ['alert' => 'bg-red-50 border-red-200 text-red-800', 'warn' => 'bg-amber-50 border-amber-200 text-amber-800', 'normal' => 'bg-emerald-50 border-emerald-200 text-emerald-800'];
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ $module->name() }}</p>
            <h4 class="text-base font-semibold text-slate-800">{{ $form['title'] ?? $record->form_key }}</h4>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $record->recorded_at->format('d M Y, H:i') }}
                · Attending doctor: <span class="font-medium text-slate-700">{{ $record->attendingDoctor?->name ?? 'Unknown' }}</span>
                @if($record->recorded_by !== $record->attending_doctor_id)
                    · Entered by {{ $record->recordedBy?->name }}
                @endif
                @if($record->encounter_id) · Visit #{{ $record->encounter_id }} @endif
            </p>
        </div>
        <div class="text-right text-xs">
            @if($record->status === 'amended')
                <span class="inline-block rounded-full bg-slate-200 px-2 py-0.5 font-semibold text-slate-700">Amended — superseded</span>
            @elseif($record->isSigned())
                <span class="inline-block rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700">Signed</span>
            @else
                <span class="inline-block rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-700">Draft — not signed</span>
            @endif
            @if($record->isSigned())
                <p class="text-slate-500 mt-1">by {{ $record->signedBy?->name }} on {{ $record->signed_at->format('d M Y H:i') }}</p>
            @endif
        </div>
    </div>

    @if($record->isTampered())
        <div class="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-xs font-semibold text-red-800">
            Integrity warning: this signed record's data does not match its signature hash. Report to the system administrator.
        </div>
    @endif
    @if($record->amends_record_id)
        <div class="rounded-md border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-800">
            Amendment of record #{{ $record->amends_record_id }}. Reason: {{ $record->amendment_reason }}
        </div>
    @endif
    @if($record->status === 'amended' && $record->superseded_by_id)
        <div class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700">
            This version was corrected by record #{{ $record->superseded_by_id }}. It is kept unchanged for the audit trail.
        </div>
    @endif

    @if($computed)
        <div class="flex flex-wrap gap-2">
            @foreach($computed as $c)
                <div class="rounded-md border px-2.5 py-1.5 text-xs {{ $levelClass[$c['level'] ?? 'normal'] ?? $levelClass['normal'] }}">
                    <span class="font-semibold">{{ $c['label'] }}:</span> {{ $c['value'] }}{{ !empty($c['unit']) ? ' ' . $c['unit'] : '' }}
                    @if(!empty($c['interpretation']))<span class="opacity-80"> — {{ $c['interpretation'] }}</span>@endif
                </div>
            @endforeach
        </div>
    @endif

    @php $groups = []; $current = ['label' => null, 'fields' => []];
        foreach ($form['fields'] ?? [] as $f) {
            if ($f['type'] === 'section') { if ($current['fields']) $groups[] = $current; $current = ['label' => $f['label'], 'fields' => []]; continue; }
            $has = isset($data[$f['key']]) && $data[$f['key']] !== '' && $data[$f['key']] !== [];
            if ($has) $current['fields'][] = $f;
        }
        if ($current['fields']) $groups[] = $current;
    @endphp
    @forelse($groups as $g)
        <div>
            @if($g['label'])<p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">{{ $g['label'] }}</p>@endif
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-2">
                @foreach($g['fields'] as $f)
                    @if($f['type'] === 'repeater')
                        <div class="sm:col-span-3">
                            <dt class="text-xs text-slate-500 mb-1">{{ $f['label'] }}</dt>
                            <dd class="overflow-x-auto">
                                <table class="min-w-full text-xs border border-slate-200 rounded">
                                    <thead class="bg-slate-50"><tr>
                                        <th class="px-2 py-1 text-left text-slate-500">#</th>
                                        @foreach($f['fields'] as $sub)<th class="px-2 py-1 text-left text-slate-500">{{ $sub['label'] }}</th>@endforeach
                                    </tr></thead>
                                    <tbody>
                                    @foreach($data[$f['key']] as $i => $row)
                                        <tr class="border-t border-slate-100">
                                            <td class="px-2 py-1 text-slate-400">{{ $i + 1 }}</td>
                                            @foreach($f['fields'] as $sub)<td class="px-2 py-1 text-slate-700">{{ $module->display($sub, $row[$sub['key']] ?? null) }}</td>@endforeach
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </dd>
                        </div>
                    @else
                        <div class="{{ $f['type'] === 'textarea' || $f['type'] === 'checks' ? 'sm:col-span-3' : '' }}">
                            <dt class="text-xs text-slate-500">{{ $f['label'] }}</dt>
                            <dd class="text-sm text-slate-800 whitespace-pre-line">{{ $module->display($f, $data[$f['key']]) }}</dd>
                        </div>
                    @endif
                @endforeach
            </dl>
        </div>
    @empty
        <p class="text-sm text-slate-500">No data.</p>
    @endforelse
</div>
