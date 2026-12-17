@php
    $money = fn ($c) => '$' . number_format($c / 100, 2);
    $in = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="bg-white rounded-xl border border-slate-200" data-visit-charges>
    <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 rounded-t-xl flex items-center justify-between gap-2">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-600">Visit Charges</p>
            <p class="text-[11px] text-slate-400">Everything given or used. It goes on the bill at checkout.</p>
        </div>
        <p class="text-sm font-bold text-slate-800" data-charges-total>{{ $money($total) }}</p>
    </div>

    @if($notice)
        <div class="mx-4 mt-3 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs text-emerald-800 flex justify-between gap-2">
            <span>{{ $notice }}</span><button type="button" wire:click="$set('notice','')" class="text-emerald-600">&times;</button>
        </div>
    @endif
    @if($error)
        <div class="mx-4 mt-3 rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-xs text-red-700" data-charge-error>{{ $error }}</div>
    @endif

    {{-- The sheet --}}
    <div class="divide-y divide-slate-100">
        @forelse($sheet as $c)
            @php $billedFinal = $c->invoice && !$c->invoice->isDraft(); @endphp
            <div class="px-4 py-2.5" wire:key="charge-{{ $c->id }}">
                <div class="flex items-start gap-2">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-slate-800">{{ $c->description }}</p>
                        <p class="text-[11px] text-slate-400">
                            @if($c->source === 'procedure')From recorded procedure · @endif{{ $c->addedBy?->name ?? 'Staff' }} · {{ $c->created_at?->format('g:i A') }}
                            @if($c->notes) · {{ $c->notes }} @endif
                            @if($billedFinal) · <span class="text-emerald-600">on bill {{ $c->invoice->invoice_number }}</span> @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-1 flex-shrink-0">
                        @if(!$billedFinal && $canCharge)
                            <button type="button" wire:click="setQty({{ $c->id }}, {{ $c->quantity - 1 }})" @disabled($c->quantity <= 1) class="w-6 h-6 rounded border border-slate-200 text-slate-500 disabled:opacity-30">−</button>
                        @endif
                        <span class="text-xs text-slate-600 w-8 text-center">×{{ $c->quantity }}</span>
                        @if(!$billedFinal && $canCharge)
                            <button type="button" wire:click="setQty({{ $c->id }}, {{ $c->quantity + 1 }})" class="w-6 h-6 rounded border border-slate-200 text-slate-500">+</button>
                        @endif
                        <span class="text-sm font-semibold text-slate-800 w-20 text-right">{{ $money($c->lineTotal()) }}</span>
                    </div>
                </div>

                @foreach($c->addons as $a)
                    @php $aFinal = $a->invoice && !$a->invoice->isDraft(); @endphp
                    <div class="flex items-center gap-2 mt-1.5 pl-4 border-l-2 border-blue-100" wire:key="charge-{{ $a->id }}">
                        <p class="flex-1 min-w-0 text-xs text-slate-600">+ {{ $a->description }}
                            @if($a->source !== $c->source || $a->added_by !== $c->added_by)<span class="text-slate-400"> · {{ $a->addedBy?->name }} {{ $a->created_at?->format('g:i A') }}</span>@endif
                        </p>
                        @if(!$aFinal && $canCharge)
                            <button type="button" wire:click="setQty({{ $a->id }}, {{ $a->quantity - 1 }})" @disabled($a->quantity <= 1) class="w-5 h-5 rounded border border-slate-200 text-slate-500 text-xs disabled:opacity-30">−</button>
                        @endif
                        <span class="text-[11px] text-slate-500 w-8 text-center">×{{ $a->quantity }}</span>
                        @if(!$aFinal && $canCharge)
                            <button type="button" wire:click="setQty({{ $a->id }}, {{ $a->quantity + 1 }})" class="w-5 h-5 rounded border border-slate-200 text-slate-500 text-xs">+</button>
                        @endif
                        <span class="text-xs text-slate-700 w-20 text-right">{{ $money($a->lineTotal()) }}</span>
                        @if(!$aFinal && ($canBill || $a->added_by === $me->id))
                            <button type="button" wire:click="startVoid({{ $a->id }})" class="text-slate-300 hover:text-red-500 text-sm" title="Remove">&times;</button>
                        @endif
                    </div>
                @endforeach

                <div class="flex gap-3 mt-1.5">
                    @if($canCharge)
                        <button type="button" wire:click="addTo({{ $c->id }})" class="text-[11px] font-semibold text-blue-600 hover:text-blue-800" data-add-to="{{ $c->id }}">+ Add to this</button>
                    @endif
                    @if(!$billedFinal && ($canBill || $c->added_by === $me->id))
                        <button type="button" wire:click="startVoid({{ $c->id }})" class="text-[11px] text-slate-400 hover:text-red-600">Remove</button>
                    @endif
                </div>

                @if($voidingId && in_array($voidingId, array_merge([$c->id], $c->addons->pluck('id')->all())))
                    <div class="mt-2 flex gap-2">
                        <input type="text" wire:model="voidReason" placeholder="Reason (e.g. entered in error, not given)" class="{{ $in }} !py-1.5 !text-xs">
                        <button type="button" wire:click="confirmVoid" class="px-3 rounded-lg bg-red-600 text-white text-xs font-semibold">Remove</button>
                        <button type="button" wire:click="cancel" class="px-2 text-xs text-slate-500">Keep</button>
                    </div>
                @endif
            </div>
        @empty
            <p class="px-4 py-4 text-xs text-slate-400">Nothing charged yet. The consultation fee is added at checkout if nothing else is.</p>
        @endforelse
    </div>

    {{-- Add --}}
    @if($canCharge)
    <div class="p-4 border-t border-slate-100 bg-slate-50/60 rounded-b-xl space-y-3">
        @if($parent)
            <div class="flex items-center justify-between text-xs">
                <p class="text-blue-700 font-semibold">Adding to: {{ $parent->description }}</p>
                <button type="button" wire:click="cancel" class="text-slate-500">Cancel</button>
            </div>
            @if(!$picked && $parent->service && $parent->service->addons->isNotEmpty())
                <div class="flex flex-wrap gap-1.5">
                    @foreach($parent->service->addons as $a)
                        @if($a->addon && $a->addon->is_active)
                            <button type="button" wire:click="pick({{ $a->addon_service_id }})" class="px-2.5 py-1 rounded-full border border-blue-200 bg-white text-xs text-blue-700 hover:bg-blue-50">
                                {{ $a->addon->name }} <span class="text-slate-400">{{ $money($a->addon->price) }}</span>
                            </button>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif

        @if(!$picked)
            <div class="relative">
                <input type="text" wire:model.live.debounce.250ms="search" placeholder="{{ $parent ? 'Or search any item…' : 'Add a charge: search IV, injection, dressing, nebulizer…' }}" class="{{ $in }}" data-charge-search autocomplete="off">
                @if($results->isNotEmpty())
                    <div class="absolute z-30 mt-1 w-full max-h-72 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                        @foreach($results as $r)
                            <button type="button" wire:click="pick({{ $r->id }})" class="w-full text-left px-3 py-2 hover:bg-blue-50 flex justify-between gap-3 border-b border-slate-50 last:border-0" data-charge-result="{{ $r->code }}">
                                <span class="text-sm text-slate-800">{{ $r->name }} <span class="text-[11px] text-slate-400">{{ $r->code }}{{ $r->unit_label ? ' · per ' . $r->unit_label : '' }}</span></span>
                                <span class="text-sm text-slate-600 flex-shrink-0">{{ $money($r->price) }}</span>
                            </button>
                        @endforeach
                    </div>
                @elseif(mb_strlen(trim($search)) >= 2)
                    <p class="text-[11px] text-slate-400 mt-1">No price-list item matches. An administrator can add it under Billing → Services.</p>
                @endif
            </div>
        @else
            <div class="rounded-lg border border-blue-200 bg-white p-3 space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $picked->name }}</p>
                        <p class="text-[11px] text-slate-400">{{ $money($picked->price) }}{{ $picked->unit_label ? ' per ' . $picked->unit_label : ' each' }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="text-xs text-slate-500">Qty</label>
                        <input type="number" min="1" max="99" wire:model="quantity" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-sm" data-charge-qty>
                    </div>
                </div>

                @if(!$parent && $picked->addons->isNotEmpty())
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">Add-ons</p>
                        <div class="space-y-1">
                            @foreach($picked->addons as $a)
                                @if($a->addon && $a->addon->is_active)
                                    <label class="flex items-center gap-2 text-sm text-slate-700 cursor-pointer" wire:key="addon-{{ $a->id }}">
                                        <input type="checkbox" wire:click="toggleAddon({{ $a->addon_service_id }})" @checked(isset($addonQty[$a->addon_service_id])) class="rounded border-slate-300 text-blue-600" data-addon="{{ $a->addon->code }}">
                                        <span class="flex-1">{{ $a->addon->name }} @if($a->auto_add)<span class="text-[10px] text-slate-400">(usually included)</span>@endif</span>
                                        @if(isset($addonQty[$a->addon_service_id]))
                                            <input type="number" min="1" max="99" wire:model="addonQty.{{ $a->addon_service_id }}" class="w-14 rounded border border-slate-300 px-1.5 py-0.5 text-xs">
                                        @endif
                                        <span class="text-xs text-slate-500 w-16 text-right">{{ $money($a->addon->price) }}</span>
                                    </label>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endif

                <input type="text" wire:model="notes" maxlength="255" placeholder="Note (optional), e.g. rate, site, batch" class="{{ $in }} !py-1.5 !text-xs">
                <div class="flex gap-2">
                    <button type="button" wire:click="save" class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700" data-charge-save>Add charge</button>
                    <button type="button" wire:click="cancel" class="px-3 py-2 text-sm text-slate-500">Cancel</button>
                </div>
            </div>
        @endif
    </div>
    @endif
</div>
