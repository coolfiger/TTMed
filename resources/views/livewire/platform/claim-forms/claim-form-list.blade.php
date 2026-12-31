<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Claim forms</h1>
            <p class="text-sm text-slate-500 mt-1 max-w-3xl">Insurers' claim forms, shared with every medical centre. Upload each insurer's blank form, place the boxes once, and centres print it filled in from the visit. When an insurer releases a new version, upload it as a new version: the old one is kept, and centres switch over when you make the new one live.</p>
        </div>
        <button type="button" wire:click="$toggle('adding')" class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800" data-add-form>Add a form</button>
    </div>

    @if($adding)
        <form wire:submit="add" class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 grid gap-3 sm:grid-cols-2 max-w-3xl" data-new-form>
            <label class="text-sm text-slate-700">Insurer<input wire:model="new.insurer" class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. Sagicor Life" data-insurer></label>
            <label class="text-sm text-slate-700">Form name<input wire:model="new.title" class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm"></label>
            <label class="text-sm text-slate-700">Type<select wire:model="new.kind" class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">@foreach(\App\Models\Platform\ClaimForm::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="text-sm text-slate-700">Where the insurer publishes it (optional)<input wire:model="new.source_url" class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm" placeholder="https://"></label>
            @if($error)<p class="sm:col-span-2 text-sm text-red-600">{{ $error }}</p>@endif
            <div class="sm:col-span-2"><button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Add, then upload the PDF</button></div>
        </form>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search insurer or form" class="w-72 rounded-md border border-slate-300 px-3 py-2 text-sm">
        <form wire:submit="saveCheckDays" class="flex items-center gap-2 text-sm text-slate-600">
            Remind me to check each insurer for a newer form every
            <input type="number" wire:model="checkDays" min="14" max="730" class="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm"> days
            <button type="submit" class="rounded-md bg-white px-3 py-1 text-sm ring-1 ring-slate-300 hover:bg-slate-50">Save</button>
            @error('checkDays')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 overflow-hidden">
        @if($forms->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-slate-500">No claim forms yet. Add the insurers your centres see most.</p>
        @else
        <table class="w-full text-sm" data-forms>
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-4 py-2 font-medium">Insurer and form</th><th class="px-4 py-2 font-medium">Live version</th><th class="px-4 py-2 font-medium">Insurer's date</th>
                <th class="px-4 py-2 font-medium">Live since</th><th class="px-4 py-2 font-medium">Last checked for a newer one</th><th></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($forms as $f)
                @php $due = $f->checkDue($checkDays); @endphp
                <tr wire:key="f-{{ $f->id }}" class="{{ $f->is_active ? '' : 'opacity-50' }}" data-form-row="{{ $f->id }}">
                    <td class="px-4 py-2.5"><span class="font-medium text-slate-900">{{ $f->insurer }}</span><span class="block text-xs text-slate-500">{{ $f->title }} · {{ \App\Models\Platform\ClaimForm::KINDS[$f->kind] ?? $f->kind }}</span></td>
                    <td class="px-4 py-2.5">@if($f->current){{ $f->current->revision_label }}@else<span class="text-amber-700">None live</span>@endif
                        @if($f->drafts_count)<span class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold text-blue-700">{{ $f->drafts_count }} draft{{ $f->drafts_count > 1 ? 's' : '' }}</span>@endif</td>
                    <td class="px-4 py-2.5 text-slate-600">{{ $f->current?->revision_date?->format('j M Y') ?? '—' }}</td>
                    <td class="px-4 py-2.5 text-slate-600">{{ $f->current?->published_at?->format('j M Y') ?? '—' }}</td>
                    <td class="px-4 py-2.5 {{ $due ? 'text-amber-700 font-medium' : 'text-slate-600' }}">{{ $f->last_checked_at?->format('j M Y') ?? 'Never' }}@if($due) · check due @endif</td>
                    <td class="px-4 py-2.5 text-right"><a href="{{ route('platform.claim-forms.show', $f->id) }}" class="font-medium text-blue-600 hover:underline">Open</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
