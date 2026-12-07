@php
    $in = 'w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
    $lbl = 'block text-xs font-medium text-slate-500 mb-1';
    $byCode = $items->keyBy('code');
    $fmt = fn ($v) => number_format($v, 2);
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">{{ $orderId ? 'Edit ' . $poNumber : 'New purchase order' }}</h1>
            <p class="text-xs mt-0.5 opacity-50">Orders up to TTD {{ number_format($limit, 2) }} are approved when submitted; larger orders need a second person to approve</p>
        </div>
        <a href="{{ $orderId ? route('tenant.purchasing.show', $orderId) : route('tenant.purchasing.index') }}" class="text-sm opacity-80 hover:opacity-100">Cancel</a>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $error }}</div>@endif

        <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-2 md:grid-cols-4 gap-3">
            <label class="col-span-2"><span class="{{ $lbl }}">Supplier</span>
                <select wire:model.live="h.supplier_id" class="{{ $in }}"><option value="">Choose…</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->supplier_number }})</option>@endforeach</select>
                @if($suppliers->isEmpty())<span class="text-xs text-amber-700">No suppliers yet. <a href="{{ route('tenant.purchasing.suppliers.create') }}" class="underline">Add one</a>.</span>@endif</label>
            <label class="col-span-2"><span class="{{ $lbl }}">Deliver to</span>
                <select wire:model="h.location_id" class="{{ $in }}">@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }} · {{ $l->branch?->name }}</option>@endforeach</select></label>
            <label><span class="{{ $lbl }}">Order date</span><input wire:model="h.order_date" type="date" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Expected delivery</span><input wire:model="h.expected_date" type="date" class="{{ $in }}"></label>
            <label class="col-span-2"><span class="{{ $lbl }}">Supplier's quote / reference</span><input wire:model="h.supplier_reference" type="text" class="{{ $in }}"></label>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-3">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-slate-700">Items</p>
                <button wire:click="addReorderItems" class="text-xs border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5">+ Add items below reorder level</button>
            </div>
            <datalist id="po-items">@foreach($items as $it)<option value="{{ $it->code }} — {{ $it->name }}">@endforeach</datalist>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="py-1.5 pr-2">Item</th><th class="py-1.5 pr-2 w-32">Order by</th><th class="py-1.5 pr-2 w-24">Qty</th>
                    <th class="py-1.5 pr-2 w-28">Price each</th><th class="py-1.5 pr-2 w-24">VAT</th><th class="py-1.5 pr-2 w-28 text-right">Line total</th><th></th></tr></thead>
                <tbody>
                    @foreach($lines as $i => $l)
                        @php $it = $byCode[strtoupper(trim(explode(' — ', $l['item'])[0]))] ?? null;
                             $lt = (ctype_digit((string) $l['quantity']) ? (int) $l['quantity'] : 0) * (is_numeric($l['price']) ? (float) $l['price'] : 0); @endphp
                        <tr wire:key="pol-{{ $i }}" class="align-top">
                            <td class="py-1 pr-2"><input wire:model.live.debounce.400ms="lines.{{ $i }}.item" list="po-items" placeholder="Start typing a name or code" class="{{ $in }}">
                                @if($it && $l['order_unit'] === 'pack' && $it->pack_size > 1)<p class="text-[11px] text-slate-500 mt-0.5">{{ $it->pack_unit ?: 'pack' }} of {{ $it->pack_size }} {{ $it->unit }}@if(ctype_digit((string) $l['quantity'])) · {{ number_format((int) $l['quantity'] * $it->pack_size) }} {{ $it->unit }} in total @endif</p>@endif</td>
                            <td class="py-1 pr-2"><select wire:model.live="lines.{{ $i }}.order_unit" class="{{ $in }}"><option value="unit">{{ $it?->unit ?: 'unit' }}</option>@if(!$it || $it->pack_size > 1)<option value="pack">{{ $it?->pack_unit ?: 'pack' }}</option>@endif</select></td>
                            <td class="py-1 pr-2"><input wire:model.live.debounce.400ms="lines.{{ $i }}.quantity" type="number" min="1" class="{{ $in }}"></td>
                            <td class="py-1 pr-2"><input wire:model.live.debounce.400ms="lines.{{ $i }}.price" type="text" inputmode="decimal" placeholder="0.00" class="{{ $in }}"></td>
                            <td class="py-1 pr-2"><select wire:model.live="lines.{{ $i }}.vat_rate" class="{{ $in }}">@foreach($vatRates as $r)<option value="{{ (string) $r }}">{{ rtrim(rtrim(number_format($r, 2), '0'), '.') }}%</option>@endforeach</select></td>
                            <td class="py-1 pr-2 text-right tabular-nums pt-2.5">{{ $fmt($lt) }}</td>
                            <td class="py-1"><button wire:click="removeLine({{ $i }})" class="text-slate-400 hover:text-red-600 px-1 pt-1.5">✕</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button wire:click="addLine" class="text-sm text-blue-700 hover:underline">+ Add line</button>
            <div class="flex justify-end">
                <table class="text-sm w-72">
                    <tr><td class="py-0.5 text-slate-500">Subtotal</td><td class="py-0.5 text-right tabular-nums">{{ $fmt($totals['subtotal']) }}</td></tr>
                    <tr><td class="py-0.5 text-slate-500">VAT</td><td class="py-0.5 text-right tabular-nums">{{ $fmt($totals['vat']) }}</td></tr>
                    <tr><td class="py-0.5 text-slate-500">Delivery / freight</td><td class="py-0.5 text-right"><input wire:model.live.debounce.400ms="h.shipping" type="text" inputmode="decimal" class="w-28 rounded-md border border-slate-300 px-2 py-1 text-sm text-right"></td></tr>
                    <tr class="border-t border-slate-200"><td class="py-1.5 font-semibold">Total (TTD)</td><td class="py-1.5 text-right tabular-nums font-semibold">{{ $fmt($totals['total']) }}</td></tr>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
            <label><span class="{{ $lbl }}">Notes for the supplier (printed on the order)</span><textarea wire:model="h.notes" rows="3" class="{{ $in }}" placeholder="Delivery instructions, cold-chain requirements…"></textarea></label>
            <label><span class="{{ $lbl }}">Internal notes (not printed)</span><textarea wire:model="h.internal_notes" rows="3" class="{{ $in }}"></textarea></label>
        </div>

        <div class="flex items-center gap-3">
            <button wire:click="save" wire:loading.attr="disabled" class="text-sm font-medium border border-slate-300 bg-white hover:bg-slate-50 rounded-lg px-4 py-2">Save draft</button>
            <button wire:click="saveAndSubmit" wire:loading.attr="disabled" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">Save and submit</button>
            <p class="text-xs text-slate-500">VAT defaults come from Settings → Inventory &amp; Purchasing. Check each line against the supplier's invoice.</p>
        </div>
    </div>
</div>
