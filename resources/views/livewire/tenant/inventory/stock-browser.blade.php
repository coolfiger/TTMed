@php
    $sel = 'rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
    $in = 'w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
    $lbl = 'block text-xs font-medium text-slate-500 mb-1';
    $btn = 'text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-3 py-1.5';
    $ghost = 'text-xs border border-slate-300 hover:bg-slate-50 rounded-lg px-2.5 py-1.5';
    $typeBadge = ['medicine' => 'bg-violet-100 text-violet-700', 'vaccine' => 'bg-teal-100 text-teal-700', 'consumable' => 'bg-slate-100 text-slate-600',
                  'reagent' => 'bg-amber-100 text-amber-700', 'equipment' => 'bg-sky-100 text-sky-700', 'other' => 'bg-slate-100 text-slate-600'];
@endphp
<div class="space-y-4">
    @include('livewire.tenant.inventory._flash')

    <div class="flex flex-wrap items-end gap-3">
        <label class="block flex-1 min-w-[220px]"><span class="{{ $lbl }}">Search</span>
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="Name, generic name, code or barcode" class="{{ $in }}" autofocus></label>
        <label class="block"><span class="{{ $lbl }}">Type</span>
            <select wire:model.live="type" class="{{ $sel }}"><option value="">All types</option>@foreach(\App\Models\Tenant\InventoryItem::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="block"><span class="{{ $lbl }}">Category</span>
            <select wire:model.live="category" class="{{ $sel }}"><option value="0">All</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
        <label class="block"><span class="{{ $lbl }}">Location</span>
            <select wire:model.live="locationId" class="{{ $sel }}"><option value="0">All locations</option>@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $branchId ? '' : ' · ' . $l->branch?->name }}</option>@endforeach</select></label>
        <label class="block"><span class="{{ $lbl }}">Show</span>
            <select wire:model.live="flag" class="{{ $sel }}">
                <option value="">Everything</option><option value="in_stock">In stock</option><option value="low">Low stock</option><option value="out">Out of stock</option>
                <option value="expiring">Expiring soon</option><option value="expired">Has expired stock</option><option value="controlled">Controlled drugs</option>
            </select></label>
    </div>

    <div class="flex gap-4 items-start">
        {{-- Item list --}}
        <div class="flex-1 min-w-0 bg-white rounded-xl border border-slate-200 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200">
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-3 py-2.5">Item</th><th class="px-3 py-2.5">Type</th>
                        <th class="px-3 py-2.5 text-right">On hand</th><th class="px-3 py-2.5">Next expiry</th><th class="px-3 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($items as $i)
                        <tr wire:key="it-{{ $i->id }}" wire:click="open({{ $i->id }})" class="cursor-pointer {{ $itemId === $i->id ? 'bg-blue-50' : 'hover:bg-slate-50' }}">
                            <td class="px-3 py-2">
                                <p class="font-medium text-slate-800">{{ $i->displayName() }} @if($i->is_controlled)<span class="ml-1 text-[10px] font-bold px-1.5 py-0.5 rounded bg-red-600 text-white" title="Controlled drug">CD</span>@endif</p>
                                <p class="text-xs text-slate-500">{{ $i->code }}{{ $i->generic_name ? ' · ' . $i->generic_name : '' }}{{ $i->category ? ' · ' . $i->category->name : '' }}</p>
                            </td>
                            <td class="px-3 py-2"><span class="text-[11px] font-medium px-2 py-0.5 rounded-full {{ $typeBadge[$i->item_type] ?? '' }}">{{ \App\Models\Tenant\InventoryItem::TYPES[$i->item_type] ?? $i->item_type }}</span></td>
                            <td class="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                                <span class="font-semibold text-slate-800">{{ number_format($i->usable_qty) }}</span> <span class="text-xs text-slate-500">{{ $i->unit }}</span>
                                @if($i->byBox())<p class="text-[11px] text-slate-400">{{ $i->pieces_per_pack }} {{ $i->pieceName() }} per {{ $i->unit }}{{ $i->in_use ? ' · +' . $i->in_use . ' in use' : '' }}</p>
                                @elseif($i->pack_size > 1 && $i->usable_qty)<p class="text-[11px] text-slate-400">≈ {{ floor($i->usable_qty / $i->pack_size) }} {{ $i->pack_unit ?: 'packs' }}</p>@endif
                            </td>
                            <td class="px-3 py-2 text-xs whitespace-nowrap {{ $i->expiring ? 'text-amber-700 font-medium' : 'text-slate-600' }}">{{ $i->next_expiry ? \Carbon\Carbon::parse($i->next_expiry)->format('d M Y') : '—' }}</td>
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap gap-1">
                                    @if($i->expired_qty)<span class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-red-100 text-red-700">{{ $i->expired_qty }} expired</span>@endif
                                    @if($i->usable_qty <= 0)<span class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-red-100 text-red-700">Out</span>
                                    @elseif($i->low)<span class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Low</span>@endif
                                    @if($i->expiring)<span class="text-[11px] font-semibold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Expiring</span>@endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500">No items match.@if($canManage) Add items in <button wire:click="$parent.show('setup')" class="text-blue-700 hover:underline">Setup</button>.@endif</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-3 py-2">{{ $items->links() }}</div>
        </div>

        {{-- Item detail --}}
        @if($detail)
            @php $it = $detail['item']; @endphp
            <div class="w-[480px] shrink-0 bg-white rounded-xl border border-slate-200 overflow-hidden sticky top-0">
                <div class="px-4 py-3 border-b border-slate-200 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-900">{{ $it->displayName() }} @if($it->is_controlled)<span class="ml-1 text-[10px] font-bold px-1.5 py-0.5 rounded bg-red-600 text-white">CONTROLLED</span>@endif</p>
                        <p class="text-xs text-slate-500">{{ $it->code }} · {{ \App\Models\Tenant\InventoryItem::TYPES[$it->item_type] ?? '' }}{{ $it->dosage_form ? ' · ' . $it->dosage_form : '' }} · {{ \App\Models\Tenant\InventoryItem::STORAGE[$it->storage] ?? '' }}</p>
                        <p class="text-xs text-slate-500">@if($it->byBox())<span class="font-semibold text-teal-700">Tracked by the {{ $it->unit }}</span> ({{ $it->pieces_per_pack }} {{ $it->pieceName() }} per {{ $it->unit }})@else Unit: {{ $it->unit }}@if($it->pack_size > 1) · {{ $it->pack_size }} per {{ $it->pack_unit ?: 'pack' }}@endif @endif · Reorder at {{ $it->reorder_level }} · Cost {{ number_format($it->unit_cost / 100, 2) }}/{{ $it->unit }}</p>
                    </div>
                    <button wire:click="close" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>

                <div class="px-4 py-2 border-b border-slate-100 flex flex-wrap gap-1.5">
                    @if($canCount && (!$it->is_controlled || $canControlled))
                        @if($it->byBox())
                            <button wire:click="startAction('open')" class="{{ $ghost }} border-teal-300 text-teal-800">Open a {{ $it->unit }}</button>
                        @else
                            <button wire:click="startAction('use')" class="{{ $ghost }}">Record use</button>
                        @endif
                        <button wire:click="startAction('move')" class="{{ $ghost }}">Move stock</button>
                    @endif
                    @if($canManage)
                        <button wire:click="startAction('levels')" class="{{ $ghost }}">Levels by location</button>
                        <button wire:click="editItem" class="{{ $ghost }}">Edit item</button>
                    @endif
                    @if($detail['pending'])<span class="text-xs text-blue-700 self-center">{{ $detail['pending'] }} adjustment awaiting approval</span>@endif
                </div>

                {{-- Action forms --}}
                @if($action === 'use')
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Record use (taken from the earliest-expiring batch)</p>
                        <div class="grid grid-cols-3 gap-2">
                            <label class="col-span-2"><span class="{{ $lbl }}">From</span><select wire:model="f.location" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></label>
                            <label><span class="{{ $lbl }}">Quantity ({{ $it->unit }})</span><input wire:model="f.qty" type="number" min="1" class="{{ $in }}"></label>
                        </div>
                        <label class="block"><span class="{{ $lbl }}">Used for</span><input wire:model="f.note" type="text" placeholder="e.g. dressing changes, Room 2" class="{{ $in }}"></label>
                        <div class="flex gap-2"><button wire:click="doUse" class="{{ $btn }}">Save</button><button wire:click="$set('action','')" class="text-xs text-slate-500">Cancel</button></div>
                    </div>
                @elseif($action === 'open')
                    <div class="px-4 py-3 bg-teal-50/60 border-b border-teal-200 space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Open a {{ $it->unit }}: it comes out of stock now and shows as in use until you mark it finished</p>
                        <div class="grid grid-cols-3 gap-2">
                            <label class="col-span-2"><span class="{{ $lbl }}">Take from</span><select wire:model="f.location" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $branchId ? '' : ' · ' . $l->branch?->name }}</option>@endforeach</select></label>
                            <label><span class="{{ $lbl }}">How many</span><input wire:model="f.qty" type="number" min="1" max="50" class="{{ $in }}"></label>
                        </div>
                        <label class="block"><span class="{{ $lbl }}">Where it's being used (optional)</span><input wire:model="f.note" type="text" placeholder="e.g. Room 2 dressing trolley" class="{{ $in }}"></label>
                        <div class="flex gap-2"><button wire:click="doOpen" class="{{ $btn }}">Open</button><button wire:click="$set('action','')" class="text-xs text-slate-500">Cancel</button></div>
                    </div>
                @elseif($action === 'move')
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Move stock (earliest expiry goes first; expired stock never moves)</p>
                        <div class="grid grid-cols-2 gap-2">
                            <label><span class="{{ $lbl }}">From</span><select wire:model="f.from" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $branchId ? '' : ' · ' . $l->branch?->name }}</option>@endforeach</select></label>
                            <label><span class="{{ $lbl }}">To</span><select wire:model="f.to" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $branchId ? '' : ' · ' . $l->branch?->name }}</option>@endforeach</select></label>
                            <label><span class="{{ $lbl }}">Quantity ({{ $it->unit }})</span><input wire:model="f.qty" type="number" min="1" class="{{ $in }}"></label>
                            <label><span class="{{ $lbl }}">Note (optional)</span><input wire:model="f.note" type="text" class="{{ $in }}"></label>
                        </div>
                        <div class="flex gap-2"><button wire:click="doMove" class="{{ $btn }}">Move</button><button wire:click="$set('action','')" class="text-xs text-slate-500">Cancel</button></div>
                    </div>
                @elseif($action === 'adjust')
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Adjust or write off a batch</p>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="col-span-2"><span class="{{ $lbl }}">Batch and location</span>
                                <select wire:model="f.stock_id" class="{{ $in }}">@foreach($detail['stock'] as $s)<option value="{{ $s->id }}">Lot {{ $s->batch->lot_number }} · {{ $s->location->name }} · {{ $s->quantity }} {{ $it->unit }}</option>@endforeach</select></label>
                            <label><span class="{{ $lbl }}">Type</span>
                                <select wire:model.live="f.kind" class="{{ $in }}"><option value="adjust">Adjustment</option><option value="write_off">Write-off (remove)</option></select></label>
                            @if(($f['kind'] ?? '') === 'adjust')
                                <label><span class="{{ $lbl }}">Direction</span><select wire:model="f.direction" class="{{ $in }}"><option value="down">Reduce</option><option value="up">Increase</option></select></label>
                            @endif
                            <label><span class="{{ $lbl }}">Quantity ({{ $it->unit }})</span><input wire:model="f.qty" type="number" min="1" class="{{ $in }}"></label>
                            <label><span class="{{ $lbl }}">Reason</span><select wire:model="f.reason" class="{{ $in }}">@foreach(\App\Models\Tenant\InventoryAdjustment::REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                            @if(($f['kind'] ?? '') === 'write_off')
                                <label><span class="{{ $lbl }}">Disposal{{ in_array($it->item_type, ['medicine','vaccine']) ? ' (required)' : '' }}</span>
                                    <select wire:model="f.disposal" class="{{ $in }}"><option value="">—</option>@foreach(\App\Models\Tenant\InventoryAdjustment::DISPOSAL as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                                <label><span class="{{ $lbl }}">Witness</span><input wire:model="f.witness" type="text" class="{{ $in }}"></label>
                            @endif
                            <label class="col-span-2"><span class="{{ $lbl }}">Notes</span><input wire:model="f.note" type="text" class="{{ $in }}"></label>
                        </div>
                        <p class="text-[11px] text-slate-500">{{ $canManage && !$it->is_controlled ? 'Changes worth more than the approval limit wait for a second inventory master.' : 'This goes to an inventory master for approval before stock changes.' }}</p>
                        <div class="flex gap-2"><button wire:click="doAdjust" class="{{ $btn }}">Submit</button><button wire:click="$set('action','')" class="text-xs text-slate-500">Cancel</button></div>
                    </div>
                @elseif($action === 'levels')
                    <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 space-y-2">
                        <p class="text-xs font-semibold text-slate-700">Minimum (top-up / reorder below) and maximum (par; overstock above) per location</p>
                        @foreach($locs as $l)
                            <div class="grid grid-cols-5 gap-2 items-center" wire:key="lv-{{ $l->id }}">
                                <span class="col-span-3 text-sm text-slate-700 truncate">{{ $l->name }}{{ $branchId ? '' : ' · ' . $l->branch?->name }}</span>
                                <input wire:model="levels.{{ $l->id }}.min" type="number" min="0" placeholder="Min" class="{{ $in }}">
                                <input wire:model="levels.{{ $l->id }}.max" type="number" min="0" placeholder="Max" class="{{ $in }}">
                            </div>
                        @endforeach
                        <div class="flex gap-2"><button wire:click="saveLevels" class="{{ $btn }}">Save levels</button><button wire:click="$set('action','')" class="text-xs text-slate-500">Cancel</button></div>
                    </div>
                @endif

                {{-- Batches --}}
                <div class="px-4 py-3">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Batches</p>
                    @forelse($detail['stock'] as $s)
                        @php $b = $s->batch; $expired = $b->isExpired(); $soon = !$expired && $b->expiry_date && $b->expiry_date->lte(now()->addDays($it->expiry_warn_days ?: 90)); @endphp
                        <div class="flex items-center justify-between gap-2 py-1.5 border-b border-slate-50 last:border-0" wire:key="st-{{ $s->id }}">
                            <div class="min-w-0">
                                <p class="text-sm text-slate-800">Lot <span class="font-mono">{{ $b->lot_number }}</span>
                                    @if($b->status !== 'active')<span class="ml-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-800 text-white uppercase">{{ $b->status }}</span>@endif</p>
                                <p class="text-xs {{ $expired ? 'text-red-700 font-semibold' : ($soon ? 'text-amber-700' : 'text-slate-500') }}">
                                    {{ $b->expiry_date ? ($expired ? 'Expired ' : 'Expires ') . $b->expiry_date->format('d M Y') : 'No expiry' }} · {{ $s->location->name }}{{ $branchId ? '' : ' · ' . $s->location->branch?->name }}</p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-sm font-semibold tabular-nums">{{ number_format($s->quantity) }}</span>
                                @if($canCount && (!$it->is_controlled || $canControlled))
                                    <button wire:click="startAction('adjust', {{ $s->id }})" class="text-[11px] text-slate-500 hover:text-blue-700" title="Adjust or write off">Adjust</button>
                                @endif
                                @if($canManage && (!$it->is_controlled || $canControlled))
                                    @if($b->status === 'active')
                                        <button wire:click="setBatchStatus({{ $b->id }}, 'quarantined')" wire:confirm="Block lot {{ $b->lot_number }} from use?" class="text-[11px] text-slate-500 hover:text-red-700">Block</button>
                                    @else
                                        <button wire:click="setBatchStatus({{ $b->id }}, 'active')" class="text-[11px] text-slate-500 hover:text-emerald-700">Release</button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No stock here.</p>
                    @endforelse
                </div>

                {{-- Boxes in use --}}
                @if($it->byBox())
                    <div class="px-4 py-3 border-t border-slate-100">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">In use ({{ $detail['open']->count() }} open)</p>
                        @forelse($detail['open'] as $op)
                            <div class="flex items-center justify-between gap-2 py-1 text-sm" wire:key="op-{{ $op->id }}">
                                <div class="min-w-0">
                                    <p class="text-slate-700">{{ $op->location?->name }} · lot <span class="font-mono text-xs">{{ $op->batch?->lot_number }}</span></p>
                                    <p class="text-xs text-slate-400 truncate">Opened {{ $op->opened_at->format('d M') }} ({{ $op->opened_at->diffForHumans(null, true) }}) by {{ $op->opener?->name ?? '—' }}{{ $op->note ? ' · ' . $op->note : '' }}</p>
                                </div>
                                @if($canCount)<button wire:click="finishBox({{ $op->id }})" class="text-xs border border-slate-300 hover:bg-slate-50 rounded-lg px-2 py-1 shrink-0">Finished</button>@endif
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">No open {{ $it->unit }}es.</p>
                        @endforelse
                        @if($detail['lifespan'])
                            <p class="mt-2 text-xs text-slate-500">A {{ $it->unit }} usually lasts: @foreach($detail['lifespan'] as $ls){{ $ls['days'] }} days in {{ $ls['location'] }}@if(!$loop->last); @endif @endforeach</p>
                        @endif
                    </div>
                @endif

                {{-- Recent movements --}}
                <div class="px-4 py-3 border-t border-slate-100">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-2">Recent movements</p>
                    @forelse($detail['movements'] as $m)
                        <div class="flex items-start justify-between gap-2 py-1 text-xs">
                            <div class="min-w-0">
                                <p class="text-slate-700">{{ \App\Models\Tenant\InventoryMovement::TYPES[$m->type] ?? $m->type }} · {{ $m->location?->name }} · lot {{ $m->batch?->lot_number }}</p>
                                <p class="text-slate-400 truncate">{{ $m->created_at->format('d M H:i') }} · {{ $m->performer?->name ?? 'System' }}{{ $m->reason ? ' · ' . $m->reason : '' }}</p>
                            </div>
                            <span class="font-semibold tabular-nums {{ $m->quantity < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No movements yet.</p>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</div>
