@php
    $flagStyle = ['normal' => 'text-slate-500', 'low' => 'text-blue-700 font-semibold', 'high' => 'text-amber-700 font-semibold', 'abnormal' => 'text-amber-700 font-semibold',
        'critical_low' => 'text-red-700 font-bold', 'critical_high' => 'text-red-700 font-bold'];
    $steps = [
        ['Ordered', $order->ordered_at, $order->orderedBy?->name],
        ['Specimen taken', $order->collected_at, null],
        $order->hasExternal() ? ['Sent to the lab', $order->sent_to_lab_at, $order->partner?->name] : null,
        ['Results in', $order->results_received_at, null],
        ['Reviewed', $order->reviewed_at, $order->reviewedBy?->name],
    ];
    $critical = $order->results->where('is_critical', true);
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div class="min-w-0">
            <h1 class="text-lg font-bold truncate">{{ $order->patient?->first_name }} {{ $order->patient?->last_name }} · {{ $order->order_number }}</h1>
            <p class="text-xs mt-0.5 opacity-50">{{ $order->patient?->patient_number }} · {{ \App\Labs\LabWorkflow::STAGES[$stage] ?? $order->status_label }}@if($order->order_type === 'stat') · urgent @endif @if($order->fasting) · fasting @endif</p>
        </div>
        <div class="flex items-center gap-3">
            @if($order->status !== 'cancelled')
                <a href="{{ route('tenant.labs.print.form', $order->id) }}" target="_blank" class="text-sm font-medium opacity-80 hover:opacity-100" data-print-form>Request form</a>
                <a href="{{ route('tenant.labs.print.labels', $order->id) }}" target="_blank" class="text-sm font-medium opacity-80 hover:opacity-100" data-print-labels>Labels</a>
            @endif
            <a href="{{ route('tenant.labs.patient', $order->patient_id) }}" class="text-sm font-medium opacity-80 hover:opacity-100">All results for this patient →</a>
            <a href="{{ route('tenant.labs.index') }}" class="text-sm font-medium opacity-80 hover:opacity-100">Labs →</a>
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800" data-lab-message>{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-lab-error>{{ $error }}</div>@endif
        @if($critical->isNotEmpty() && !$reviewed)
            <div class="rounded-lg bg-red-600 px-4 py-3 text-sm text-white" data-critical>
                <strong>Critical result{{ $critical->count() > 1 ? 's' : '' }}:</strong> {{ $critical->map(fn ($r) => $r->test_name . ' ' . $r->value . ' ' . $r->value_unit)->implode(', ') }}. Tell the doctor now.
            </div>
        @endif
        @if($overdue)<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-900">Results are overdue: the specimen was taken {{ $order->collected_at->diffForHumans() }}. Check with {{ $order->partner?->name ?? 'the lab' }}.</div>@endif

        {{-- Progress --}}
        <ol class="flex flex-wrap gap-2">
            @foreach(array_filter($steps) as [$label, $at, $who])
                <li class="rounded-lg border px-3 py-2 text-xs {{ $at ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-slate-200 bg-white text-slate-400' }}">
                    <span class="font-semibold">{{ $label }}</span>@if($at)<br>{{ $at->format('d M H:i') }}@if($who) · {{ $who }}@endif @endif
                </li>
            @endforeach
        </ol>

        @if($order->clinical_notes || $order->patient_instructions || $order->scheduled_for)
            <div class="bg-white rounded-xl border border-slate-200 px-5 py-3 text-sm text-slate-700 space-y-1">
                @if($order->scheduled_for)<p><span class="text-slate-500">Collect on:</span> {{ $order->scheduled_for->format('l j F Y') }}</p>@endif
                @if($order->clinical_notes)<p><span class="text-slate-500">Clinical notes:</span> {{ $order->clinical_notes }}</p>@endif
                @if($order->patient_instructions)<p><span class="text-slate-500">Patient instructions:</span> {{ $order->patient_instructions }}</p>@endif
            </div>
        @endif

        @if($canCollect && $order->status === 'pending')
            <div class="bg-white rounded-xl border border-slate-200 px-5 py-3 flex items-center justify-between"><span class="text-sm text-slate-700">Waiting for the specimen.</span>
                <button type="button" wire:click="collect" wire:confirm="Specimen taken? The tests are charged now." class="btn btn-primary btn-sm">Specimen taken</button></div>
        @elseif($canCollect && $stage === 'to_send')
            <div class="bg-white rounded-xl border border-slate-200 px-5 py-3 flex flex-wrap items-center justify-between gap-3"><span class="text-sm text-slate-700">Specimen taken. Send it to the outside lab.</span>
                <span class="flex items-center gap-2"><select wire:model="partnerId" class="rounded-md border border-slate-300 bg-white px-2 py-1 text-sm"><option value="">Outside lab…</option>@foreach($partners as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                    <button type="button" wire:click="send" class="btn btn-primary btn-sm">Mark sent</button></span></div>
        @endif

        {{-- Results --}}
        <section class="bg-white rounded-xl border border-slate-200">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">Results</h2>
                @if($order->results->isNotEmpty())<livewire:tenant.email-document type="lab_report" :doc-id="$order->id" size="sm" align="right" :key="'em-lab-'.$order->id" />@endif
            </div>
            <form wire:submit="saveResults">
                <table class="w-full text-sm" data-results-table>
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                        <th class="px-4 py-2 font-medium">Test</th><th class="px-4 py-2 font-medium">Result</th><th class="px-4 py-2 font-medium">Unit</th>
                        <th class="px-4 py-2 font-medium">Reference range</th><th class="px-4 py-2 font-medium">Flag</th><th class="px-4 py-2 font-medium">Comment</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @php $lastItem = null; @endphp
                    @foreach($rows as $r)
                        @if($r['item']->lab_panel_id && $lastItem !== $r['item']->id)
                            <tr class="bg-slate-50/60"><td colspan="6" class="px-4 py-1.5 text-xs font-semibold text-slate-600">{{ $r['item']->test_name }}</td></tr>
                        @endif
                        @php $lastItem = $r['item']->id; $res = $r['result']; $editable = $canEnter && (!$reviewed || $amending); @endphp
                        <tr wire:key="r-{{ $r['key'] }}" data-result-row="{{ $r['test']?->code }}">
                            <td class="px-4 py-2 {{ $r['item']->lab_panel_id ? 'pl-8' : '' }}">{{ $r['test']?->name ?? $r['item']->test_name }}
                                @if($res?->amended_at)<span class="block text-[11px] text-amber-700">Amended {{ $res->amended_at->format('d M H:i') }} (was {{ $res->previous_value }}): {{ $res->amend_reason }}</span>@endif</td>
                            <td class="px-4 py-2">@if($editable)<input wire:model="values.{{ $r['key'] }}.value" class="w-32 rounded-md border border-slate-300 px-2 py-1 text-sm" data-result-input>@else<span class="font-medium">{{ $res?->value ?? '—' }}</span>@endif</td>
                            <td class="px-4 py-2">@if($editable)<input wire:model="values.{{ $r['key'] }}.unit" class="w-24 rounded-md border border-slate-300 px-2 py-1 text-sm">@else{{ $res?->value_unit }}@endif</td>
                            <td class="px-4 py-2 text-slate-600">{{ $res?->reference_range ?? \App\Labs\LabResults::referenceRange($r['test']) }}</td>
                            <td class="px-4 py-2"><span class="{{ $flagStyle[$res?->flag ?? 'normal'] }}" data-flag>{{ $res ? \App\Labs\LabResults::FLAGS[$res->flag] ?? $res->flag : '' }}</span></td>
                            <td class="px-4 py-2">@if($editable)<input wire:model="values.{{ $r['key'] }}.notes" class="w-full rounded-md border border-slate-300 px-2 py-1 text-sm">@else<span class="text-slate-600">{{ $res?->interpretation_notes }}</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if($canEnter && (!$reviewed || $amending))
                    <div class="flex flex-wrap items-end gap-3 px-5 py-3 border-t border-slate-100">
                        <label class="text-xs text-slate-600">Done by (lab)<input wire:model="performingLab" class="mt-1 block w-56 rounded-md border border-slate-300 px-2 py-1.5 text-sm"></label>
                        @if($amending)<label class="text-xs text-slate-600">Reason for amending<input wire:model="amendReason" class="mt-1 block w-72 rounded-md border border-slate-300 px-2 py-1.5 text-sm" placeholder="e.g. Lab issued a corrected report"></label>@endif
                        <button type="submit" class="btn btn-primary btn-sm" data-save-results>{{ $amending ? 'Save amendment' : 'Save results' }}</button>
                        <span class="text-xs text-slate-500">Flags are worked out from each test's range and critical limits. Leave a row blank if that result isn't back yet.</span>
                    </div>
                @elseif($canEnter && $reviewed)
                    <div class="px-5 py-3 border-t border-slate-100"><button type="button" wire:click="$set('amending', true)" class="text-sm text-slate-600 hover:underline">Amend a result</button>
                        <span class="text-xs text-slate-400">The earlier value and your reason are kept.</span></div>
                @endif
            </form>
        </section>

        {{-- Lab report files --}}
        <section class="bg-white rounded-xl border border-slate-200 px-5 py-4">
            <h2 class="text-sm font-bold text-slate-900">The lab's report</h2>
            @forelse($order->attachments as $a)
                <p class="mt-2 text-sm"><a href="{{ route('tenant.patient-files.view', ['type' => 'lab', 'id' => $a->id]) }}" target="_blank" class="font-medium text-blue-600 hover:underline">{{ $a->file_name }}</a>
                    <span class="text-xs text-slate-500">{{ $a->created_at->format('d M H:i') }}</span></p>
            @empty
                <p class="mt-1 text-sm text-slate-500">No report file yet.</p>
            @endforelse
            @if($canEnter)
                <form wire:submit="uploadReport" class="mt-3 flex flex-wrap items-center gap-3">
                    <input type="file" wire:model="report" accept="application/pdf,image/jpeg,image/png" class="text-sm">
                    <button type="submit" class="btn btn-secondary btn-sm" wire:loading.attr="disabled" wire:target="report,uploadReport">Add report</button>
                    @error('report')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    @if($order->status === 'partial_results')<button type="button" wire:click="markComplete" class="text-xs text-slate-600 hover:underline">The report covers everything: mark results complete</button>@endif
                </form>
            @endif
        </section>

        {{-- Review --}}
        @if($reviewed)
            <section class="bg-emerald-50 border border-emerald-200 rounded-xl px-5 py-3 text-sm text-emerald-900">
                Reviewed by {{ $order->reviewedBy?->name }} on {{ $order->reviewed_at?->format('d M Y H:i') }}.@if($order->review_note) {{ $order->review_note }}@endif
            </section>
        @elseif($canReview)
            <form wire:submit="review" class="bg-white rounded-xl border border-slate-200 px-5 py-4 space-y-2" data-review>
                <h2 class="text-sm font-bold text-slate-900">Doctor's review</h2>
                <textarea wire:model="reviewNote" rows="2" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" placeholder="Optional: what you'll tell the patient or do next"></textarea>
                <button type="submit" class="btn btn-primary btn-sm" data-review-btn>Mark as reviewed</button>
            </form>
        @endif
    </div>
</div>
