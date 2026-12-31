@php $money = fn ($c) => 'TT$' . number_format($c / 100, 2); @endphp
<div class="space-y-4" data-order-labs>
    <div class="flex items-center justify-between gap-3">
        <p class="text-sm font-semibold text-slate-800">Order labs for {{ $patient?->first_name }} {{ $patient?->last_name }} <span class="font-normal text-slate-500">{{ $patient?->patient_number }}</span></p>
    </div>

    @if($placed)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-sm text-emerald-800 flex flex-wrap items-center gap-3" data-lab-placed>
            <span>Lab order {{ $placed }}.</span>
            @if($placedOrderId && $canCollect)
                <button type="button" wire:click="collectNow" class="rounded-md bg-emerald-600 px-3 py-1 text-xs font-semibold text-white hover:bg-emerald-700" data-collect-now>Specimen taken now</button>
            @endif
        </div>
    @endif
    @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700" data-lab-error>{{ $error }}</div>@endif

    <div>
        <input type="search" wire:model.live.debounce.250ms="search" placeholder="Search tests: HbA1c, lipid, dengue, urinalysis…" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none" data-lab-search>
        @if($tests->isNotEmpty())
            <ul class="mt-2 max-h-56 overflow-y-auto rounded-lg border border-slate-200 divide-y divide-slate-100 bg-white">
                @foreach($tests as $t)
                    <li wire:key="t-{{ $t->id }}">
                        <button type="button" wire:click="toggleTest({{ $t->id }})" class="w-full flex items-center justify-between gap-2 px-3 py-1.5 text-left text-sm hover:bg-slate-50 {{ in_array($t->id, $testIds) ? 'bg-blue-50' : '' }}" data-lab-test="{{ $t->code }}">
                            <span class="min-w-0"><span class="text-slate-800">{{ $t->name }}</span>
                                <span class="ml-1 text-[11px] text-slate-400">{{ $t->specimen_type }}@if($t->fasting) · fasting @endif</span></span>
                            <span class="shrink-0 text-xs {{ $t->service?->price ? 'text-slate-600' : 'text-amber-700' }}">{{ $t->service?->price ? $money($t->service->price) : 'price not set' }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div>
        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 mb-1.5">Panels</p>
        <div class="flex flex-wrap gap-1.5">
            @foreach($panels as $p)
                <button type="button" wire:click="togglePanel({{ $p->id }})" wire:key="p-{{ $p->id }}" data-lab-panel="{{ $p->code }}"
                        class="rounded-full border px-2.5 py-1 text-xs {{ in_array($p->id, $panelIds) ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50' }}">{{ $p->name }}</button>
            @endforeach
        </div>
    </div>

    @if($chosen->isNotEmpty())
        <div class="rounded-lg border border-slate-200 overflow-hidden" data-lab-chosen>
            @foreach($chosen as $c)
                <div class="flex items-center justify-between gap-2 px-3 py-1.5 text-sm {{ !$loop->last ? 'border-b border-slate-100' : '' }}">
                    <span class="min-w-0 text-slate-800">{{ $c['name'] }}
                        <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $c['in_house'] ? 'bg-teal-50 text-teal-700' : 'bg-indigo-50 text-indigo-700' }}">{{ $c['in_house'] ? 'In-house' : 'Outside lab' }}</span></span>
                    <span class="flex items-center gap-2 shrink-0">
                        <span class="text-xs {{ $c['price'] ? 'text-slate-600' : 'text-amber-700' }}">{{ $c['price'] ? $money($c['price']) : 'price not set' }}</span>
                        <button type="button" wire:click="{{ $c['kind'] === 'panel' ? 'togglePanel' : 'toggleTest' }}({{ $c['id'] }})" class="text-slate-400 hover:text-red-600" title="Remove">×</button>
                    </span>
                </div>
            @endforeach
            <div class="flex justify-between px-3 py-1.5 bg-slate-50 text-sm font-semibold"><span>Total</span><span>{{ $money($total) }}@if($unpriced) <span class="font-normal text-xs text-amber-700">+ {{ $unpriced }} without a price</span>@endif</span></div>
        </div>
        <p class="text-xs text-slate-500">Charged when the specimen is taken, not now. The price can still be changed at checkout.</p>
        @if($fasting)<p class="text-xs text-amber-800 bg-amber-50 rounded px-2 py-1">One or more tests need fasting (usually 8 to 12 hours, water allowed). Consider scheduling for a morning.</p>@endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <p class="text-xs font-medium text-slate-600 mb-1">When</p>
                <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="when" value="now"> At this visit</label>
                <label class="flex items-center gap-2 text-sm mt-1"><input type="radio" wire:model.live="when" value="date" data-lab-when-date> On a date
                    @if($when === 'date')<input type="date" wire:model="scheduledFor" min="{{ today()->toDateString() }}" class="ml-1 rounded border border-slate-300 px-2 py-0.5 text-sm" data-lab-date>@endif</label>
                @error('scheduledFor')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <p class="text-xs font-medium text-slate-600 mb-1">Priority</p>
                <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model="priority" value="routine"> Routine</label>
                <label class="flex items-center gap-2 text-sm mt-1"><input type="radio" wire:model="priority" value="stat"> Urgent</label>
            </div>
        </div>
        <div class="rounded-lg border border-slate-200 px-3 py-2">
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model.live="repeat" class="rounded border-slate-300" data-lab-repeat> Repeat these tests</label>
            @if($repeat)
                <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-700">
                    every <input type="number" wire:model="repeatEvery" min="1" max="52" class="w-16 rounded border border-slate-300 px-2 py-0.5 text-sm" data-lab-repeat-every>
                    <select wire:model="repeatUnit" class="rounded border border-slate-300 bg-white px-2 py-0.5 text-sm"><option value="month">months</option><option value="week">weeks</option></select>
                    , <input type="number" wire:model="repeatTimes" min="1" max="99" placeholder="—" class="w-16 rounded border border-slate-300 px-2 py-0.5 text-sm"> times in all
                    <span class="text-xs text-slate-500">(leave blank to keep going until stopped)</span>
                </div>
                @error('repeatEvery')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="mt-1 text-xs text-slate-500">Each repeat appears in the Labs worklist as scheduled two weeks before it's due. Nothing is charged until the specimen is taken.</p>
            @endif
        </div>
        <label class="block text-xs font-medium text-slate-600">Clinical notes for the lab (optional)
            <textarea wire:model="clinicalNotes" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm" placeholder="e.g. Fever 3 days, ?dengue"></textarea></label>
        <label class="block text-xs font-medium text-slate-600">Instructions for the patient (optional)
            <textarea wire:model="instructions" rows="2" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm" placeholder="{{ $fasting ? 'Nothing to eat or drink except water after 10 pm the night before.' : 'e.g. Bring a morning urine sample.' }}"></textarea></label>
        <button type="button" wire:click="place" wire:loading.attr="disabled" class="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700" data-lab-place>
            <span wire:loading.remove wire:target="place">{{ $when === 'date' ? 'Schedule lab order' : 'Place lab order' }}</span><span wire:loading wire:target="place">Saving…</span></button>
    @endif
</div>
