@php $money = fn ($c) => number_format($c / 100, 2); @endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">{{ $s->name }} @unless($s->is_active)<span class="text-xs font-normal opacity-60">(inactive)</span>@endunless</h1>
            <p class="text-xs mt-0.5 opacity-50"><span class="font-mono">{{ $s->supplier_number }}</span> · {{ $s->code ? $s->code . ' · ' : '' }}{{ $s->payment_terms_days ? 'Net ' . $s->payment_terms_days . ' days' : 'Cash on delivery' }}{{ $s->lead_time_days ? ' · usual delivery ' . $s->lead_time_days . ' days' : '' }}</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('tenant.purchasing.suppliers.index') }}" class="text-sm opacity-80 hover:opacity-100">All suppliers</a>
            @if($canCreate)
                <a href="{{ route('tenant.purchasing.suppliers.edit', $s->id) }}" class="text-sm border border-slate-500 rounded-lg px-3 py-1.5">Edit</a>
                <a href="{{ route('tenant.purchasing.create', ['supplier' => $s->id]) }}" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">New order</a>
            @endif
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if(session('message'))<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ session('message') }}</div>@endif
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Contact</p>
                <p>{{ $s->contact_name ?: '—' }}</p><p>{{ $s->phone }}</p><p>{{ $s->email }}</p>
                @if($s->order_email)<p class="text-xs text-slate-500">Orders to: {{ $s->order_email }}</p>@endif
                <p class="text-slate-600">{{ $s->address }}{{ $s->city ? ', ' . $s->city : '' }}</p>
                @if($s->website)<a href="{{ $s->website }}" target="_blank" rel="noopener" class="text-blue-700 text-xs hover:underline">{{ $s->website }}</a>@endif
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">Registration</p>
                <p>VAT no.: {{ $s->vat_number ?: '—' }}</p><p>BIR file no.: {{ $s->bir_number ?: '—' }}</p><p>Our account: {{ $s->account_number ?: '—' }}</p>
                @if($s->notes)<p class="text-xs text-slate-500 pt-1">{{ $s->notes }}</p>@endif
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-4 text-sm space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">This year</p>
                <p><span class="text-2xl font-semibold">{{ $money($spendYear) }}</span><br><span class="text-xs text-slate-500">received at cost since 1 January</span></p>
                <p><span class="font-semibold">{{ $money($openValue) }}</span> <span class="text-xs text-slate-500">on open orders</span></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">Orders</div>
            <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
                @forelse($orders as $o)
                    <tr class="hover:bg-slate-50"><td class="px-4 py-2"><a href="{{ route('tenant.purchasing.show', $o->id) }}" class="font-mono text-blue-700 hover:underline">{{ $o->po_number }}</a></td>
                        <td class="px-4 py-2">{{ $o->order_date->format('d M Y') }}</td>
                        <td class="px-4 py-2"><span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ \App\Models\Tenant\PurchaseOrder::STATUS_COLOURS[$o->status] ?? '' }}">{{ \App\Models\Tenant\PurchaseOrder::STATUSES[$o->status] ?? $o->status }}</span></td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $money($o->total) }}</td></tr>
                @empty
                    <tr><td class="px-4 py-6 text-center text-slate-500">No orders yet.</td></tr>
                @endforelse
            </tbody></table>
        </div>
        @if($items->isNotEmpty())
            <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">Items usually bought here</div>
                <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
                    @foreach($items as $i)<tr><td class="px-4 py-1.5 font-mono text-xs">{{ $i->code }}</td><td class="px-4 py-1.5">{{ $i->name }}</td><td class="px-4 py-1.5 text-right tabular-nums text-xs">last cost {{ number_format($i->unit_cost / 100, 2) }} / {{ $i->unit }}</td></tr>@endforeach
                </tbody></table>
            </div>
        @endif
    </div>
</div>
