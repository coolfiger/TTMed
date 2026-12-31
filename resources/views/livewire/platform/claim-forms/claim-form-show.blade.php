@php
    $badge = ['draft' => 'bg-blue-50 text-blue-700', 'published' => 'bg-green-50 text-green-700', 'superseded' => 'bg-slate-100 text-slate-600', 'withdrawn' => 'bg-red-50 text-red-700'];
    $hasPrevious = $form->revisions->isNotEmpty();
    $in = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('platform.claim-forms.index') }}" class="text-sm text-slate-500 hover:text-slate-800">← Claim forms</a>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $form->insurer }}: {{ $form->title }}</h1>
            <p class="text-sm text-slate-500 mt-1">{{ \App\Models\Platform\ClaimForm::KINDS[$form->kind] ?? $form->kind }} claim form
                @if($form->source_url) · <a href="{{ $form->source_url }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">insurer's page</a>@endif
                @if(!$form->is_active) · <span class="font-semibold text-red-600">hidden from centres</span>@endif</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="{{ $form->checkDue($checkDays) ? 'text-amber-700 font-medium' : 'text-slate-500' }}">Last checked for a newer version: {{ $form->last_checked_at?->format('j M Y') ?? 'never' }}</span>
            <button type="button" wire:click="markChecked" class="rounded-md bg-white px-3 py-1.5 ring-1 ring-slate-300 hover:bg-slate-50" data-mark-checked>Checked today: still current</button>
            <button type="button" wire:click="$toggle('editing')" class="rounded-md bg-white px-3 py-1.5 ring-1 ring-slate-300 hover:bg-slate-50">Edit details</button>
            <button type="button" wire:click="toggleActive" wire:confirm="{{ $form->is_active ? 'Hide this form from centres?' : 'Let centres use this form again?' }}" class="rounded-md px-3 py-1.5 text-slate-500 hover:text-slate-800">{{ $form->is_active ? 'Hide' : 'Show' }}</button>
        </div>
    </div>

    @if($message)<div class="rounded-md bg-green-50 px-4 py-2.5 text-sm text-green-800 ring-1 ring-green-200" data-message>{{ $message }}</div>@endif
    @if($error)<div class="rounded-md bg-red-50 px-4 py-2.5 text-sm text-red-800 ring-1 ring-red-200" data-error>{{ $error }}</div>@endif
    @if(session('status'))<div class="rounded-md bg-green-50 px-4 py-2.5 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>@endif

    @if($editing)
        <form wire:submit="saveDetails" class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 grid gap-3 sm:grid-cols-2 max-w-3xl">
            <label class="text-sm text-slate-700">Insurer<input wire:model="details.insurer" class="{{ $in }}"></label>
            <label class="text-sm text-slate-700">Form name<input wire:model="details.title" class="{{ $in }}"></label>
            <label class="text-sm text-slate-700">Type<select wire:model="details.kind" class="{{ $in }} bg-white">@foreach(\App\Models\Platform\ClaimForm::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="text-sm text-slate-700">Insurer's page for the form<input wire:model="details.source_url" class="{{ $in }}" placeholder="https://"></label>
            <label class="sm:col-span-2 text-sm text-slate-700">Notes (for TTMed staff)<textarea wire:model="details.notes" rows="2" class="{{ $in }}"></textarea></label>
            <div class="sm:col-span-2"><button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button></div>
        </form>
    @endif

    {{-- Upload a new version --}}
    <form class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 space-y-3 max-w-3xl" data-upload
          x-data="{ busy: false, err: '', async send(e) {
                this.err = ''; const f = e.target; const file = f.file.files[0];
                if (!file) { this.err = 'Choose the PDF.'; return; }
                this.busy = true;
                try {
                    await import(@js(\Illuminate\Support\Facades\Vite::asset('resources/js/claim-forms.js'))); const mod = window.TTMedClaimForms;
                    const readable = await mod.makeReadable(file);
                    const fd = new FormData(f);
                    if (readable) fd.append('readable', readable);
                    const r = await fetch(@js(route('platform.claim-forms.upload', $form->id)), { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                    const j = await r.json().catch(() => ({}));
                    if (!r.ok) { this.err = j.error || j.message || 'Upload failed.'; this.busy = false; return; }
                    window.location = j.map_url;
                } catch (x) { this.err = 'Upload failed: ' + x.message; this.busy = false; }
          } }" x-on:submit.prevent="send($event)">
        <h2 class="text-sm font-semibold text-slate-900">{{ $hasPrevious ? 'Upload a new version' : 'Upload the blank form' }}</h2>
        <p class="text-xs text-slate-500">The insurer's blank PDF. It goes in as a draft; the live version keeps being used until you make the new one live.</p>
        <input type="file" name="file" accept="application/pdf" class="block text-sm" data-file>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-sm text-slate-700">Version name<input name="revision_label" required class="{{ $in }}" placeholder="As printed on the form, e.g. Rev. 03/2024" data-label></label>
            <label class="text-sm text-slate-700">Insurer's date for this version (optional)<input type="date" name="revision_date" max="{{ today()->toDateString() }}" class="{{ $in }}"></label>
        </div>
        <label class="block text-sm text-slate-700">What changed (optional)<input name="change_note" class="{{ $in }}" placeholder="e.g. New section for dental, policy number box moved"></label>
        @if($hasPrevious)<label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="copy_layout" value="1" checked class="rounded border-slate-300"> Start from the previous version's boxes (most revisions only move a few)</label>@endif
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <button type="submit" class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50" :disabled="busy" data-upload-btn>
            <span x-show="!busy">Upload and place the boxes</span><span x-show="busy">Uploading…</span></button>
    </form>

    {{-- Version history --}}
    <div class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 overflow-hidden">
        <h2 class="px-5 py-3 border-b border-slate-100 text-sm font-semibold text-slate-900">Versions</h2>
        @if($form->revisions->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-slate-500">No versions uploaded yet.</p>
        @else
        <table class="w-full text-sm" data-revisions>
            <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                <th class="px-4 py-2 font-medium">Version</th><th class="px-4 py-2 font-medium">Insurer's date</th><th class="px-4 py-2 font-medium">Uploaded</th>
                <th class="px-4 py-2 font-medium">Status</th><th class="px-4 py-2 font-medium">Boxes</th><th class="px-4 py-2 font-medium text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach($form->revisions as $r)
                <tr wire:key="r-{{ $r->id }}" data-revision="{{ $r->status }}">
                    <td class="px-4 py-2.5 align-top"><span class="font-medium text-slate-900">{{ $r->revision_label }}</span>
                        @if($r->change_note)<span class="block text-xs text-slate-500">{{ $r->change_note }}</span>@endif
                        <span class="block text-[11px] text-slate-400">{{ $r->original_name }} · {{ count($r->pages ?? []) }} page{{ count($r->pages ?? []) === 1 ? '' : 's' }} · {{ number_format($r->file_size / 1024) }} KB</span></td>
                    <td class="px-4 py-2.5 align-top text-slate-600">{{ $r->revision_date?->format('j M Y') ?? '—' }}</td>
                    <td class="px-4 py-2.5 align-top text-slate-600 whitespace-nowrap">{{ $r->created_at->format('j M Y H:i') }}<span class="block text-xs text-slate-400">{{ $r->uploader?->name }}</span></td>
                    <td class="px-4 py-2.5 align-top"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge[$r->status] ?? '' }}">{{ \App\Models\Platform\ClaimFormRevision::STATUS_LABELS[$r->status] ?? $r->status }}</span>
                        @if($r->published_at)<span class="block text-[11px] text-slate-500 mt-1">Live {{ $r->published_at->format('j M Y') }}@if($r->publisher) by {{ $r->publisher->name }}@endif</span>@endif
                        @if($r->superseded_at)<span class="block text-[11px] text-slate-500">{{ $r->status === 'withdrawn' ? 'Withdrawn' : 'Replaced' }} {{ $r->superseded_at->format('j M Y') }}</span>@endif</td>
                    <td class="px-4 py-2.5 align-top text-slate-600">{{ count($r->fields ?? []) }}</td>
                    <td class="px-4 py-2.5 align-top text-right text-xs space-x-2 whitespace-nowrap">
                        <a href="{{ route('platform.claim-forms.map', $r->id) }}" class="font-medium text-blue-600 hover:underline">{{ $r->isDraft() ? 'Place boxes' : 'View boxes' }}</a>
                        <a href="{{ route('platform.claim-forms.test', $r->id) }}" target="_blank" class="text-blue-600 hover:underline">Test print</a>
                        <a href="{{ route('platform.claim-forms.file', $r->id) }}" target="_blank" class="text-slate-600 hover:underline">Original</a>
                        <button type="button" wire:click="editDetails({{ $r->id }})" class="text-slate-600 hover:underline">Details</button>
                        @if($r->status !== 'published')<button type="button" wire:click="publish({{ $r->id }})" wire:confirm="Make {{ $r->revision_label }} the live version? Centres will print it from now on{{ $form->current ? ', and ' . $form->current->revision_label . ' will be kept as replaced' : '' }}." class="font-semibold text-green-700 hover:underline" data-publish>Make live</button>@endif
                        @if($r->status === 'published')<button type="button" wire:click="withdraw({{ $r->id }})" wire:confirm="Withdraw it with no replacement? Centres won't be able to print this form." class="text-red-600 hover:underline">Withdraw</button>@endif
                        <button type="button" wire:click="copy({{ $r->id }})" class="text-slate-600 hover:underline">Copy as draft</button>
                        @if($r->isDraft())<button type="button" wire:click="deleteDraft({{ $r->id }})" wire:confirm="Delete this draft?" class="text-red-600 hover:underline">Delete</button>@endif
                    </td>
                </tr>
                @if($editRev === $r->id)
                    <tr><td colspan="6" class="bg-slate-50 px-4 py-3">
                        <form wire:submit="saveRevDetails" class="flex flex-wrap items-end gap-3">
                            <label class="text-xs text-slate-600">Version name<input wire:model="revDetails.label" class="mt-1 block w-48 rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                            <label class="text-xs text-slate-600">Insurer's date<input type="date" wire:model="revDetails.date" class="mt-1 block rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                            <label class="text-xs text-slate-600 flex-1">What changed<input wire:model="revDetails.note" class="mt-1 block w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                            <button type="submit" class="rounded-md bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white">Save</button>
                            <button type="button" wire:click="$set('editRev', null)" class="text-sm text-slate-500">Cancel</button>
                        </form>
                    </td></tr>
                @endif
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
