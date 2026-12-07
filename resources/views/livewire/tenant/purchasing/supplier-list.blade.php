<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Suppliers</h1>
            <p class="text-xs mt-0.5 opacity-50">Companies you buy medicines, vaccines and supplies from</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('tenant.purchasing.index') }}" class="text-sm opacity-80 hover:opacity-100">Purchase orders →</a>
            @if($canCreate)<a href="{{ route('tenant.purchasing.suppliers.create') }}" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">Add supplier</a>@endif
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        <div class="flex items-center gap-3">
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search name, supplier no., code, contact or phone" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm w-80">
            <label class="flex items-center gap-1.5 text-sm text-slate-600"><input type="checkbox" wire:model.live="inactive" class="rounded"> Include inactive</label>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden max-w-6xl">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-2.5">No.</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5">Contact</th><th class="px-4 py-2.5">Terms</th>
                    <th class="px-4 py-2.5 text-right">Open orders</th><th class="px-4 py-2.5">Last order</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($suppliers as $s)
                        <tr class="hover:bg-slate-50 {{ $s->is_active ? '' : 'opacity-50' }}">
                            <td class="px-4 py-2.5 font-mono text-xs text-slate-600 whitespace-nowrap">{{ $s->supplier_number }}</td>
                            <td class="px-4 py-2.5"><a href="{{ route('tenant.purchasing.suppliers.show', $s->id) }}" class="font-medium text-blue-700 hover:underline">{{ $s->name }}</a>
                                <p class="text-xs text-slate-500">{{ $s->code ?: '' }}{{ $s->code && $s->city ? ' · ' : '' }}{{ $s->city }}</p></td>
                            <td class="px-4 py-2.5 text-xs text-slate-600">{{ $s->contact_name }}<br>{{ $s->phone }}{{ $s->phone && $s->email ? ' · ' : '' }}{{ $s->email }}</td>
                            <td class="px-4 py-2.5 text-xs">{{ $s->payment_terms_days ? 'Net ' . $s->payment_terms_days : 'Cash' }}{{ $s->lead_time_days ? ' · ' . $s->lead_time_days . '-day lead time' : '' }}</td>
                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $s->open_orders ?: '—' }}</td>
                            <td class="px-4 py-2.5 text-xs">{{ $s->last_order ? \Carbon\Carbon::parse($s->last_order)->format('d M Y') : 'Never' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No suppliers yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-4 py-2">{{ $suppliers->links() }}</div>
        </div>
    </div>
</div>
