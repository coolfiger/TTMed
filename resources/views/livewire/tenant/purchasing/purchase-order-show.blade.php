@php
    $money = fn ($c) => number_format($c / 100, 2);
    $in = 'w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm';
    $ghost = 'text-sm border border-slate-500 rounded-lg px-3 py-1.5';
    $eventLabel = ['created' => 'Created', 'edited' => 'Edited', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Sent back',
        'ordered' => 'Marked as ordered', 'received' => 'Delivery received', 'closed_short' => 'Closed short', 'cancelled' => 'Cancelled'];
    $s = $po->status;
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold flex items-center gap-2">{{ $po->po_number }}
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ \App\Models\Tenant\PurchaseOrder::STATUS_COLOURS[$s] ?? '' }}">{{ \App\Models\Tenant\PurchaseOrder::STATUSES[$s] ?? $s }}</span></h1>
            <p class="text-xs mt-0.5 opacity-50">{{ $po->supplier?->name }} · raised by {{ $po->creator?->name }} on {{ $po->order_date->format('d M Y') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.purchasing.index') }}" class="text-sm opacity-80 hover:opacity-100 mr-2">All orders</a>
            @if($s !== 'draft' && $s !== 'cancelled')<a href="{{ route('tenant.purchasing.print', $po->id) }}" target="_blank" rel="noopener" class="{{ $ghost }}">Print / PDF</a>@endif
            @if($s === 'draft' && $can['create'])<a href="{{ route('tenant.purchasing.edit', $po->id) }}" class="{{ $ghost }}">Edit</a>
                <button wire:click="submit" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">Submit</button>@endif
            @if($po->isReceivable() && $can['receive'] && !$receiving)<button wire:click="startReceiving" class="text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2">Receive delivery</button>@endif
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if($flash)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $flash }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $error }}</div>@endif

        {{-- Decisions --}}
        @if(($s === 'pending_approval' && $can['approve']) || ($s === 'approved' && $can['create']) || (in_array($s, ['draft','pending_approval','approved','ordered']) && $can['create']) || ($s === 'partially_received' && $can['create']))
            <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center gap-2">
                <input wire:model="note" type="text" placeholder="Note (required to send back, cancel or close)" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm flex-1 min-w-[260px]">
                @if($s === 'pending_approval' && $can['approve'])
                    @if($can['selfRaised'])<span class="text-xs text-slate-500">You raised this order: someone else must approve it.</span>
                    @else
                        <button wire:click="approve" class="text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5">Approve</button>
                        <button wire:click="reject" class="text-sm border border-amber-300 text-amber-800 hover:bg-amber-50 rounded-lg px-3 py-1.5">Send back</button>
                    @endif
                @endif
                @if($s === 'approved' && $can['create'])<button wire:click="markOrdered" class="text-sm font-semibold bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3 py-1.5">Mark as sent to supplier</button>@endif
                @if($s === 'partially_received' && $can['create'])<button wire:click="closeShort" wire:confirm="Stop waiting for the rest of this order?" class="text-sm border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5">Close short</button>@endif
                @if(in_array($s, ['draft','pending_approval','approved','ordered']) && $can['create'])<button wire:click="cancel" wire:confirm="Cancel {{ $po->po_number }}?" class="text-sm text-red-600 border border-red-200 hover:bg-red-50 rounded-lg px-3 py-1.5">Cancel order</button>@endif
            </div>
        @endif

        {{-- Receive panel --}}
        @if($receiving)
            <div class="bg-white rounded-xl border-2 border-emerald-300 overflow-hidden">
                <div class="px-4 py-3 bg-emerald-50 border-b border-emerald-200 flex flex-wrap items-end gap-3">
                    <p class="text-sm font-semibold text-emerald-900 w-full">Receive delivery</p>
                    <label class="w-36"><span class="block text-xs text-slate-500 mb-1">Date received</span><input wire:model="rh.received_on" type="date" max="{{ today()->toDateString() }}" class="{{ $in }}"></label>
                    <label class="w-44"><span class="block text-xs text-slate-500 mb-1">Supplier invoice no.</span><input wire:model="rh.invoice" type="text" class="{{ $in }}"></label>
                    <label class="w-36"><span class="block text-xs text-slate-500 mb-1">Invoice total</span><input wire:model="rh.invoice_total" type="text" inputmode="decimal" class="{{ $in }}"></label>
                    <label class="flex-1 min-w-[200px]"><span class="block text-xs text-slate-500 mb-1">Into</span>
                        <select wire:model="rh.location_id" class="{{ $in }}">@foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }} · {{ $l->branch?->name }}</option>@endforeach</select></label>
                    <button wire:click="fillAll" class="text-xs border border-slate-300 bg-white rounded-lg px-3 py-1.5">Everything arrived</button>
                </div>
                <table class="w-full text-sm">
                    <thead class="border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-3 py-2">Item</th><th class="px-3 py-2 text-right">Due</th><th class="px-3 py-2 w-24">Received</th><th class="px-3 py-2 w-32">Lot number</th>
                        <th class="px-3 py-2 w-28">Expiry</th><th class="px-3 py-2 w-28">Cost / unit</th><th class="px-3 py-2">Note</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($po->lines as $line)
                            @continue(!isset($rcv[$line->id]))
                            @php $needs = $line->item->needsBatchDetails(); @endphp
                            @foreach($rcv[$line->id] as $i => $lot)
                                <tr wire:key="rcv-{{ $line->id }}-{{ $i }}" class="{{ $i ? 'bg-slate-50/60' : '' }}">
                                    <td class="px-3 py-1.5">@if($i === 0){{ $line->description }} <span class="text-xs text-slate-500">({{ $line->unit_label ?? $line->item->unit }})</span>@else<span class="text-xs text-slate-500 pl-3">another lot</span>@endif</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums text-slate-600">{{ $i === 0 ? number_format($line->outstanding()) : '' }}</td>
                                    <td class="px-3 py-1.5"><input wire:model="rcv.{{ $line->id }}.{{ $i }}.qty" type="number" min="0" class="{{ $in }}"></td>
                                    <td class="px-3 py-1.5"><input wire:model="rcv.{{ $line->id }}.{{ $i }}.lot" type="text" placeholder="{{ $needs ? 'Required' : 'Optional' }}" class="{{ $in }} {{ $needs ? 'border-amber-300' : '' }}"></td>
                                    <td class="px-3 py-1.5"><input wire:model="rcv.{{ $line->id }}.{{ $i }}.expiry" type="text" placeholder="{{ $needs ? 'MM/YYYY' : 'Optional' }}" class="{{ $in }} {{ $needs ? 'border-amber-300' : '' }}"></td>
                                    <td class="px-3 py-1.5"><input wire:model="rcv.{{ $line->id }}.{{ $i }}.cost" type="text" inputmode="decimal" class="{{ $in }}"></td>
                                    <td class="px-3 py-1.5"><input wire:model="rcv.{{ $line->id }}.{{ $i }}.note" type="text" placeholder="e.g. 2 damaged, refused" class="{{ $in }}"></td>
                                    <td class="px-3 py-1.5 whitespace-nowrap">
                                        @if($i === 0)<button wire:click="splitLot({{ $line->id }})" class="text-xs text-blue-700 hover:underline" title="This line arrived in more than one lot">+ lot</button>
                                        @else<button wire:click="removeLot({{ $line->id }}, {{ $i }})" class="text-slate-400 hover:text-red-600">✕</button>@endif
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
                <div class="px-4 py-3 border-t border-slate-200 flex flex-wrap items-center gap-3">
                    <input wire:model="rh.notes" type="text" placeholder="Delivery notes (optional)" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm flex-1 min-w-[240px]">
                    <button wire:click="$set('receiving', false)" class="text-sm text-slate-500">Cancel</button>
                    <button wire:click="receive" wire:loading.attr="disabled" class="text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-4 py-2">Receive into stock</button>
                </div>
                <p class="px-4 pb-3 text-xs text-slate-500">Leave quantity blank for anything that didn't arrive. A month-only expiry (06/2027) means the end of that month. A cost different from the order is recorded as a price change in the history.</p>
            </div>
        @endif

        {{-- Summary --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-0.5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Supplier</p>
                <a href="{{ route('tenant.purchasing.suppliers.show', $po->supplier_id) }}" class="font-medium text-blue-700 hover:underline">{{ $po->supplier?->name }}</a> <span class="font-mono text-xs text-slate-500">{{ $po->supplier?->supplier_number }}</span>
                <p class="text-slate-600">{{ $po->supplier?->contact_name }} {{ $po->supplier?->phone }}</p>
                <p class="text-xs text-slate-500">{{ $po->supplier?->payment_terms_days ? 'Net ' . $po->supplier->payment_terms_days . ' days' : 'Cash on delivery' }}{{ $po->supplier_reference ? ' · their ref ' . $po->supplier_reference : '' }}</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-0.5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Delivery</p>
                <p>{{ $po->location?->name }} · {{ $po->location?->branch?->name }}</p>
                <p class="text-slate-600">Expected {{ $po->expected_date?->format('d M Y') ?? '—' }}</p>
                @if($po->approver)<p class="text-xs text-slate-500">Approved by {{ $po->approver->name }} {{ $po->approved_at?->format('d M Y') }}</p>
                @elseif($po->approved_at)<p class="text-xs text-slate-500">Approved automatically (within limit)</p>@endif
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Value (TTD)</p>
                <div class="flex justify-between"><span class="text-slate-500">Subtotal</span><span class="tabular-nums">{{ $money($po->subtotal) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">VAT</span><span class="tabular-nums">{{ $money($po->vat_total) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Delivery</span><span class="tabular-nums">{{ $money($po->shipping) }}</span></div>
                <div class="flex justify-between font-semibold border-t border-slate-100 mt-1 pt-1"><span>Total</span><span class="tabular-nums">{{ $money($po->total) }}</span></div>
            </div>
        </div>

        {{-- Lines --}}
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-2.5">Item</th><th class="px-4 py-2.5 text-right">Ordered</th><th class="px-4 py-2.5 text-right">Received</th><th class="px-4 py-2.5 text-right">Outstanding</th>
                    <th class="px-4 py-2.5 text-right">Cost / unit</th><th class="px-4 py-2.5 text-right">VAT</th><th class="px-4 py-2.5 text-right">Line total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($po->lines as $l)
                        <tr>
                            <td class="px-4 py-2">{{ $l->description }}@if($l->order_unit === 'pack')<p class="text-xs text-slate-500">{{ intdiv($l->quantity, max(1, $l->pack_size)) }} × {{ $l->item->pack_unit ?: 'pack' }} of {{ $l->pack_size }}</p>@endif</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($l->quantity) }} <span class="text-xs text-slate-500">{{ $l->unit_label ?? $l->item->unit }}</span></td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($l->quantity_received) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $l->outstanding() ? 'text-amber-700 font-medium' : 'text-slate-400' }}">{{ number_format($l->outstanding()) }}{{ $l->quantity_cancelled ? ' (' . $l->quantity_cancelled . ' cancelled)' : '' }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($l->unit_cost / 100, 2) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums text-xs">{{ rtrim(rtrim(number_format($l->vat_rate, 2), '0'), '.') }}%</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $money($l->line_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($po->notes || $po->internal_notes || $po->close_reason)
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-1">
                @if($po->notes)<p><span class="text-xs font-semibold text-slate-500">Notes to supplier:</span> {{ $po->notes }}</p>@endif
                @if($po->internal_notes)<p><span class="text-xs font-semibold text-slate-500">Internal:</span> {{ $po->internal_notes }}</p>@endif
                @if($po->close_reason)<p><span class="text-xs font-semibold text-slate-500">{{ $s === 'cancelled' ? 'Cancelled' : 'Closed' }}:</span> {{ $po->close_reason }}</p>@endif
            </div>
        @endif

        {{-- Deliveries --}}
        @foreach($receipts as $r)
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-sm flex flex-wrap justify-between gap-2">
                    <span class="font-semibold text-slate-700">Delivery received {{ $r->received_on->format('d M Y') }} · receipt #{{ $r->id }}</span>
                    <span class="text-xs text-slate-500">into {{ $r->location?->name }} by {{ $r->receiver?->name }}{{ $r->supplier_invoice_number ? ' · invoice ' . $r->supplier_invoice_number : '' }}{{ $r->supplier_invoice_total !== null ? ' (' . $money($r->supplier_invoice_total) . ')' : '' }} · value at cost {{ $money($r->total_cost) }}</span>
                </div>
                <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
                    @foreach($r->lines as $rl)
                        <tr><td class="px-4 py-1.5">{{ $rl->item?->name }}</td><td class="px-4 py-1.5 font-mono text-xs">lot {{ $rl->lot_number }}</td>
                            <td class="px-4 py-1.5 text-xs">{{ $rl->expiry_date ? 'exp ' . $rl->expiry_date->format('d M Y') : 'no expiry' }}</td>
                            <td class="px-4 py-1.5 text-right tabular-nums">{{ number_format($rl->quantity) }} {{ $rl->unit_label ?? $rl->item?->unit }}</td>
                            <td class="px-4 py-1.5 text-right tabular-nums text-xs">@ {{ number_format($rl->unit_cost / 100, 2) }}</td>
                            <td class="px-4 py-1.5 text-xs text-slate-500">{{ $rl->note }}</td></tr>
                    @endforeach
                </tbody></table>
                @if($r->notes)<p class="px-4 py-2 text-xs text-slate-500">{{ $r->notes }}</p>@endif
            </div>
        @endforeach

        {{-- History --}}
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">History</div>
            <ol class="divide-y divide-slate-100">
                @foreach($po->events as $e)
                    <li class="px-4 py-2 text-sm flex gap-4">
                        <span class="w-36 shrink-0 text-xs text-slate-500">{{ $e->created_at->format('d M Y H:i') }}</span>
                        <div class="min-w-0">
                            <p><span class="font-medium">{{ $eventLabel[$e->action] ?? $e->action }}</span> by {{ $e->user?->name ?? 'System' }}
                                @if($e->to_status && $e->from_status !== $e->to_status)<span class="text-xs text-slate-500">· {{ \App\Models\Tenant\PurchaseOrder::STATUSES[$e->from_status] ?? $e->from_status }} → {{ \App\Models\Tenant\PurchaseOrder::STATUSES[$e->to_status] ?? $e->to_status }}</span>@endif</p>
                            @if($e->note)<p class="text-xs text-slate-600">{{ $e->note }}</p>@endif
                            @if(!empty($e->meta['price_changes']))
                                <p class="text-xs text-amber-700">Price changes: @foreach($e->meta['price_changes'] as $item => $pc){{ $item }} {{ number_format($pc['ordered'] / 100, 2) }} → {{ number_format($pc['invoiced'] / 100, 2) }}@if(!$loop->last); @endif @endforeach</p>
                            @endif
                            @if(!empty($e->meta['not_delivered']))
                                <p class="text-xs text-slate-500">Not delivered: @foreach($e->meta['not_delivered'] as $item => $q){{ $item }} ({{ $q }})@if(!$loop->last), @endif @endforeach</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</div>
