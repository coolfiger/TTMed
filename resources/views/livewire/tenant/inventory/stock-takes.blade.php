@php $in = 'rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm'; @endphp
<div class="space-y-4 max-w-5xl">
    @include('livewire.tenant.inventory._flash')

    @if($count && $count->status === 'open')
        <div class="bg-white rounded-xl border border-blue-200 overflow-hidden">
            <div class="px-4 py-3 bg-blue-50 border-b border-blue-200 flex items-center justify-between">
                <div>
                    <p class="text-sm font-semibold text-slate-800">Stock take #{{ $count->id }} · {{ $count->location->name }} ({{ $count->location->branch?->name }})</p>
                    <p class="text-xs text-slate-500">Started by {{ $count->starter?->name }} {{ $count->created_at->diffForHumans() }}. Count each batch on the shelf and enter what you see.</p>
                </div>
                <button wire:click="$set('countId', null)" class="text-xs text-slate-500">Back</button>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200"><tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-2">Item</th><th class="px-4 py-2">Lot</th><th class="px-4 py-2">Expiry</th><th class="px-4 py-2 w-32">Counted</th><th class="px-4 py-2">Note</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($count->lines->sortBy(fn ($l) => $l->item->name) as $l)
                        <tr wire:key="cl-{{ $l->id }}">
                            <td class="px-4 py-2">{{ $l->item->name }} <span class="text-xs text-slate-500">({{ $l->item->byBox() ? 'unopened ' . $l->item->unit . 'es only' : $l->item->unit }})</span></td>
                            <td class="px-4 py-2 font-mono text-xs">{{ $l->batch->lot_number }}</td>
                            <td class="px-4 py-2 text-xs">{{ $l->batch->expiry_date?->format('d M Y') ?? '—' }}</td>
                            <td class="px-4 py-2"><input wire:model="counted.{{ $l->id }}" type="number" min="0" class="{{ $in }} w-28"></td>
                            <td class="px-4 py-2"><input wire:model="lineNotes.{{ $l->id }}" type="text" placeholder="Optional" class="{{ $in }} w-full"></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500">No stock recorded at this location.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-4 py-3 flex items-center justify-between border-t border-slate-200">
                <button wire:click="cancel" wire:confirm="Cancel this stock take? Nothing will change." class="text-sm text-slate-500 hover:text-red-600">Cancel stock take</button>
                <button wire:click="submit" wire:confirm="Submit these counts?" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">Submit count</button>
            </div>
            <p class="px-4 pb-3 text-xs text-slate-500">Expected figures are hidden so the count is independent. Stock found that isn't listed here (a new lot) is added with an adjustment from the Stock tab.</p>
        </div>
    @else
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end gap-3">
            <label><span class="block text-xs font-medium text-slate-500 mb-1">Location to count</span>
                <select wire:model="newLocation" class="{{ $in }}">@foreach($locs as $l)<option value="{{ $l->id }}">{{ $l->name }} · {{ $l->branch?->name }}</option>@endforeach</select></label>
            <button wire:click="start" class="text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2">Start stock take</button>
            <p class="text-xs text-slate-500 basis-full">Differences under the approval limit, counted by an inventory master, post straight away. Others wait for a second inventory master in Approvals.</p>
        </div>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">Stock takes</div>
        <table class="w-full text-sm"><tbody class="divide-y divide-slate-100">
            @forelse($history as $h)
                <tr>
                    <td class="px-4 py-2">#{{ $h->id }}</td><td class="px-4 py-2">{{ $h->location?->name }}</td><td class="px-4 py-2">{{ $h->created_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-2"><span class="text-xs font-semibold {{ ['open' => 'text-blue-700', 'submitted' => 'text-amber-700', 'approved' => 'text-emerald-700', 'cancelled' => 'text-slate-400'][$h->status] ?? '' }}">{{ ['open' => 'In progress', 'submitted' => 'Awaiting approval', 'approved' => 'Complete', 'cancelled' => 'Cancelled'][$h->status] ?? $h->status }}</span></td>
                    <td class="px-4 py-2 text-xs text-slate-500">{{ $h->starter?->name }}{{ $h->submitter ? ' → ' . $h->submitter->name : '' }}{{ $h->variance_value ? ' · variance ' . number_format($h->variance_value / 100, 2) : '' }}</td>
                    <td class="px-4 py-2 text-right">@if($h->status === 'open')<button wire:click="open({{ $h->id }})" class="text-xs text-blue-700 hover:underline">Continue</button>@endif</td>
                </tr>
            @empty
                <tr><td class="px-4 py-6 text-center text-slate-500">No stock takes yet.</td></tr>
            @endforelse
        </tbody></table>
    </div>
</div>
