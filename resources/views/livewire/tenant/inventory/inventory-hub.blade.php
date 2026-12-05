<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Inventory</h1>
            <p class="text-xs mt-0.5 opacity-50">Medicines, vaccines, consumables and supplies: batches, expiry and stock by location</p>
        </div>
        @if($branches->count() > 1)
            <select wire:model.live="branchId" class="text-sm rounded-lg border border-slate-600 bg-slate-800 text-slate-100 px-3 py-1.5">
                <option value="0">All branches</option>
                @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
            </select>
        @endif
    </div>

    <div class="bg-white border-b border-slate-200 px-6 flex-shrink-0">
        <div class="flex gap-1 overflow-x-auto">
            @foreach($tabs as $key => $label)
                <button wire:click="show('{{ $key }}')"
                        class="px-4 py-3 text-sm font-medium border-b-2 transition whitespace-nowrap flex items-center gap-1.5
                               {{ $tab === $key ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
                    {{ $label }}
                    @if(($badges[$key] ?? 0) > 0)
                        <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded-full {{ $key === 'approvals' ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700' }}">{{ $badges[$key] }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5">
        @switch($tab)
            @case('stock')     @livewire('tenant.inventory.stock-browser', ['branchId' => $branchId], key('stock-'.$branchId)) @break
            @case('alerts')    @livewire('tenant.inventory.stock-alerts', ['branchId' => $branchId], key('alerts-'.$branchId)) @break
            @case('counts')    @livewire('tenant.inventory.stock-takes', ['branchId' => $branchId], key('counts-'.$branchId)) @break
            @case('receive')   @livewire('tenant.inventory.receive-stock', ['branchId' => $branchId], key('receive-'.$branchId)) @break
            @case('approvals') @livewire('tenant.inventory.inventory-approvals', ['branchId' => $branchId], key('approvals-'.$branchId)) @break
            @case('movements') @livewire('tenant.inventory.movement-log', ['branchId' => $branchId], key('movements-'.$branchId)) @break
            @case('setup')     @livewire('tenant.inventory.inventory-setup', ['editId' => $editItem], key('setup-'.($editItem ?? 0))) @break
        @endswitch
    </div>
</div>
