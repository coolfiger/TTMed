@php
    $in = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm';
    $lbl = 'block text-sm font-medium text-slate-700';
    $hint = 'block text-xs text-slate-500 mt-1';
    $card = 'bg-white rounded-xl border border-slate-200 p-5 space-y-4';
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Inventory &amp; Purchasing</h1>
            <p class="text-xs mt-0.5 opacity-50">Approval limits, stock alerts, VAT and purchase order settings for this centre</p>
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5">
        <form wire:submit="save" class="max-w-3xl space-y-5">
            @if($saved)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $saved }}</div>@endif
            @if($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>@endif

            <div class="{{ $card }}">
                <p class="font-semibold text-slate-800">Approvals</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <label><span class="{{ $lbl }}">Purchase order approval limit (TTD)</span><input wire:model="f.po_limit" type="text" inputmode="decimal" class="{{ $in }} mt-1">
                        <span class="{{ $hint }}">Orders up to this total are approved when submitted. Larger orders need a second person with approval rights.</span></label>
                    <label><span class="{{ $lbl }}">Stock adjustment approval limit (TTD)</span><input wire:model="f.inv_limit" type="text" inputmode="decimal" class="{{ $in }} mt-1">
                        <span class="{{ $hint }}">Adjustments, write-offs and stock-take differences worth more than this need a second inventory master. Controlled drugs always do.</span></label>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 pt-2 border-t border-slate-100">
                    @foreach($approvers as $slug => [$title, $people])
                        <div>
                            <div class="flex items-baseline justify-between gap-2 mt-3">
                                <p class="text-xs font-semibold text-slate-600">Who can {{ strtolower($title) }}</p>
                                @if($canManageUsers)<a href="{{ route('tenant.users.index', ['can' => $slug]) }}" class="text-xs text-blue-600 hover:text-blue-800">Manage →</a>@endif
                            </div>
                            <ul class="mt-1.5 divide-y divide-slate-100 rounded-lg border border-slate-200">
                                @forelse($people as $row)
                                    <li class="flex items-center justify-between gap-2 px-3 py-1.5 text-sm">
                                        @if($canManageUsers)<a href="{{ route('tenant.users.edit', $row['user']->id) }}" class="text-slate-800 hover:text-blue-700">{{ $row['user']->name }}</a>@else<span class="text-slate-800">{{ $row['user']->name }}</span>@endif
                                        <span class="text-[11px] text-slate-500 text-right">{{ implode(', ', $row['via']) }}</span>
                                    </li>
                                @empty
                                    <li class="px-3 py-2 text-sm text-amber-700">Nobody active has this permission.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endforeach
                </div>
                <p class="{{ $hint }}">Nobody can approve an order or adjustment they raised themselves. To add someone, give them a role with this permission or add the permission to their user.</p>
            </div>

            <div class="{{ $card }}">
                <p class="font-semibold text-slate-800">Stock alerts</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <label><span class="{{ $lbl }}">Slow-moving after (days without use)</span><input wire:model="f.slow_days" type="number" min="14" class="{{ $in }} mt-1"></label>
                    <label><span class="{{ $lbl }}">Dead stock after (days without use)</span><input wire:model="f.dead_days" type="number" min="30" class="{{ $in }} mt-1"></label>
                    <label><span class="{{ $lbl }}">Overstock above (months of use on hand)</span><input wire:model="f.overstock_months" type="number" min="1" class="{{ $in }} mt-1"></label>
                    <label><span class="{{ $lbl }}">Expiry warning for new items (days)</span><input wire:model="f.expiry_warn" type="number" min="7" class="{{ $in }} mt-1">
                        <span class="{{ $hint }}">Each item can override this in Inventory → Setup.</span></label>
                </div>
            </div>

            <div class="{{ $card }}">
                <p class="font-semibold text-slate-800">VAT on purchases</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <label><span class="{{ $lbl }}">Standard rate (%)</span><input wire:model="f.vat_standard" type="text" inputmode="decimal" class="{{ $in }} mt-1">
                        <span class="{{ $hint }}">Default for consumables, equipment and other items.</span></label>
                    <label><span class="{{ $lbl }}">Medicines and vaccines (%)</span><input wire:model="f.vat_medicine" type="text" inputmode="decimal" class="{{ $in }} mt-1">
                        <span class="{{ $hint }}">Confirm with your accountant which of your purchases are zero-rated.</span></label>
                </div>
                <p class="text-xs text-slate-500">These are only defaults on new order lines; staff can change the rate on any line. Existing orders keep the rates they were raised with.</p>
            </div>

            <div class="{{ $card }}">
                <p class="font-semibold text-slate-800">Purchase orders</p>
                <div class="grid md:grid-cols-2 gap-4">
                <label class="block"><span class="{{ $lbl }}">Order number prefix</span><input wire:model="f.po_prefix" type="text" maxlength="8" class="{{ $in }} mt-1 uppercase">
                    <span class="{{ $hint }}">e.g. PO gives PO-000123. Numbering continues from the last order.</span></label>
                <label class="block"><span class="{{ $lbl }}">Supplier number prefix</span><input wire:model="f.supplier_prefix" type="text" maxlength="8" class="{{ $in }} mt-1 uppercase">
                    <span class="{{ $hint }}">e.g. SUP gives SUP-00042. Applies to new suppliers; existing numbers never change.</span></label>
                </div>
                <label class="block"><span class="{{ $lbl }}">Note printed on every purchase order</span><textarea wire:model="f.po_footer" rows="3" class="{{ $in }} mt-1"></textarea></label>
            </div>

            <button type="submit" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-5 py-2">Save settings</button>
        </form>
    </div>
</div>
