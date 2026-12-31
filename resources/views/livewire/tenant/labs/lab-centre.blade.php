@php
    $stageBadge = ['to_collect' => 'bg-amber-50 text-amber-800', 'scheduled' => 'bg-slate-100 text-slate-700', 'to_send' => 'bg-indigo-50 text-indigo-700',
        'in_house' => 'bg-teal-50 text-teal-700', 'at_lab' => 'bg-blue-50 text-blue-700', 'results_in' => 'bg-emerald-50 text-emerald-700',
        'reviewed' => 'bg-slate-100 text-slate-500', 'cancelled' => 'bg-slate-100 text-slate-400'];
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Labs</h1>
            <p class="text-xs mt-0.5 opacity-50">Lab orders from ordering to results, for in-house and outside-lab tests</p>
        </div>
        <div class="flex items-center gap-2">
            @if($canManage)<a href="{{ route('tenant.settings.labs') }}" class="text-sm font-medium opacity-80 hover:opacity-100">Tests &amp; prices →</a>@endif
            @if($canOrder)<button type="button" wire:click="startNew" class="btn btn-primary btn-sm" data-new-lab-order>New lab order</button>@endif
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800" data-lab-message>{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-lab-error>{{ $error }}</div>@endif

        @if($showNew)
            <section class="bg-white rounded-xl border border-slate-200 p-5 max-w-3xl">
                @if(!$newPatientId)
                    <label class="block text-sm font-semibold text-slate-800">Which patient?</label>
                    <input type="search" wire:model.live.debounce.300ms="patientSearch" placeholder="Name, patient number, ID or phone" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" data-lab-patient-search>
                    @if($patients->isNotEmpty())
                        <ul class="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200">
                            @foreach($patients as $p)
                                <li><button type="button" wire:click="pickPatient({{ $p->id }})" class="w-full px-3 py-2 text-left text-sm hover:bg-slate-50">{{ $p->first_name }} {{ $p->last_name }} <span class="text-slate-500">· {{ $p->patient_number }}@if($p->date_of_birth) · {{ $p->date_of_birth->format('d M Y') }}@endif</span></button></li>
                            @endforeach
                        </ul>
                    @endif
                @else
                    <livewire:tenant.labs.order-labs :patient-id="$newPatientId" :key="'ol-'.$newPatientId" />
                @endif
            </section>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            @foreach(\App\Labs\LabWorkflow::STAGES + ['overdue' => 'Overdue results'] as $k => $label)
                <button type="button" wire:click="$set('stage', '{{ $k }}')" data-stage="{{ $k }}"
                        class="rounded-full px-3 py-1 text-xs font-medium {{ $stage === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
                    {{ $label }}@if(!empty($counts[$k])) <span class="ml-0.5 opacity-70">{{ $counts[$k] }}</span>@endif</button>
            @endforeach
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Patient or order number" class="ml-auto w-64 rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
            <label class="flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" wire:model.live="mine" class="rounded border-slate-300"> Ordered by me</label>
        </div>

        <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            @if($orders->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-slate-500">Nothing here.</p>
            @else
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr>
                    <th class="px-4 py-2 font-medium">Patient</th><th class="px-4 py-2 font-medium">Tests</th><th class="px-4 py-2 font-medium">Ordered</th>
                    <th class="px-4 py-2 font-medium">Status</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                @foreach($orders as $o)
                    @php $st = \App\Labs\LabWorkflow::stage($o); @endphp
                    <tr wire:key="o-{{ $o->id }}" class="align-top" data-lab-order="{{ $o->order_number }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('tenant.labs.order', $o->id) }}" class="font-medium text-slate-900 hover:text-blue-700 hover:underline" data-open-order>{{ $o->patient?->first_name }} {{ $o->patient?->last_name }}</a>
                            <p class="text-xs text-slate-500">{{ $o->patient?->patient_number }} · {{ $o->order_number }}</p>
                            @if($o->results->contains('is_critical', true) && $o->status !== 'results_reviewed')<span class="mt-1 inline-block rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white">CRITICAL</span>@endif
                            @if($o->order_type === 'stat')<span class="mt-1 inline-block rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-bold text-red-700">URGENT</span>@endif
                            @if($o->fasting)<span class="mt-1 inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">Fasting</span>@endif
                        </td>
                        <td class="px-4 py-3">
                            <ul class="space-y-0.5">
                                @foreach($o->items as $i)
                                    <li class="text-slate-700">{{ $i->test_name }} <span class="text-[10px] font-semibold {{ $i->performed_by === 'in_house' ? 'text-teal-700' : 'text-indigo-700' }}">{{ $i->performed_by === 'in_house' ? 'in-house' : 'outside' }}</span></li>
                                @endforeach
                            </ul>
                            @if($o->patient_instructions)<p class="mt-1 text-xs text-slate-500">Patient: {{ $o->patient_instructions }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                            {{ $o->ordered_at?->format('d M H:i') }}<br>{{ $o->orderedBy?->name }}
                            @if($o->scheduled_for)<br><span class="font-semibold text-slate-800">Due {{ $o->scheduled_for->isToday() ? 'today' : $o->scheduled_for->format('D j M') }}</span>@endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $stageBadge[$st] ?? '' }}">{{ \App\Labs\LabWorkflow::STAGES[$st] ?? $o->status_label }}</span>
                            @if($o->collected_at)<p class="mt-1 text-[11px] text-slate-500">Collected {{ $o->collected_at->format('d M H:i') }}</p>@endif
                            @if($o->sent_to_lab_at)<p class="text-[11px] text-slate-500">Sent {{ $o->sent_to_lab_at->format('d M H:i') }}@if($o->partner) to {{ $o->partner->name }}@endif</p>@endif
                            @if($o->cancel_reason)<p class="text-[11px] text-slate-500">{{ $o->cancel_reason }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($o->status !== 'cancelled' && in_array($st, ['to_collect', 'to_send'], true))
                                <a href="{{ route('tenant.labs.print.labels', $o->id) }}" target="_blank" class="mr-1 text-xs text-slate-500 hover:text-slate-800" title="Specimen labels">Labels</a>
                                <a href="{{ route('tenant.labs.print.form', $o->id) }}" target="_blank" class="mr-2 text-xs text-slate-500 hover:text-slate-800" title="Lab request form">Form</a>
                            @endif
                            @if($canCollect && $o->status === 'pending')
                                <button type="button" wire:click="collect({{ $o->id }})" wire:confirm="Specimen taken for {{ $o->patient?->first_name }}? The tests are charged now." class="btn btn-primary btn-sm" data-collect>Specimen taken</button>
                            @endif
                            @if($canCollect && $st === 'to_send')
                                <button type="button" wire:click="startSend({{ $o->id }})" class="btn btn-primary btn-sm" data-send>Send to lab</button>
                            @endif
                            @if(in_array($st, ['in_house', 'at_lab', 'results_in'], true))
                                <a href="{{ route('tenant.labs.order', $o->id) }}" class="btn {{ $st === 'results_in' ? 'btn-primary' : 'btn-secondary' }} btn-sm">{{ $st === 'results_in' ? 'Review results' : 'Enter results' }}</a>
                            @endif
                            @if($o->status === 'pending' && ($canOrder || $canCollect))
                                <button type="button" wire:click="startCancel({{ $o->id }})" class="ml-1 text-xs text-slate-500 hover:text-red-700">Cancel</button>
                            @endif
                            @if($sendingId === $o->id)
                                <div class="mt-2 flex items-center justify-end gap-2">
                                    <select wire:model="partnerId" class="rounded-md border border-slate-300 bg-white px-2 py-1 text-sm"><option value="">Outside lab…</option>@foreach($partners as $pt)<option value="{{ $pt->id }}">{{ $pt->name }}</option>@endforeach</select>
                                    <button type="button" wire:click="send" class="rounded-md bg-slate-900 px-3 py-1 text-xs font-semibold text-white" data-confirm-send>Mark sent</button>
                                </div>
                                @if($partners->isEmpty())<p class="mt-1 text-[11px] text-slate-500">Add your outside labs in Tests &amp; prices to choose one here.</p>@endif
                            @endif
                            @if($cancellingId === $o->id)
                                <div class="mt-2 flex items-center justify-end gap-2">
                                    <input type="text" wire:model="cancelReason" placeholder="Reason" class="w-44 rounded-md border border-slate-300 px-2 py-1 text-sm">
                                    <button type="button" wire:click="cancel" class="rounded-md bg-red-600 px-3 py-1 text-xs font-semibold text-white">Cancel order</button>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="px-4 py-3">{{ $orders->links() }}</div>
            @endif
        </section>
    </div>
</div>
