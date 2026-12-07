@php $money = fn ($c) => number_format($c / 100, 2); @endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Purchase Orders</h1>
            <p class="text-xs mt-0.5 opacity-50">Order from suppliers, approve, and receive deliveries into stock</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('tenant.purchasing.suppliers.index') }}" class="text-sm opacity-80 hover:opacity-100">Suppliers</a>
            @if($canCreate)<a href="{{ route('tenant.purchasing.create') }}" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">New order</a>@endif
        </div>
    </div>
    <div class="bg-white border-b border-slate-200 px-6 flex gap-1 overflow-x-auto flex-shrink-0">
        @foreach(\App\Livewire\Tenant\Purchasing\PurchaseOrderList::VIEWS as $k => [$label, $st])
            @php $n = $st ? collect($st)->sum(fn ($x) => $counts[$x] ?? 0) : null; @endphp
            <button wire:click="$set('view','{{ $k }}')" class="px-4 py-3 text-sm font-medium border-b-2 whitespace-nowrap flex items-center gap-1.5 {{ $view === $k ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
                {{ $label }} @if($n && in_array($k, ['approval', 'receive', 'drafts']))<span class="text-[11px] font-semibold px-1.5 py-0.5 rounded-full {{ $k === 'approval' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }}">{{ $n }}</span>@endif
            </button>
        @endforeach
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        <div class="flex items-center gap-3">
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="PO no., supplier no., supplier or reference" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm w-80">
            <select wire:model.live="supplier" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm"><option value="0">All suppliers</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-2.5">PO</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5">Ordered</th><th class="px-4 py-2.5">Expected</th>
                    <th class="px-4 py-2.5">Deliver to</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Delivered</th><th class="px-4 py-2.5 text-right">Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($orders as $o)
                        @php $late = $o->expected_date && $o->expected_date->isPast() && in_array($o->status, ['approved','ordered','partially_received']); @endphp
                        <tr class="hover:bg-slate-50 cursor-pointer" onclick="window.location='{{ route('tenant.purchasing.show', $o->id) }}'">
                            <td class="px-4 py-2.5 font-mono text-blue-700">{{ $o->po_number }}</td>
                            <td class="px-4 py-2.5">{{ $o->supplier?->name }} <span class="font-mono text-xs text-slate-400">{{ $o->supplier?->supplier_number }}</span>@if($o->supplier_reference)<p class="text-xs text-slate-500">ref {{ $o->supplier_reference }}</p>@endif</td>
                            <td class="px-4 py-2.5 text-xs">{{ $o->order_date->format('d M Y') }}</td>
                            <td class="px-4 py-2.5 text-xs {{ $late ? 'text-red-700 font-semibold' : '' }}">{{ $o->expected_date?->format('d M Y') ?? '—' }}{{ $late ? ' · late' : '' }}</td>
                            <td class="px-4 py-2.5 text-xs">{{ $o->location?->name }}</td>
                            <td class="px-4 py-2.5"><span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ \App\Models\Tenant\PurchaseOrder::STATUS_COLOURS[$o->status] ?? '' }}">{{ \App\Models\Tenant\PurchaseOrder::STATUSES[$o->status] ?? $o->status }}</span></td>
                            <td class="px-4 py-2.5 text-right text-xs tabular-nums">{{ in_array($o->status, ['draft','pending_approval','approved','cancelled']) ? '—' : $o->lines_done . ' of ' . $o->lines_total . ' lines' }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums font-medium">{{ $money($o->total) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No purchase orders here.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-4 py-2">{{ $orders->links() }}</div>
        </div>
    </div>
</div>
