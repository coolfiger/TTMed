@php
    $in = 'w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
    $lbl = 'block text-xs font-medium text-slate-500 mb-1';
    $btn = 'text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2';
    $card = 'bg-white rounded-xl border border-slate-200';
@endphp
<div class="space-y-4 max-w-6xl">
    @include('livewire.tenant.inventory._flash')

    <div class="flex gap-1 border-b border-slate-200">
        @foreach(['items' => 'Items', 'locations' => 'Storage locations', 'suppliers' => 'Suppliers'] as $k => $v)
            <button wire:click="$set('section','{{ $k }}')" class="px-3 py-2 text-sm font-medium border-b-2 {{ $section === $k ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-700' }}">{{ $v }}</button>
        @endforeach
        @if(Auth::guard('tenant')->user()?->hasPermission('settings.manage'))
            <a href="{{ route('tenant.settings.inventory') }}" class="ml-auto self-center text-sm text-blue-700 hover:underline">Approval limits &amp; alert settings →</a>
        @endif
    </div>

    @if($section === 'items')
        @if($editing)
            <div class="{{ $card }} p-5 space-y-4">
                <div class="flex items-center justify-between"><p class="font-semibold text-slate-800">{{ $editId ? 'Edit item' : 'New item' }}</p><button wire:click="$set('editing', false)" class="text-slate-400 hover:text-slate-600">✕</button></div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <label><span class="{{ $lbl }}">Code</span><input wire:model="item.code" type="text" class="{{ $in }} uppercase" placeholder="e.g. AMOX-500"></label>
                    <label class="md:col-span-2"><span class="{{ $lbl }}">Name</span><input wire:model="item.name" type="text" class="{{ $in }}" placeholder="e.g. Amoxicillin 500mg capsules"></label>
                    <label><span class="{{ $lbl }}">Type</span><select wire:model.live="item.item_type" class="{{ $in }}">@foreach(\App\Models\Tenant\InventoryItem::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                    @if(in_array($item['item_type'] ?? '', ['medicine', 'vaccine']))
                        <label><span class="{{ $lbl }}">Generic name</span><input wire:model="item.generic_name" type="text" class="{{ $in }}"></label>
                        <label><span class="{{ $lbl }}">Strength</span><input wire:model="item.strength" type="text" class="{{ $in }}" placeholder="500mg, 10mg/ml"></label>
                        <label><span class="{{ $lbl }}">Form</span><input wire:model="item.dosage_form" type="text" class="{{ $in }}" placeholder="tablet, injection, syrup"></label>
                    @endif
                    <label><span class="{{ $lbl }}">Category</span><select wire:model="item.category_id" class="{{ $in }}"><option value="">—</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
                    <label><span class="{{ $lbl }}">…or new category</span><input wire:model="item.new_category" type="text" class="{{ $in }}"></label>
                    @if($editItem?->byBox())
                        <label><span class="{{ $lbl }}">Counted in</span><input value="{{ $editItem->unit }}" disabled class="{{ $in }} bg-slate-50"></label>
                        <label><span class="{{ $lbl }}">Pieces per {{ $editItem->unit }}</span><input wire:model="item.pieces_per_pack" type="number" min="1" class="{{ $in }}"></label>
                        <label><span class="{{ $lbl }}">Piece name</span><input wire:model="item.piece_unit" type="text" class="{{ $in }}"></label>
                    @else
                        <label><span class="{{ $lbl }}">Counting unit</span><input wire:model="item.unit" type="text" class="{{ $in }}" placeholder="tablet, ml, each, pair"></label>
                        <label><span class="{{ $lbl }}">Pack name</span><input wire:model="item.pack_unit" type="text" class="{{ $in }}" placeholder="box, bottle"></label>
                        <label><span class="{{ $lbl }}">Units per pack</span><input wire:model="item.pack_size" type="number" min="1" class="{{ $in }}"></label>
                    @endif
                    <label><span class="{{ $lbl }}">Cost per {{ $editItem?->byBox() ? $editItem->unit : 'unit' }}</span><input wire:model="item.unit_cost" type="text" inputmode="decimal" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Reorder level</span><input wire:model="item.reorder_level" type="number" min="0" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Reorder quantity</span><input wire:model="item.reorder_quantity" type="number" min="0" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Maximum (overstock above)</span><input wire:model="item.max_level" type="number" min="0" class="{{ $in }}" placeholder="Optional"></label>
                    <label><span class="{{ $lbl }}">Warn before expiry (days)</span><input wire:model="item.expiry_warn_days" type="number" min="7" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Storage</span><select wire:model="item.storage" class="{{ $in }}">@foreach(\App\Models\Tenant\InventoryItem::STORAGE as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                    <label><span class="{{ $lbl }}">Usual supplier</span><select wire:model="item.supplier_id" class="{{ $in }}"><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
                    <label><span class="{{ $lbl }}">Barcode</span><input wire:model="item.barcode" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Shift counting</span><select wire:model="item.count_group" class="{{ $in }}"><option value="topup">Usage from top-ups (cheap / bulk)</option><option value="shift">Count every shift (costly items)</option></select></label>
                </div>
                <div class="flex flex-wrap gap-5 text-sm text-slate-700">
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="item.track_expiry" class="rounded"> Track lot and expiry @if(in_array($item['item_type'] ?? '', ['medicine','vaccine','reagent']))<span class="text-xs text-slate-500">(always on for this type)</span>@endif</label>
                    <label class="flex items-center gap-2 {{ $canControlled ? '' : 'opacity-50' }}"><input type="checkbox" wire:model="item.is_controlled" @disabled(!$canControlled) class="rounded"> Controlled drug (Dangerous Drugs Act)</label>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="item.is_active" class="rounded"> Active</label>
                </div>
                <div class="flex gap-2"><button wire:click="saveItem" class="{{ $btn }}">Save item</button><button wire:click="$set('editing', false)" class="text-sm text-slate-500 px-3">Cancel</button></div>

                @if($editItem && in_array($editItem->item_type, \App\Models\Tenant\InventoryItem::BOXABLE_TYPES) && !$editItem->is_controlled)
                    <div class="rounded-xl border {{ $editItem->byBox() ? 'border-teal-200 bg-teal-50/50' : 'border-slate-200 bg-slate-50' }} p-4 space-y-2">
                        <p class="text-sm font-semibold text-slate-800">Tracking: {{ $editItem->byBox() ? 'by the ' . $editItem->unit : 'per ' . $editItem->unit }}</p>
                        @if($editItem->byBox())
                            <p class="text-xs text-slate-600">Stock is counted in whole {{ $editItem->unit }}es of {{ $editItem->pieces_per_pack }} {{ $editItem->pieceName() }}. Staff press "Open a {{ $editItem->unit }}" on the Stock screen; it comes out of stock and shows as in use until marked finished.</p>
                        @else
                            <p class="text-xs text-slate-600">Track by the box instead: stock is counted in whole boxes, staff open a box when they start one and mark it finished when it's empty. Nobody counts single pieces. Current stock is converted ({{ $editItem->pack_size > 1 ? $editItem->pack_size . ' ' . $editItem->unit . ' per ' . ($editItem->pack_unit ?: 'box') : 'set Units per pack first' }}); a part box left over is listed as in use.</p>
                        @endif
                        @if($boxBlockers)
                            <ul class="text-xs text-amber-800 list-disc pl-4">@foreach($boxBlockers as $b)<li>{{ $b }}</li>@endforeach</ul>
                        @else
                            <button wire:click="switchTracking('{{ $editItem->byBox() ? 'unit' : 'pack' }}')"
                                    wire:confirm="{{ $editItem->byBox() ? 'Switch back to counting single pieces? Stock will be multiplied by ' . $editItem->pieces_per_pack . '.' : 'Switch to tracking by the ' . ($editItem->pack_unit ?: 'box') . '? Stock will be divided by ' . $editItem->pack_size . '.' }}"
                                    class="text-sm font-semibold {{ $editItem->byBox() ? 'border border-slate-300 bg-white text-slate-700' : 'bg-teal-600 hover:bg-teal-700 text-white' }} rounded-lg px-4 py-2">
                                {{ $editItem->byBox() ? 'Switch back to counting single ' . $editItem->pieceName() : 'Track by the ' . ($editItem->pack_unit ?: 'box') }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <input wire:model.live.debounce.300ms="itemSearch" type="search" placeholder="Search items" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm w-64">
                <label class="flex items-center gap-1.5 text-sm text-slate-600"><input type="checkbox" wire:model.live="showInactive" class="rounded"> Show inactive</label>
                <div class="ml-auto flex items-center gap-3">
                    <label class="text-sm text-blue-700 hover:underline cursor-pointer">Upload catalogue (CSV)<input type="file" wire:model="file" accept=".csv,text/csv" class="hidden"></label>
                    <a href="{{ route('tenant.inventory.template', 'items') }}" class="text-xs text-slate-500 hover:underline">template</a>
                    <button wire:click="create" class="{{ $btn }}">Add item</button>
                </div>
            </div>
            @if($preview)
                <div class="{{ $card }} overflow-hidden {{ $preview['errors'] ? 'border-red-200' : 'border-emerald-200' }}">
                    <div class="px-4 py-2 text-sm {{ $preview['errors'] ? 'bg-red-50 text-red-800' : 'bg-emerald-50 text-emerald-800' }}">
                        {{ $preview['creates'] }} new, {{ $preview['updates'] }} updated{{ $preview['errors'] ? ', ' . count($preview['errors']) . ' row(s) with problems. Fix them and upload again.' : '.' }}
                    </div>
                    @if($preview['errors'])
                        <ul class="px-4 py-2 text-sm text-red-700 space-y-0.5">@foreach($preview['errors'] as $row => $e)<li>Row {{ $row }}: {{ $e }}</li>@endforeach</ul>
                    @else
                        <div class="px-4 py-3 flex items-center gap-3"><button wire:click="commitItems" class="{{ $btn }}">Save catalogue</button><button wire:click="$set('preview', null)" class="text-sm text-slate-500">Cancel</button></div>
                    @endif
                </div>
            @endif
            <div class="{{ $card }} overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-3 py-2">Code</th><th class="px-3 py-2">Name</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Unit</th>
                        <th class="px-3 py-2 text-right">Reorder</th><th class="px-3 py-2 text-right">Cost</th><th class="px-3 py-2"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($items as $i)
                            <tr class="{{ $i->is_active ? '' : 'opacity-50' }}">
                                <td class="px-3 py-1.5 font-mono text-xs">{{ $i->code }}</td>
                                <td class="px-3 py-1.5">{{ $i->displayName() }} @if($i->is_controlled)<span class="text-[10px] font-bold px-1 rounded bg-red-600 text-white">CD</span>@endif</td>
                                <td class="px-3 py-1.5 text-xs">{{ \App\Models\Tenant\InventoryItem::TYPES[$i->item_type] ?? $i->item_type }}</td>
                                <td class="px-3 py-1.5 text-xs">{{ $i->category?->name ?? '—' }}</td>
                                <td class="px-3 py-1.5 text-xs">@if($i->byBox())<span class="text-teal-700 font-medium">{{ $i->unit }}</span> ({{ $i->pieces_per_pack }} {{ $i->pieceName() }})@else{{ $i->unit }}{{ $i->pack_size > 1 ? ' (' . $i->pack_size . '/' . ($i->pack_unit ?: 'pack') . ')' : '' }}@endif</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $i->reorder_level }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number_format($i->unit_cost / 100, 2) }}</td>
                                <td class="px-3 py-1.5 text-right"><button wire:click="edit({{ $i->id }})" class="text-xs text-blue-700 hover:underline">Edit</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No items yet. Add one or upload your catalogue.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

    @elseif($section === 'locations')
        <div class="{{ $card }} p-4 grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <label><span class="{{ $lbl }}">Branch</span><select wire:model="loc.branch_id" class="{{ $in }}">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            <label><span class="{{ $lbl }}">Name</span><input wire:model="loc.name" type="text" placeholder="e.g. Treatment room 1, Vaccine fridge" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Type</span><select wire:model="loc.type" class="{{ $in }}">@foreach(\App\Models\Tenant\InventoryLocation::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
            <div class="flex gap-2"><button wire:click="saveLocation" class="{{ $btn }}">{{ $loc['id'] ? 'Save' : 'Add location' }}</button>@if($loc['id'])<button wire:click="editLocation" class="text-sm text-slate-500">Cancel</button>@endif</div>
        </div>
        <div class="{{ $card }} overflow-hidden">
            <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
                @foreach($locations as $l)
                    <tr class="{{ $l->is_active ? '' : 'opacity-50' }}">
                        <td class="px-4 py-2 font-medium">{{ $l->name }}</td><td class="px-4 py-2 text-xs">{{ $l->branch?->name }}</td>
                        <td class="px-4 py-2 text-xs">{{ \App\Models\Tenant\InventoryLocation::TYPES[$l->type] ?? $l->type }}</td>
                        <td class="px-4 py-2 text-right tabular-nums text-xs">{{ (int) $l->on_hand }} units held</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap"><button wire:click="editLocation({{ $l->id }})" class="text-xs text-blue-700 hover:underline">Edit</button>
                            <button wire:click="toggleLocation({{ $l->id }})" class="ml-2 text-xs text-slate-500 hover:underline">{{ $l->is_active ? 'Deactivate' : 'Activate' }}</button></td>
                    </tr>
                @endforeach
            </tbody></table>
        </div>

    @elseif($section === 'suppliers')
        @if(Auth::guard('tenant')->user()?->hasPermission('purchasing.view'))
            <div class="rounded-lg bg-blue-50 border border-blue-200 px-4 py-2.5 text-sm text-blue-900">Full supplier records (terms, VAT and BIR numbers, order history) are in <a href="{{ route('tenant.purchasing.suppliers.index') }}" class="font-semibold underline">Accounts → Suppliers</a>. The quick form below adds the basics.</div>
        @endif
        <div class="{{ $card }} p-4 grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <label><span class="{{ $lbl }}">Name</span><input wire:model="sup.name" type="text" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Contact person</span><input wire:model="sup.contact_name" type="text" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Phone</span><input wire:model="sup.phone" type="text" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Email</span><input wire:model="sup.email" type="email" class="{{ $in }}"></label>
            <label><span class="{{ $lbl }}">Address</span><input wire:model="sup.address" type="text" class="{{ $in }}"></label>
            <div class="flex gap-2"><button wire:click="saveSupplier" class="{{ $btn }}">{{ $sup['id'] ? 'Save' : 'Add supplier' }}</button>@if($sup['id'])<button wire:click="editSupplier" class="text-sm text-slate-500">Cancel</button>@endif</div>
        </div>
        <div class="{{ $card }} overflow-hidden">
            <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
                @forelse($suppliers as $s)
                    <tr class="{{ $s->is_active ? '' : 'opacity-50' }}"><td class="px-4 py-2 font-medium">{{ $s->name }}</td><td class="px-4 py-2 text-xs">{{ $s->contact_name }}</td><td class="px-4 py-2 text-xs">{{ $s->phone }}</td><td class="px-4 py-2 text-xs">{{ $s->email }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap"><button wire:click="editSupplier({{ $s->id }})" class="text-xs text-blue-700 hover:underline">Edit</button>
                            <button wire:click="toggleSupplier({{ $s->id }})" class="ml-2 text-xs text-slate-500 hover:underline">{{ $s->is_active ? 'Deactivate' : 'Activate' }}</button></td></tr>
                @empty
                    <tr><td class="px-4 py-6 text-center text-slate-500">No suppliers yet.</td></tr>
                @endforelse
            </tbody></table>
        </div>

    @endif
</div>
