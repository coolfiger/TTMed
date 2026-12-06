@php
    $card = 'bg-white rounded-xl border overflow-hidden';
    $th = 'px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500';
    $td = 'px-3 py-1.5 text-sm text-slate-700';
    $money = fn ($c) => number_format($c / 100, 2);
    $sections = [
        ['expired', 'Expired: remove from use and write off', 'border-red-200', 'bg-red-50 text-red-800', ['Item', 'Lot', 'Expired', 'Location', 'Qty', 'Value']],
        ['expiring', 'Expiring soon: use these first', 'border-amber-200', 'bg-amber-50 text-amber-900', ['Item', 'Lot', 'Expires', 'Location', 'Qty', 'Value']],
        ['out', 'Out of stock', 'border-red-200', 'bg-red-50 text-red-800', ['Item', 'Used (90 days)', 'Suggested order']],
        ['low', 'Below reorder level', 'border-amber-200', 'bg-amber-50 text-amber-900', ['Item', 'On hand', 'Reorder level', 'Suggested order']],
        ['locLow', 'Locations below their minimum (top up from the store)', 'border-amber-200', 'bg-amber-50 text-amber-900', ['Item', 'Location', 'On hand', 'Minimum', 'Top up']],
        ['over', 'Overstock', 'border-sky-200', 'bg-sky-50 text-sky-900', ['Item', 'On hand', 'Max level', 'Months of cover']],
        ['slow', 'Slow-moving (no use in ' . $a['config']['slow_days'] . '+ days)', 'border-slate-200', 'bg-slate-50 text-slate-700', ['Item', 'On hand', 'Days idle', 'Last used']],
        ['dead', 'Dead stock (no use in ' . $a['config']['dead_days'] . '+ days)', 'border-slate-300', 'bg-slate-100 text-slate-800', ['Item', 'On hand', 'Days idle', 'Last used']],
        ['blocked', 'Blocked batches (quarantined or recalled)', 'border-slate-300', 'bg-slate-100 text-slate-800', ['Item', 'Lot', 'Status', 'Location', 'Qty']],
    ];
@endphp
<div class="space-y-4 max-w-6xl">
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        @foreach([['Expired batches', count($a['expired']), 'text-red-700'], ['Expiring soon', count($a['expiring']), 'text-amber-700'], ['Out of stock', count($a['out']), 'text-red-700'],
                  ['Low stock', count($a['low']) + count($a['locLow']), 'text-amber-700'], ['Awaiting approval', $a['pendingAdj'] + $a['pendingCounts'], 'text-blue-700']] as [$l, $n, $c])
            <div class="bg-white rounded-xl border border-slate-200 px-4 py-3">
                <p class="text-xs text-slate-500">{{ $l }}</p>
                <p class="text-2xl font-semibold {{ $n ? $c : 'text-slate-400' }}">{{ $n }}</p>
            </div>
        @endforeach
    </div>

    @foreach($sections as [$key, $title, $border, $head, $cols])
        @continue(empty($a[$key]))
        <div class="{{ $card }} {{ $border }}">
            <div class="px-4 py-2.5 text-sm font-semibold {{ $head }}">{{ $title }} <span class="font-normal">({{ count($a[$key]) }})</span></div>
            <table class="w-full">
                <thead class="border-b border-slate-100"><tr>@foreach($cols as $c)<th class="{{ $th }}">{{ $c }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-slate-50">
                    @foreach(array_slice($a[$key], 0, 100) as $r)
                        <tr>
                            @switch($key)
                                @case('expired') @case('expiring')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} font-mono">{{ $r['lot'] }}</td>
                                    <td class="{{ $td }}">{{ \Carbon\Carbon::parse($r['expiry'])->format('d M Y') }} <span class="text-xs text-slate-500">({{ $key === 'expired' ? abs($r['days']) . ' days ago' : $r['days'] . ' days' }})</span></td>
                                    <td class="{{ $td }}">{{ $r['location'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }} {{ $r['unit'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $money($r['value']) }}</td>
                                    @break
                                @case('out')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['used_90'] }} {{ $r['unit'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['reorder_qty'] }} {{ $r['unit'] }}</td>
                                    @break
                                @case('low')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }} {{ $r['unit'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['reorder_level'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['reorder_qty'] }} {{ $r['unit'] }}</td>
                                    @break
                                @case('locLow')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }}">{{ $r['location'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['min_level'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['top_up'] }} {{ $r['unit'] }}</td>
                                    @break
                                @case('over')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }} {{ $r['unit'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['max_level'] ?? '—' }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['months_cover'] ?? '—' }}</td>
                                    @break
                                @case('slow') @case('dead')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }} {{ $r['unit'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['idle_days'] }}</td>
                                    <td class="{{ $td }}">{{ $r['last_used'] ? \Carbon\Carbon::parse($r['last_used'])->format('d M Y') : 'Never' }}</td>
                                    @break
                                @case('blocked')
                                    <td class="{{ $td }}"><a href="?tab=stock&item={{ $r['item_id'] }}" class="hover:underline">{{ $r['item'] }}</a></td>
                                    <td class="{{ $td }} font-mono">{{ $r['lot'] }}</td>
                                    <td class="{{ $td }} capitalize">{{ $r['status'] }}</td>
                                    <td class="{{ $td }}">{{ $r['location'] }}</td>
                                    <td class="{{ $td }} tabular-nums">{{ $r['quantity'] }} {{ $r['unit'] }}</td>
                                    @break
                            @endswitch
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    @if(!array_filter([$a['expired'], $a['expiring'], $a['out'], $a['low'], $a['locLow'], $a['over'], $a['slow'], $a['dead'], $a['blocked']]))
        <div class="bg-white rounded-xl border border-dashed border-slate-300 px-6 py-12 text-center text-sm text-slate-500">No stock alerts. Everything is within its levels and dates.</div>
    @endif
    <p class="text-xs text-slate-500">Expiry warnings use each item's own warning period (90 days unless changed). Slow-moving, dead-stock and overstock thresholds are set in Settings → Inventory &amp; Purchasing.</p>
</div>
