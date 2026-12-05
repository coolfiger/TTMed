@php
    $in = 'w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
    $lbl = 'block text-xs font-medium text-slate-500 mb-1';
    $btn = 'text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2';
    $byCode = $items->keyBy('code');
@endphp
<div class="space-y-4 max-w-6xl">
    @include('livewire.tenant.inventory._flash')
    @if(Auth::guard('tenant')->user()?->hasPermission('purchasing.view'))
        <div class="rounded-lg bg-blue-50 border border-blue-200 px-4 py-2.5 text-sm text-blue-900">Delivery against a purchase order? Receive it from the order in <a href="{{ route('tenant.purchasing.index', ['view' => 'receive']) }}" class="font-semibold underline">Accounts → Purchase Orders</a> so the order is updated too. Use this screen for stock that arrived without an order.</div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <label class="md:col-span-2"><span class="{{ $lbl }}">Receive into</span>
                <select wire:model="locationId" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }} · {{ $l->branch?->name }}</option>@endforeach</select></label>
            <label><span class="{{ $lbl }}">Supplier</span>
                <select wire:model="supplierId" class="{{ $in }}"><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
            <label><span class="{{ $lbl }}">Invoice / delivery note</span><input wire:model="invoice" type="text" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Date received</span><input wire:model="receivedOn" type="date" max="{{ today()->toDateString() }}" class="{{ $in }}"></label>
        </div>
        <div class="flex gap-1 border-b border-slate-200">
            @foreach(['manual' => 'Type in items', 'upload' => 'Upload spreadsheet'] as $k => $v)
                <button wire:click="$set('mode','{{ $k }}')" class="px-3 py-2 text-sm font-medium border-b-2 {{ $mode === $k ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500' }}">{{ $v }}</button>
            @endforeach
        </div>

        @if($mode === 'manual')
            <datalist id="inv-items">@foreach($items as $it)<option value="{{ $it->code }} — {{ $it->name }}{{ $it->strength && !str_contains($it->name, $it->strength) ? ' ' . $it->strength : '' }}">@endforeach</datalist>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="py-1.5 pr-2">Item</th><th class="py-1.5 pr-2 w-24">Counted in</th><th class="py-1.5 pr-2 w-24">Quantity</th>
                    <th class="py-1.5 pr-2 w-32">Lot number</th><th class="py-1.5 pr-2 w-32">Expiry</th><th class="py-1.5 pr-2 w-28">Cost per unit</th><th></th></tr></thead>
                <tbody>
                    @foreach($lines as $i => $l)
                        @php $code = trim(explode(' — ', $l['item'])[0]); $it = $byCode[strtoupper($code)] ?? null; $needs = $it && ($it->track_expiry || in_array($it->item_type, ['medicine','vaccine','reagent'])); @endphp
                        <tr wire:key="line-{{ $i }}" class="align-top">
                            <td class="py-1 pr-2"><input wire:model.live.debounce.400ms="lines.{{ $i }}.item" list="inv-items" placeholder="Start typing a name or code" class="{{ $in }}">
                                @if($it)<p class="text-[11px] text-slate-500 mt-0.5">{{ $it->unit }}{{ $it->pack_size > 1 ? ' · ' . $it->pack_size . ' per ' . ($it->pack_unit ?: 'pack') : '' }}{{ $it->is_controlled ? ' · controlled drug' : '' }}</p>@endif</td>
                            <td class="py-1 pr-2"><select wire:model="lines.{{ $i }}.per" class="{{ $in }}"><option value="unit">{{ $it?->unit ?: 'units' }}</option>@if($it && $it->pack_size > 1)<option value="pack">{{ $it->pack_unit ?: 'packs' }}</option>@endif</select></td>
                            <td class="py-1 pr-2"><input wire:model="lines.{{ $i }}.qty" type="number" min="1" class="{{ $in }}"></td>
                            <td class="py-1 pr-2"><input wire:model="lines.{{ $i }}.lot" type="text" placeholder="{{ $needs ? 'Required' : 'Optional' }}" class="{{ $in }} {{ $needs ? 'border-amber-300' : '' }}"></td>
                            <td class="py-1 pr-2"><input wire:model="lines.{{ $i }}.expiry" type="text" placeholder="{{ $needs ? 'MM/YYYY' : 'Optional' }}" class="{{ $in }} {{ $needs ? 'border-amber-300' : '' }}"></td>
                            <td class="py-1 pr-2"><input wire:model="lines.{{ $i }}.cost" type="text" inputmode="decimal" placeholder="0.00" class="{{ $in }}"></td>
                            <td class="py-1"><button wire:click="removeLine({{ $i }})" class="text-slate-400 hover:text-red-600 px-1" title="Remove line">✕</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="flex items-center justify-between">
                <button wire:click="addLine" class="text-sm text-blue-700 hover:underline">+ Add line</button>
                <div class="flex items-center gap-3">
                    <input wire:model="notes" type="text" placeholder="Notes (optional)" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm w-72">
                    <button wire:click="save" wire:loading.attr="disabled" class="{{ $btn }}">Receive stock</button>
                </div>
            </div>
            <p class="text-xs text-slate-500">Medicines, vaccines and reagents need a lot number and expiry. A month-only expiry (06/2027) counts as the last day of that month. Cost is per counting unit (per tablet, per pair…), even when the quantity is entered in packs.</p>
        @else
            <div class="space-y-3">
                <p class="text-sm text-slate-600">Columns: <code class="text-xs bg-slate-100 px-1 rounded">code, lot_number, expiry_date, quantity, unit_cost</code>. Quantity is in each item's base unit; unit cost is in dollars. <a href="{{ route('tenant.inventory.template', 'stock') }}" class="text-blue-700 hover:underline">Download a template</a>.</p>
                <input type="file" wire:model="file" accept=".csv,text/csv" class="text-sm">
                <span wire:loading wire:target="file" class="text-xs text-slate-500">Reading…</span>
                @if($preview)
                    <div class="rounded-lg border {{ $preview['errors'] ? 'border-red-200' : 'border-emerald-200' }} overflow-hidden">
                        <div class="px-3 py-2 text-sm {{ $preview['errors'] ? 'bg-red-50 text-red-800' : 'bg-emerald-50 text-emerald-800' }}">
                            {{ count($preview['rows']) }} row(s) ready{{ $preview['errors'] ? ', ' . count($preview['errors']) . ' with problems. Fix them in the file and upload again.' : '.' }}
                        </div>
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50"><tr class="text-left text-xs text-slate-500"><th class="px-3 py-1.5">Row</th><th class="px-3 py-1.5">Item</th><th class="px-3 py-1.5">Lot</th><th class="px-3 py-1.5">Expiry</th><th class="px-3 py-1.5 text-right">Qty</th><th class="px-3 py-1.5 text-right">Cost</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($preview['errors'] as $row => $err)<tr class="bg-red-50/50"><td class="px-3 py-1">{{ $row }}</td><td colspan="5" class="px-3 py-1 text-red-700">{{ $err }}</td></tr>@endforeach
                                @foreach(array_slice($preview['rows'], 0, 200, true) as $row => $r)
                                    <tr><td class="px-3 py-1 text-slate-500">{{ $row }}</td><td class="px-3 py-1">{{ $r['item'] }}</td><td class="px-3 py-1 font-mono">{{ $r['lot_number'] ?: '—' }}</td>
                                        <td class="px-3 py-1">{{ $r['expiry_date'] ?: '—' }}</td><td class="px-3 py-1 text-right tabular-nums">{{ $r['quantity'] }}</td><td class="px-3 py-1 text-right tabular-nums">{{ number_format($r['unit_cost'] / 100, 2) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @unless($preview['errors'])<button wire:click="commitUpload" wire:loading.attr="disabled" class="{{ $btn }}">Receive {{ count($preview['rows']) }} line(s)</button>@endunless
                @endif
            </div>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">Recent deliveries</div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-slate-100">
                @forelse($recent as $r)
                    <tr><td class="px-4 py-2">{{ $r->received_on->format('d M Y') }}</td><td class="px-4 py-2">{{ $r->supplier?->name ?? '—' }}</td><td class="px-4 py-2">{{ $r->invoice_number ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $r->location?->name }}</td><td class="px-4 py-2 text-right tabular-nums">{{ $r->line_count }} lines</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ number_format($r->total_cost / 100, 2) }}</td><td class="px-4 py-2 text-xs text-slate-500">{{ $r->source === 'upload' ? 'Upload' : 'Manual' }} · {{ $r->receiver?->name }}</td></tr>
                @empty
                    <tr><td class="px-4 py-6 text-center text-slate-500">No deliveries yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
