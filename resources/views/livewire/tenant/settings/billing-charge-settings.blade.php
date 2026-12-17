<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Automatic Charges</h1>
            <p class="text-xs mt-0.5 opacity-50">What is charged when a doctor or nurse records a procedure</p>
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5">
        <form wire:submit="save" class="max-w-3xl space-y-5">
            @if($saved)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $saved }}</div>@endif
            @if($errors->any())<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>@endif

            <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
                <p class="text-sm text-slate-600">When a procedure of this kind is recorded, the chosen item is added to the visit's charges automatically, with its usual add-ons. Staff can change the quantity, add extras or remove it. Leave a row on "No automatic charge" to charge it by hand.</p>
                <div class="divide-y divide-slate-100">
                    @foreach($types as $t => $label)
                        <div class="flex items-center gap-4 py-2.5" wire:key="map-{{ $t }}">
                            <p class="w-44 text-sm font-medium text-slate-700">{{ $label }}</p>
                            <select wire:model="map.{{ $t }}" class="flex-1 min-w-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm" data-map="{{ $t }}">
                                <option value="">No automatic charge</option>
                                @foreach($services as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->code }}) · ${{ number_format($s->price / 100, 2) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
            @if(auth()->guard('tenant')->user()?->hasPermission('services.manage'))
            <div class="bg-white rounded-xl border border-slate-200 p-5 flex items-start justify-between gap-4">
                <div>
                    <p class="font-semibold text-slate-800 text-sm">Starting from scratch?</p>
                    <p class="text-xs text-slate-500 mt-0.5">Load example items: IV therapy with fluids, vitamins, pain relief and anti-nausea as add-ons, cannula and giving set, common injections, nebules and observation time. Prices are placeholders to change.</p>
                </div>
                <button type="button" wire:click="loadExamples" wire:confirm="Add the example items to your price list?" class="flex-shrink-0 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100">Load example items</button>
            </div>
            @endif
            <div class="flex items-center gap-3">
                <button type="submit" class="btn btn-primary">Save</button>
                <a href="{{ route('tenant.services.index') }}" class="text-sm text-blue-600 hover:underline">Edit the price list and add-ons</a>
            </div>
        </form>
    </div>
</div>
