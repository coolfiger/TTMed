@php $p = $invoice->patient; $in = 'w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm'; @endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Insurance claim form · {{ $invoice->invoice_number }}</h1>
            <p class="text-xs mt-0.5 opacity-50">{{ $p?->first_name }} {{ $p?->last_name }} · {{ $provider?->name ?? 'No insurer on this invoice' }}@if($p?->insurance_policy_number) · policy {{ $p->insurance_policy_number }}@endif</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('tenant.claim-forms.summary', $invoice->id) }}" target="_blank" class="text-sm font-medium opacity-80 hover:opacity-100" data-summary>Claim summary sheet</a>
            <a href="{{ route('tenant.billing.invoice.edit', [$invoice->patient_id, $invoice->id]) }}" class="text-sm font-medium opacity-80 hover:opacity-100">Back to the invoice →</a>
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-5xl">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800" data-message>{{ $message }}
            @if($printedId) <a href="{{ route('tenant.claim-forms.view', $printedId) }}" target="_blank" class="font-semibold underline">Open the PDF</a>@endif</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-error>{{ $error }}</div>@endif

        <section class="bg-white rounded-xl border border-slate-200 px-5 py-4 flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm">
                @if($form && $rev)
                    <p class="font-semibold text-slate-900">{{ $form->insurer }}: {{ $form->title }}</p>
                    <p class="text-xs text-slate-500">Version {{ $rev->revision_label }}@if($rev->revision_date) · insurer's date {{ $rev->revision_date->format('j M Y') }}@endif · in use since {{ $rev->published_at?->format('j M Y') }}</p>
                @elseif($library->isEmpty())
                    <p class="text-slate-600">There are no claim forms in TTMed's library yet. Print the claim summary sheet and attach it to the insurer's form.</p>
                @else
                    <p class="text-slate-700">{{ $provider ? $provider->name . " isn't linked to a claim form yet." : 'This invoice has no insurer.' }} Choose the form to use{{ $provider ? ', or link it under Insurance → ' . $provider->name . " so it's picked automatically" : '' }}.</p>
                @endif
            </div>
            @if($library->isNotEmpty())
                <select x-data x-on:change="$wire.choose(Number($event.target.value))" class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm" data-choose-form>
                    <option value="">{{ $form ? 'Use a different form…' : 'Choose a form…' }}</option>
                    @foreach($library as $f)<option value="{{ $f->id }}" @selected($f->id === $formId)>{{ $f->insurer }}: {{ $f->title }}</option>@endforeach
                </select>
            @endif
        </section>

        @if($stale)<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-900">A newer version of this form went live. <button type="button" wire:click="refill" class="font-semibold underline">Use it</button></div>@endif

        @if($form && $rev)
            <form wire:submit="print" class="bg-white rounded-xl border border-slate-200" data-fill>
                <div class="flex items-center justify-between px-5 py-3 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-slate-900">Check what will be printed</h2>
                    <button type="button" wire:click="refill" class="text-xs text-slate-500 hover:underline">Fill in again from the visit</button>
                </div>
                <div class="divide-y divide-slate-100">
                    @php $page = null; @endphp
                    @foreach($fields as $f)
                        @if(count($rev->pages ?? []) > 1 && $page !== $f['page'])
                            @php $page = $f['page']; @endphp
                            <div class="bg-slate-50 px-5 py-1.5 text-xs font-semibold text-slate-500">Page {{ $page + 1 }}</div>
                        @endif
                        <div class="grid grid-cols-3 gap-4 px-5 py-2 items-start" wire:key="v-{{ $f['id'] }}" data-field="{{ $f['type'] }}">
                            <label for="v-{{ $f['id'] }}" class="pt-1.5 text-sm {{ in_array($f['type'], ['manual', 'check'], true) ? 'text-amber-800 font-medium' : 'text-slate-600' }}">{{ \App\ClaimForms\ClaimFields::boxLabel($f) }}</label>
                            <div class="col-span-2">
                                @if($f['type'] === 'check')
                                    <input id="v-{{ $f['id'] }}" type="checkbox" wire:model="values.{{ $f['id'] }}" class="mt-2 rounded border-slate-300">
                                @elseif($f['type'] === 'list')
                                    <textarea id="v-{{ $f['id'] }}" wire:model="values.{{ $f['id'] }}" rows="{{ min(6, max(2, $f['rows'] ?? 3)) }}" class="{{ $in }}"></textarea>
                                    <p class="text-[11px] text-slate-400">One per line; the form has room for {{ $f['rows'] ?? 5 }}.</p>
                                @else
                                    <input id="v-{{ $f['id'] }}" wire:model="values.{{ $f['id'] }}" class="{{ $in }} {{ $f['type'] === 'manual' && blank($values[$f['id']] ?? '') ? 'border-amber-300 bg-amber-50/40' : '' }}">
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-3 px-5 py-3 border-t border-slate-100">
                    <button type="submit" class="btn btn-primary btn-sm" data-print>Print the claim form</button>
                    <span class="text-xs text-slate-500">Highlighted questions aren't in the record: answer them or leave them blank for the patient. The doctor still signs and stamps the printed form.</span>
                </div>
            </form>
        @endif

        @if($prints->isNotEmpty())
            <section class="bg-white rounded-xl border border-slate-200" data-prints>
                <h2 class="px-5 py-3 border-b border-slate-100 text-sm font-bold text-slate-900">Printed for this invoice</h2>
                <ul class="divide-y divide-slate-100">
                    @foreach($prints as $pr)
                        <li class="px-5 py-2 flex items-center justify-between text-sm"><span>{{ $pr->created_at->format('d M Y H:i') }} · {{ $pr->form_title }} ({{ $pr->revision_label }}) · {{ $pr->printedBy?->name }}</span>
                            <a href="{{ route('tenant.claim-forms.view', $pr->id) }}" target="_blank" class="text-blue-600 hover:underline">Open</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
