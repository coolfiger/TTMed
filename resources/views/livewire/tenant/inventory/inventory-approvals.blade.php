@php $money = fn ($c) => number_format($c / 100, 2); @endphp
<div class="space-y-4 max-w-6xl">
    @include('livewire.tenant.inventory._flash')

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-sm font-semibold text-slate-700">Adjustments and write-offs waiting ({{ $pending->count() }})</div>
        @forelse($pending as $a)
            <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-start gap-4" wire:key="adj-{{ $a->id }}">
                <div class="flex-1 min-w-[280px]">
                    <p class="text-sm font-semibold text-slate-800">{{ $a->item->name }} @if($a->item->is_controlled)<span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-red-600 text-white">CD</span>@endif
                        <span class="{{ $a->quantity_change < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $a->quantity_change > 0 ? '+' : '' }}{{ $a->quantity_change }} {{ $a->item->unit }}</span></p>
                    <p class="text-xs text-slate-500">{{ $a->kind === 'write_off' ? 'Write-off' : 'Adjustment' }} · {{ \App\Models\Tenant\InventoryAdjustment::REASONS[$a->reason] ?? $a->reason }} · lot {{ $a->batch->lot_number }} · {{ $a->location->name }} ({{ $a->location->branch?->name }}) · value {{ $money($a->value) }}</p>
                    @if($a->disposal_method)<p class="text-xs text-slate-500">Disposal: {{ \App\Models\Tenant\InventoryAdjustment::DISPOSAL[$a->disposal_method] ?? $a->disposal_method }}{{ $a->witness ? ' · witness ' . $a->witness : '' }}</p>@endif
                    @if($a->notes)<p class="text-xs text-slate-600 mt-0.5">“{{ $a->notes }}”</p>@endif
                    <p class="text-xs text-slate-400 mt-0.5">Requested by {{ $a->requester?->name }} · {{ $a->created_at->diffForHumans() }}</p>
                </div>
                @if((int) $a->requested_by === $me)
                    <p class="text-xs text-slate-500 self-center">Your request: another inventory master must decide.</p>
                @else
                    <div class="flex items-center gap-2">
                        <input wire:model="notes.{{ $a->id }}" type="text" placeholder="Note (required to reject)" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-sm w-56">
                        <button wire:click="approve({{ $a->id }})" class="text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5">Approve</button>
                        <button wire:click="reject({{ $a->id }})" class="text-xs text-red-600 border border-red-200 hover:bg-red-50 rounded-lg px-3 py-1.5">Reject</button>
                    </div>
                @endif
            </div>
        @empty
            <p class="px-4 py-6 text-center text-sm text-slate-500">Nothing waiting.</p>
        @endforelse
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-sm font-semibold text-slate-700">Stock takes waiting ({{ $counts->count() }})</div>
        @forelse($counts as $c)
            @php $diffs = $c->lines->filter(fn ($l) => (int) $l->counted !== $l->expected); @endphp
            <div class="px-4 py-3 border-b border-slate-100" wire:key="cnt-{{ $c->id }}">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-800">Stock take #{{ $c->id }} · {{ $c->location->name }} ({{ $c->location->branch?->name }})
                        <span class="text-xs font-normal text-slate-500">· counted by {{ $c->submitter?->name }} {{ $c->submitted_at?->diffForHumans() }} · {{ $diffs->count() }} difference(s), value {{ $money($c->variance_value) }}</span></p>
                    @if((int) $c->submitted_by === $me)
                        <span class="text-xs text-slate-500">You counted this: another inventory master must approve.</span>
                    @else
                        <button wire:click="approveCount({{ $c->id }})" wire:confirm="Post these differences to stock?" class="text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5">Approve and post</button>
                    @endif
                </div>
                <table class="mt-2 w-full text-xs">
                    <thead><tr class="text-left text-slate-500"><th class="py-1 pr-3">Item</th><th class="pr-3">Lot</th><th class="text-right pr-3">Expected</th><th class="text-right pr-3">Counted</th><th class="text-right pr-3">Difference</th><th class="pl-3">Note</th></tr></thead>
                    <tbody>
                        @foreach($diffs as $l)
                            <tr><td class="py-0.5 pr-3">{{ $l->item->name }}</td><td class="font-mono pr-3">{{ $l->batch->lot_number }}</td><td class="text-right pr-3">{{ $l->expected }}</td><td class="text-right pr-3">{{ $l->counted }}</td>
                                <td class="text-right pr-3 font-semibold {{ $l->counted < $l->expected ? 'text-red-700' : 'text-emerald-700' }}">{{ $l->counted - $l->expected > 0 ? '+' : '' }}{{ $l->counted - $l->expected }}</td><td class="pl-3">{{ $l->note }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <p class="px-4 py-6 text-center text-sm text-slate-500">Nothing waiting.</p>
        @endforelse
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">Recently decided</div>
        <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
            @forelse($recent as $a)
                <tr><td class="px-4 py-1.5">{{ $a->decided_at?->format('d M H:i') }}</td><td class="px-4 py-1.5">{{ $a->item?->name }} <span class="text-xs text-slate-500">lot {{ $a->batch?->lot_number }}</span></td>
                    <td class="px-4 py-1.5 tabular-nums">{{ $a->quantity_change > 0 ? '+' : '' }}{{ $a->quantity_change }}</td><td class="px-4 py-1.5">{{ \App\Models\Tenant\InventoryAdjustment::REASONS[$a->reason] ?? $a->reason }}</td>
                    <td class="px-4 py-1.5"><span class="text-xs font-semibold {{ $a->status === 'applied' ? 'text-emerald-700' : 'text-red-700' }}">{{ $a->status }}</span></td>
                    <td class="px-4 py-1.5 text-xs text-slate-500">{{ $a->requester?->name }} → {{ $a->decider?->name }}{{ $a->decision_note ? ' · ' . $a->decision_note : '' }}</td></tr>
            @empty
                <tr><td class="px-4 py-6 text-center text-slate-500">None yet.</td></tr>
            @endforelse
        </tbody></table>
    </div>
</div>
