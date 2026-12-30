@php
    $badge = ['new' => 'bg-blue-50 text-blue-700', 'contacted' => 'bg-amber-50 text-amber-800', 'approved' => 'bg-green-50 text-green-700', 'rejected' => 'bg-slate-100 text-slate-600', 'spam' => 'bg-red-50 text-red-700'];
    $tabs = ['open' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Declined', 'spam' => 'Spam', 'all' => 'All'];
    $open = ($counts['new'] ?? 0) + ($counts['contacted'] ?? 0);
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Sign-ups</h1>
        <p class="text-sm text-slate-500 mt-1">Free trials, demo requests and contact messages from the TTMed website. Approving a free trial creates the medical centre and emails the login details.</p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <div class="flex rounded-lg bg-white ring-1 ring-slate-200 p-1 text-sm">
            @foreach($tabs as $k => $label)
                <button type="button" wire:click="$set('show', '{{ $k }}')" class="rounded-md px-3 py-1.5 {{ $show === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">{{ $label }}
                    @php $n = $k === 'open' ? $open : ($k === 'all' ? null : ($counts[$k] ?? 0)); @endphp
                    @if($n)<span class="ml-1 text-xs opacity-70">{{ $n }}</span>@endif</button>
            @endforeach
        </div>
        <select wire:model.live="type" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm"><option value="">Trials and demos</option>@foreach(\App\Models\Platform\SignupRequest::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}s</option>@endforeach</select>
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search centre, name or email" class="w-72 rounded-md border border-slate-300 px-3 py-2 text-sm">
    </div>

    <div class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 overflow-hidden">
        @if($rows->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-500">Nothing here yet.</p>
        @else
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-4 py-2 font-medium">Received</th><th class="px-4 py-2 font-medium">Type</th><th class="px-4 py-2 font-medium">Medical centre</th>
                <th class="px-4 py-2 font-medium">Contact</th><th class="px-4 py-2 font-medium">Status</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($rows as $r)
                    <tr wire:key="s-{{ $r->id }}" data-signup>
                        <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">{{ $r->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-2.5 text-slate-700">{{ $r->typeLabel() }}</td>
                        <td class="px-4 py-2.5 font-medium text-slate-900">{{ $r->displayName() }}<span class="block text-xs font-normal text-slate-500">{{ $r->city }}@if($r->doctors) · {{ $r->doctors }} {{ $r->doctors === 1 ? 'doctor' : 'doctors' }}@endif</span></td>
                        <td class="px-4 py-2.5 text-slate-700">{{ $r->contact_name }}<span class="block text-xs text-slate-500">{{ $r->email }} · {{ $r->phone }}</span></td>
                        <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge[$r->status] ?? '' }}">{{ \App\Models\Platform\SignupRequest::STATUSES[$r->status] ?? $r->status }}</span></td>
                        <td class="px-4 py-2.5 text-right"><a href="{{ route('platform.signups.show', $r->uuid) }}" class="font-medium text-blue-600 hover:underline">Open</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-4 py-3">{{ $rows->links() }}</div>
        @endif
    </div>
</div>
