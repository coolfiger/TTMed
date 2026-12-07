@php
    $in = 'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm';
    $lbl = 'block text-xs font-medium text-slate-500 mb-1';
    $err = fn ($k) => $errors->first('f.' . $k);
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">{{ $supplierId ? 'Edit supplier' : 'New supplier' }}</h1>
            <p class="text-xs mt-0.5 opacity-50">Supplier details used on purchase orders</p>
        </div>
        <a href="{{ $supplierId ? route('tenant.purchasing.suppliers.show', $supplierId) : route('tenant.purchasing.suppliers.index') }}" class="text-sm opacity-80 hover:opacity-100">Cancel</a>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5">
        <form wire:submit="save" class="max-w-4xl space-y-5">
            @if($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>@endif
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <div class="flex items-center justify-between"><p class="text-sm font-semibold text-slate-700">Company</p>
                    <p class="text-xs text-slate-500">Supplier no. <span class="font-mono font-semibold text-slate-700">{{ $supplierNumber ?? 'assigned automatically when saved' }}</span></p></div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <label class="md:col-span-2"><span class="{{ $lbl }}">Name *</span><input wire:model="f.name" type="text" class="{{ $in }}">@if($err('name'))<span class="text-xs text-red-600">{{ $err('name') }}</span>@endif</label>
                    <label><span class="{{ $lbl }}">Your own code (optional)</span><input wire:model="f.code" type="text" class="{{ $in }} uppercase" placeholder="e.g. ISLPH">@if($err('code'))<span class="text-xs text-red-600">{{ $err('code') }}</span>@endif</label>
                    <label class="md:col-span-2"><span class="{{ $lbl }}">Address</span><input wire:model="f.address" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">City / town</span><input wire:model="f.city" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">VAT registration no.</span><input wire:model="f.vat_number" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">BIR file no.</span><input wire:model="f.bir_number" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Website</span><input wire:model="f.website" type="url" class="{{ $in }}" placeholder="https://">@if($err('website'))<span class="text-xs text-red-600">{{ $err('website') }}</span>@endif</label>
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <p class="text-sm font-semibold text-slate-700">Contact</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <label><span class="{{ $lbl }}">Contact person</span><input wire:model="f.contact_name" type="text" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Phone</span><input wire:model="f.phone" type="tel" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Email</span><input wire:model="f.email" type="email" class="{{ $in }}">@if($err('email'))<span class="text-xs text-red-600">{{ $err('email') }}</span>@endif</label>
                    <label><span class="{{ $lbl }}">Email for purchase orders</span><input wire:model="f.order_email" type="email" class="{{ $in }}" placeholder="orders@…">@if($err('order_email'))<span class="text-xs text-red-600">{{ $err('order_email') }}</span>@endif</label>
                </div>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <p class="text-sm font-semibold text-slate-700">Terms</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <label><span class="{{ $lbl }}">Payment terms (days)</span><input wire:model="f.payment_terms_days" type="number" min="0" class="{{ $in }}"><span class="text-xs text-slate-400">0 = cash on delivery</span></label>
                    <label><span class="{{ $lbl }}">Usual delivery time (days)</span><input wire:model="f.lead_time_days" type="number" min="0" class="{{ $in }}"></label>
                    <label><span class="{{ $lbl }}">Our account number with them</span><input wire:model="f.account_number" type="text" class="{{ $in }}"></label>
                    <label class="md:col-span-3"><span class="{{ $lbl }}">Notes</span><textarea wire:model="f.notes" rows="2" class="{{ $in }}"></textarea></label>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="f.is_active" class="rounded"> Active (can be chosen on new orders)</label>
            </div>
            <button type="submit" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-5 py-2">Save supplier</button>
        </form>
    </div>
</div>
