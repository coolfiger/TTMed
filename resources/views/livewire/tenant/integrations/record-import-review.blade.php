@php
    $badge = [
        'linked' => 'bg-emerald-100 text-emerald-800', 'matched' => 'bg-emerald-100 text-emerald-800',
        'possible' => 'bg-amber-100 text-amber-800', 'conflict' => 'bg-red-100 text-red-800',
        'new' => 'bg-blue-100 text-blue-800', 'unresolved' => 'bg-slate-200 text-slate-700',
    ];
    $statusBadge = ['pending' => 'bg-amber-50 text-amber-700', 'imported' => 'bg-emerald-50 text-emerald-700', 'duplicate' => 'bg-slate-100 text-slate-600', 'rejected' => 'bg-slate-100 text-slate-500', 'failed' => 'bg-red-50 text-red-700'];
    $fieldNames = ['first_name' => 'First name', 'last_name' => 'Last name', 'middle_name' => 'Middle name', 'gender' => 'Sex', 'date_of_birth' => 'Date of birth',
        'national_id' => 'National ID', 'passport_number' => 'Passport', 'phone_primary' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'city' => 'City', 'blood_type' => 'Blood type'];
    $sel = 'rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm';
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Record import review</h1>
            <p class="text-xs mt-0.5 opacity-50">Records from outside EMR/EHR systems waiting to be merged into TTMed</p>
        </div>
        @if(Auth::guard('tenant')->user()?->hasPermission('settings.manage'))
            <a href="{{ route('tenant.settings.integrations', ['tab' => $kind]) }}" class="text-sm font-medium opacity-80 hover:opacity-100">Source settings →</a>
        @endif
    </div>

    <div class="bg-white border-b border-slate-200 px-6 py-3 flex flex-wrap items-end gap-3">
        <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">System</span>
            <select wire:model.live="kind" class="{{ $sel }}">@foreach($kinds as $k)<option value="{{ $k }}">{{ strtoupper($k) }}</option>@endforeach</select></label>
        <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Source</span>
            <select wire:model.live="sourceId" class="{{ $sel }}"><option value="0">All sources</option>@foreach($sources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
        <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Records</span>
            <select wire:model.live="type" class="{{ $sel }}">
                <option value="patient">Patients ({{ $counts['patient'] ?? 0 }} pending)</option>
                <option value="clinical">Clinical data ({{ $counts['clinical'] ?? 0 }} pending)</option>
            </select></label>
        <label class="block"><span class="block text-xs font-medium text-slate-500 mb-1">Status</span>
            <select wire:model.live="status" class="{{ $sel }}">
                @foreach(['pending' => 'Pending', 'failed' => 'Failed', 'imported' => 'Imported', 'duplicate' => 'Duplicates', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
            </select></label>
        <div class="ml-auto">
            @if($moduleOn)
            <button wire:click="importConfident" wire:confirm="Import every exact match, new patient, and clinical record for already-linked patients? Possible matches and conflicts are left for you."
                    wire:loading.attr="disabled" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-lg">
                <span wire:loading.remove wire:target="importConfident">Import all confident</span><span wire:loading wire:target="importConfident">Importing…</span>
            </button>
            @endif
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-3">
        @unless($moduleOn)
            <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">EMR and EHR record import are switched off for this centre. An administrator can turn them on in Settings → Integrations → Modules.</div>
        @endunless
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800">{{ $error }}</div>@endif

        @forelse($records as $r)
            @php $p = $r->payload ?? []; @endphp
            <div class="bg-white rounded-xl border {{ $r->match_status === 'conflict' ? 'border-red-200' : 'border-slate-200' }} p-4" wire:key="sr-{{ $r->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-900">
                            {{ $r->label() }}
                            @if($r->resource_type !== 'patient')<span class="text-xs font-normal text-slate-500">· {{ $r->resource_type }}</span>@endif
                        </p>
                        <p class="text-xs text-slate-500 mt-0.5">
                            {{ $r->source?->name }} · external ID {{ \Illuminate\Support\Str::limit($r->external_patient_id ?? $r->external_id, 40) }} · received {{ $r->created_at->format('d M Y H:i') }}
                        </p>
                        @if($r->resource_type === 'patient')
                            <p class="text-xs text-slate-600 mt-1.5">
                                {{ isset($p['date_of_birth']) ? 'DOB ' . \Carbon\Carbon::parse($p['date_of_birth'])->format('d M Y') : 'No DOB' }}
                                · {{ ['M' => 'Male', 'F' => 'Female', 'O' => 'Other'][$p['gender'] ?? ''] ?? 'Sex not given' }}
                                @if(!empty($p['national_id'])) · ID {{ $p['national_id'] }} @endif
                                @if(!empty($p['phone_primary'])) · {{ $p['phone_primary'] }} @endif
                            </p>
                        @elseif($r->payload)
                            <p class="text-xs text-slate-600 mt-1.5">{{ collect($p)->except(['title'])->map(fn ($v, $k) => str_replace('_', ' ', $k) . ': ' . (is_bool($v) ? ($v ? 'yes' : 'no') : $v))->implode(' · ') }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if($r->match_status)<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $badge[$r->match_status] ?? 'bg-slate-100' }}">{{ $r->match_status }}{{ $r->match_score ? ' · ' . $r->match_score . '%' : '' }}</span>@endif
                        <span class="text-[11px] font-medium px-2 py-0.5 rounded-full {{ $statusBadge[$r->status] ?? '' }}">{{ $r->status }}</span>
                    </div>
                </div>

                @if($r->resource_type === 'patient' && $r->patient)
                    <div class="mt-3 rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-xs text-slate-700">
                        <span class="font-semibold">{{ $r->status === 'imported' ? 'Linked to' : 'Suggested TTMed patient' }}:</span>
                        <a href="{{ route('tenant.patients.show', $r->patient->id) }}" target="_blank" class="text-blue-700 hover:underline">{{ $r->patient->first_name }} {{ $r->patient->last_name }}</a>
                        · {{ $r->patient->patient_number }} · DOB {{ $r->patient->date_of_birth?->format('d M Y') ?? '—' }}{{ $r->patient->national_id ? ' · ID ' . $r->patient->national_id : '' }}
                        @if($r->match_reason) <span class="text-slate-500">— {{ $r->match_reason }}</span>@endif
                    </div>
                @elseif($r->match_reason && $r->resource_type === 'patient')
                    <p class="mt-2 text-xs text-slate-500">{{ $r->match_reason }}</p>
                @endif

                @if($r->differences)
                    <div class="mt-2 text-xs">
                        <p class="font-semibold text-amber-800">Differs from TTMed (TTMed values are kept):</p>
                        <ul class="mt-1 space-y-0.5 text-slate-700">
                            @foreach($r->differences as $f => $d)
                                <li>{{ $fieldNames[$f] ?? $f }}: TTMed <b>{{ $d['ttmed'] }}</b> · external <b>{{ $d['external'] }}</b></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($r->result && $r->status !== 'pending')<p class="mt-2 text-xs text-slate-500">{{ $r->result }}</p>@endif
                @if($r->status === 'pending' && $r->match_status === 'unresolved')<p class="mt-2 text-xs text-slate-500">Waiting for this patient's demographic record to be imported or linked.</p>@endif

                @if($moduleOn && in_array($r->status, ['pending', 'failed'], true))
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if($r->resource_type === 'patient')
                            @if($r->matched_patient_id)
                                <button wire:click="approve({{ $r->id }})" class="text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg">Link to suggested patient</button>
                            @endif
                            <button wire:click="startLink({{ $r->id }})" class="text-xs border border-slate-300 hover:bg-slate-50 px-3 py-1.5 rounded-lg">Link to another patient…</button>
                            <button wire:click="createNew({{ $r->id }})" wire:confirm="Create a new TTMed patient from this record?" class="text-xs border border-slate-300 hover:bg-slate-50 px-3 py-1.5 rounded-lg">Create new patient</button>
                        @elseif($r->match_status !== 'unresolved')
                            <button wire:click="approve({{ $r->id }})" class="text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg">Import</button>
                        @endif
                        <button wire:click="reject({{ $r->id }})" class="text-xs text-red-600 border border-red-200 hover:bg-red-50 px-3 py-1.5 rounded-lg">Reject</button>
                    </div>
                    @if($linkingId === $r->id)
                        <div class="mt-3 rounded-lg border border-blue-200 bg-blue-50 p-3">
                            <input wire:model.live.debounce.300ms="patientSearch" type="text" placeholder="Search TTMed by name, patient number or national ID" class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm" autofocus>
                            <div class="mt-2 space-y-1">
                                @foreach($candidates as $c)
                                    <button wire:click="linkTo({{ $c->id }})" wire:confirm="Link this external record to {{ $c->first_name }} {{ $c->last_name }} ({{ $c->patient_number }})?" class="w-full text-left text-sm bg-white hover:bg-blue-100 border border-slate-200 rounded-md px-3 py-1.5">
                                        {{ $c->first_name }} {{ $c->last_name }} · {{ $c->patient_number }} · DOB {{ $c->date_of_birth?->format('d M Y') ?? '—' }}{{ $c->national_id ? ' · ID ' . $c->national_id : '' }}
                                    </button>
                                @endforeach
                                @if(strlen(trim($patientSearch)) >= 2 && $candidates->isEmpty())<p class="text-xs text-slate-500">No patients found.</p>@endif
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        @empty
            <div class="bg-white rounded-xl border border-dashed border-slate-300 px-6 py-12 text-center text-sm text-slate-500">Nothing here. {{ $status === 'pending' ? 'All staged records have been handled.' : '' }}</div>
        @endforelse

        <div>{{ $records->links() }}</div>
    </div>
</div>
