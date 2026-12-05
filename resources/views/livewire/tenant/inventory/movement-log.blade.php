@php $in = 'rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm'; $lbl = 'block text-xs font-medium text-slate-500 mb-1'; @endphp
<div class="space-y-4 max-w-7xl">
    <div class="flex flex-wrap items-end gap-3">
        <label><span class="{{ $lbl }}">Item</span><input wire:model.live.debounce.300ms="search" type="search" placeholder="Name or code" class="{{ $in }}"></label>
        <label><span class="{{ $lbl }}">Type</span><select wire:model.live="type" class="{{ $in }}"><option value="">All</option>@foreach(\App\Models\Tenant\InventoryMovement::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label><span class="{{ $lbl }}">From</span><input wire:model.live="from" type="date" class="{{ $in }}"></label>
        <label><span class="{{ $lbl }}">To</span><input wire:model.live="to" type="date" class="{{ $in }}"></label>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <th class="px-3 py-2">When</th><th class="px-3 py-2">Item</th><th class="px-3 py-2">Lot</th><th class="px-3 py-2">Location</th><th class="px-3 py-2">Type</th>
                <th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Balance</th><th class="px-3 py-2">By</th><th class="px-3 py-2">Details</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($rows as $m)
                    <tr>
                        <td class="px-3 py-1.5 whitespace-nowrap text-xs text-slate-600">{{ $m->created_at->format('d M Y H:i') }}</td>
                        <td class="px-3 py-1.5">{{ $m->item?->name }}</td>
                        <td class="px-3 py-1.5 font-mono text-xs">{{ $m->batch?->lot_number }}</td>
                        <td class="px-3 py-1.5 text-xs">{{ $m->location?->name }}</td>
                        <td class="px-3 py-1.5 text-xs">{{ \App\Models\Tenant\InventoryMovement::TYPES[$m->type] ?? $m->type }}</td>
                        <td class="px-3 py-1.5 text-right tabular-nums font-semibold {{ $m->quantity < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                        <td class="px-3 py-1.5 text-right tabular-nums text-slate-600">{{ $m->balance_after }}</td>
                        <td class="px-3 py-1.5 text-xs">{{ $m->performer?->name ?? 'System' }}</td>
                        <td class="px-3 py-1.5 text-xs text-slate-500">{{ $m->reason }}{{ $m->patient_id ? ' · patient #' . $m->patient_id : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-8 text-center text-slate-500">No movements in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-3 py-2">{{ $rows->links() }}</div>
    </div>
    <p class="text-xs text-slate-500">Every stock change is recorded here and can't be edited or deleted. Balance is the batch's quantity at that location after the change.</p>
</div>
