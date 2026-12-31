@php $sel = 'rounded-md border border-slate-300 bg-white px-2 py-1 text-xs'; @endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Lab tests &amp; prices</h1>
            <p class="text-xs mt-0.5 opacity-50">What each test costs, and whether it's done in your centre or sent to an outside lab</p>
        </div>
        <a href="{{ route('tenant.labs.index') }}" class="text-sm font-medium opacity-80 hover:opacity-100">Labs →</a>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2 text-sm text-emerald-800" data-cat-message>{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2 text-sm text-red-800">{{ $error }}</div>@endif
        @if($unpriced)
            <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-900">
                {{ $unpriced }} tests and panels have no price yet. They can still be ordered; they're charged at TT$0.00 until you set a price, and the amount can be changed at checkout.
                <button type="button" wire:click="$set('filter', 'unpriced')" class="ml-1 font-semibold underline">Show them</button>
            </div>
        @endif
        <div class="rounded-lg bg-blue-50 border border-blue-200 px-4 py-2.5 text-xs text-blue-900">
            <strong>In-house</strong> tests are done in your centre: after the specimen is taken they stay with you until the result is entered.
            <strong>Outside lab</strong> tests go on to be sent, and wait for the lab's result. Every test is charged when its specimen is taken.
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @foreach(['tests' => 'Tests', 'panels' => 'Panels', 'partners' => 'Outside labs'] as $k => $l)
                <button type="button" wire:click="$set('tab', '{{ $k }}')" class="rounded-full px-3 py-1 text-xs font-medium {{ $tab === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200' }}">{{ $l }}</button>
            @endforeach
            @if($tab !== 'partners')
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search" class="ml-3 w-56 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                @if($tab === 'tests')
                    <select wire:model.live="category" class="{{ $sel }} py-1.5"><option value="">All categories</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                @endif
                <select wire:model.live="filter" class="{{ $sel }} py-1.5"><option value="">All</option><option value="unpriced">No price yet</option><option value="in_house">In-house</option><option value="external">Outside lab</option><option value="inactive">Switched off</option></select>
                @if($tab === 'tests')<button type="button" wire:click="$toggle('adding')" class="ml-auto btn btn-secondary btn-sm">Add a test</button>@endif
            @else
                <button type="button" wire:click="editPartner" class="ml-auto btn btn-secondary btn-sm">Add an outside lab</button>
            @endif
        </div>

        @if($tab === 'tests' && $adding)
            <form wire:submit="addTest" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
                <label class="col-span-2 text-xs text-slate-600">Test name<input wire:model="new.name" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">@error('new.name')<span class="text-red-600">{{ $message }}</span>@enderror</label>
                <label class="text-xs text-slate-600">Category<select wire:model="new.category_id" class="mt-1 w-full {{ $sel }} py-1.5"><option value="">—</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></label>
                <label class="text-xs text-slate-600">Specimen<input wire:model="new.specimen_type" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                <label class="text-xs text-slate-600">Done<select wire:model="new.performed_by" class="mt-1 w-full {{ $sel }} py-1.5"><option value="external">Outside lab</option><option value="in_house">In-house</option></select></label>
                <label class="text-xs text-slate-600">Price (TT$)<input wire:model="new.price" inputmode="decimal" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">@error('new.price')<span class="text-red-600">{{ $message }}</span>@enderror</label>
                <button type="submit" class="btn btn-primary btn-sm col-span-2 md:col-span-1">Add</button>
            </form>
        @endif

        @if($tab === 'partners')
            @if($adding)
                <form wire:submit="savePartner" class="bg-white rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-3 gap-3 items-end max-w-4xl">
                    <label class="text-xs text-slate-600">Lab name<input wire:model="partner.name" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">@error('partner.name')<span class="text-red-600">{{ $message }}</span>@enderror</label>
                    <label class="text-xs text-slate-600">Phone<input wire:model="partner.phone" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                    <label class="text-xs text-slate-600">Email<input wire:model="partner.email" type="email" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm">@error('partner.email')<span class="text-red-600">{{ $message }}</span>@enderror</label>
                    <label class="md:col-span-2 text-xs text-slate-600">Address<input wire:model="partner.address" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                    <label class="text-xs text-slate-600">Your account number<input wire:model="partner.account_number" class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                    <div class="md:col-span-3 flex gap-2"><button type="submit" class="btn btn-primary btn-sm">Save</button><button type="button" wire:click="$set('adding', false)" class="btn btn-secondary btn-sm">Cancel</button></div>
                </form>
            @endif
            <section class="bg-white rounded-xl border border-slate-200 overflow-hidden max-w-4xl">
                @forelse($partners as $p)
                    <div class="flex items-center justify-between gap-3 px-4 py-3 border-b border-slate-100 text-sm {{ $p->is_active ? '' : 'opacity-50' }}">
                        <span><span class="font-medium text-slate-900">{{ $p->name }}</span> <span class="text-slate-500">{{ $p->phone }} {{ $p->email }}</span></span>
                        <span class="flex gap-3 text-xs"><button type="button" wire:click="editPartner({{ $p->id }})" class="text-blue-600 hover:underline">Edit</button>
                            <button type="button" wire:click="togglePartner({{ $p->id }})" class="text-slate-500 hover:underline">{{ $p->is_active ? 'Switch off' : 'Switch on' }}</button></span>
                    </div>
                @empty
                    <p class="px-4 py-8 text-center text-sm text-slate-500">No outside labs yet. Add the labs you send specimens to, then choose each test's usual lab.</p>
                @endforelse
            </section>
        @else
            <section class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                        <th class="px-3 py-2 font-medium">{{ $tab === 'panels' ? 'Panel' : 'Test' }}</th>
                        <th class="px-3 py-2 font-medium">Price (TT$)</th>
                        <th class="px-3 py-2 font-medium">Done</th>
                        <th class="px-3 py-2 font-medium">Usual outside lab</th>
                        <th class="px-3 py-2 font-medium">Fasting</th>
                        @if($tab === 'tests')<th class="px-3 py-2 font-medium">Result in (hours)</th>@endif
                        <th class="px-3 py-2 font-medium">Can be ordered</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @foreach($tab === 'panels' ? $panels : $tests as $row)
                        @php $kind = $tab === 'panels' ? 'panel' : 'test'; $key = "{$kind}-{$row->id}"; @endphp
                        <tr wire:key="{{ $key }}" class="{{ $row->is_active ? '' : 'opacity-50' }}" data-cat-row="{{ $row->code }}">
                            <td class="px-3 py-2">
                                <span class="text-slate-900">{{ $row->name }}</span>
                                <span class="block text-[11px] text-slate-500">
                                    @if($kind === 'test'){{ $row->category?->name }} · {{ $row->specimen_type }}@if($row->container) ({{ $row->container }})@endif
                                    @else{{ $row->tests->pluck('name')->implode(', ') }}@endif
                                </span>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                <form wire:submit="savePrice('{{ $kind }}', {{ $row->id }})" class="flex items-center gap-1">
                                    <input wire:model="prices.{{ $key }}" inputmode="decimal" placeholder="{{ $row->service?->price ? number_format($row->service->price / 100, 2) : 'not set' }}"
                                           class="w-24 rounded-md border {{ $row->service?->price ? 'border-slate-300' : 'border-amber-400 bg-amber-50' }} px-2 py-1 text-sm" data-price-input>
                                    @if(isset($prices[$key]) && $prices[$key] !== '')<button type="submit" class="rounded bg-blue-600 px-2 py-1 text-xs font-semibold text-white" data-price-save>Save</button>@endif
                                </form>
                            </td>
                            <td class="px-3 py-2"><select wire:change="setField('{{ $kind }}', {{ $row->id }}, 'performed_by', $event.target.value)" class="{{ $sel }}" data-performed-by>
                                <option value="in_house" @selected($row->performed_by === 'in_house')>In-house</option><option value="external" @selected($row->performed_by !== 'in_house')>Outside lab</option></select></td>
                            <td class="px-3 py-2">@if($row->performed_by !== 'in_house')<select wire:change="setField('{{ $kind }}', {{ $row->id }}, 'partner_id', $event.target.value)" class="{{ $sel }}">
                                <option value="">Choose when sending</option>@foreach($partners->where('is_active', true) as $p)<option value="{{ $p->id }}" @selected($row->partner_id === $p->id)>{{ $p->name }}</option>@endforeach</select>@else<span class="text-xs text-slate-400">—</span>@endif</td>
                            <td class="px-3 py-2"><input type="checkbox" @checked($row->fasting) wire:change="setField('{{ $kind }}', {{ $row->id }}, 'fasting', $event.target.checked)" class="rounded border-slate-300"></td>
                            @if($tab === 'tests')<td class="px-3 py-2"><input type="number" min="1" max="720" value="{{ $row->turnaround_hours }}" wire:change="setField('test', {{ $row->id }}, 'turnaround_hours', $event.target.value)" class="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm"></td>@endif
                            <td class="px-3 py-2"><input type="checkbox" @checked($row->is_active) wire:change="setField('{{ $kind }}', {{ $row->id }}, 'is_active', $event.target.checked)" class="rounded border-slate-300"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </section>
        @endif
    </div>
</div>
