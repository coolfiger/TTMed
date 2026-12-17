@php
    use App\Livewire\Tenant\Patients\MedicalBackground as MB;
    $in   = 'w-full text-sm border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500';
    $grid = $compact ? 'grid grid-cols-1 gap-2' : 'grid grid-cols-1 sm:grid-cols-2 gap-2';
    $card = 'bg-white border border-slate-200 rounded-xl';
    $head = 'px-3.5 py-2 bg-slate-50 border-b border-slate-200 rounded-t-xl flex items-center justify-between gap-2';
    $ttl  = 'text-xs font-semibold uppercase tracking-wide text-slate-500';
    $add  = 'text-xs font-semibold text-blue-600 hover:text-blue-800';
    $save = 'rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 disabled:opacity-60';
    $cncl = 'rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-xs px-3 py-1.5';
    $err  = fn ($k) => $errors->first($k);
@endphp
<div class="space-y-3" data-medical-background>
    @if($message)
        <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-xs text-emerald-800" wire:key="msg-{{ md5($message) }}"
             x-data x-init="setTimeout(() => $el.remove(), 5000)">{{ $message }}</div>
    @endif

    {{-- ── Allergies ── --}}
    @if(in_array('allergies', $sections))
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <p class="{{ $ttl }} {{ $p->allergies->count() ? 'text-red-700' : '' }}">Allergies ({{ $p->allergies->count() }})</p>
            @if($canEdit && $adding !== 'allergy')<button type="button" wire:click="startAdding('allergy')" class="{{ $add }}">+ Add</button>@endif
        </div>
        @if($adding === 'allergy')
            <div class="p-3 bg-blue-50/60 border-b border-blue-100 space-y-2">
                <div class="{{ $grid }}">
                    <div class="{{ $compact ? '' : 'sm:col-span-2' }}">
                        <input wire:model="allergy.allergen" wire:keydown.enter.prevent="saveAllergy" placeholder="Allergen, e.g. Penicillin *" class="{{ $in }}" autofocus>
                        @if($e = $err('allergy.allergen'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <input wire:model="allergy.reaction" wire:keydown.enter.prevent="saveAllergy" placeholder="Reaction, e.g. rash" class="{{ $in }}">
                    <select wire:model="allergy.severity" class="{{ $in }}">
                        <option value="">Severity</option>
                        @foreach(MB::SEVERITIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="flex gap-2"><button type="button" wire:click="saveAllergy" wire:loading.attr="disabled" class="{{ $save }}">Save allergy</button><button type="button" wire:click="cancel" class="{{ $cncl }}">Cancel</button></div>
            </div>
        @endif
        <div class="px-3.5 py-1.5">
            @forelse($p->allergies as $a)
                <div class="flex items-start justify-between gap-2 py-1.5 border-b border-slate-50 last:border-0" wire:key="al-{{ $a->id }}">
                    <div class="text-sm min-w-0">
                        <span class="font-medium text-red-800">{{ $a->allergen }}</span>
                        @if($a->reaction)<span class="text-slate-500"> → {{ $a->reaction }}</span>@endif
                        @if($a->severity)
                            <span class="ml-1 text-[11px] px-1.5 py-0.5 rounded {{ in_array($a->severity, ['severe', 'life_threatening']) ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ MB::SEVERITIES[$a->severity] ?? $a->severity }}</span>
                        @endif
                    </div>
                    @if($canEdit)<button type="button" wire:click="removeAllergy({{ $a->id }})" wire:confirm="Remove {{ $a->allergen }} from the allergy list?" class="text-xs text-slate-400 hover:text-red-600 flex-shrink-0">Remove</button>@endif
                </div>
            @empty
                <p class="text-xs text-slate-400 italic py-2">No known allergies recorded.</p>
            @endforelse
        </div>
    </div>
    @endif

    {{-- ── Conditions ── --}}
    @if(in_array('conditions', $sections))
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <p class="{{ $ttl }}">Medical conditions ({{ $p->conditions->where('status', '!=', 'resolved')->count() }})</p>
            @if($canEdit && $adding !== 'condition')<button type="button" wire:click="startAdding('condition')" class="{{ $add }}">+ Add</button>@endif
        </div>
        @if($adding === 'condition')
            <div class="p-3 bg-blue-50/60 border-b border-blue-100 space-y-2">
                <div class="{{ $grid }}">
                    <div class="{{ $compact ? '' : 'sm:col-span-2' }}">
                        <input wire:model="condition.name" wire:keydown.enter.prevent="saveCondition" placeholder="Condition, e.g. Type 2 diabetes *" class="{{ $in }}" autofocus>
                        @if($e = $err('condition.name'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <select wire:model="condition.status" class="{{ $in }}">
                        @foreach(MB::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                    <div>
                        <input wire:model="condition.date" type="date" max="{{ now()->toDateString() }}" title="Date diagnosed (optional)" class="{{ $in }}">
                        @if($e = $err('condition.date'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <div class="{{ $compact ? '' : 'sm:col-span-2' }}">
                        <x-icd10-picker model="condition.icd10" text-model="condition.name" fill="empty" :input-class="$in"
                            placeholder="ICD-10 (optional): type a code or condition" wire:key="icd-cond-{{ $patientId }}" />
                        @if($e = $err('condition.icd10'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <input wire:model="condition.notes" placeholder="Notes" class="{{ $in }}">
                </div>
                <div class="flex gap-2"><button type="button" wire:click="saveCondition" wire:loading.attr="disabled" class="{{ $save }}">Save condition</button><button type="button" wire:click="cancel" class="{{ $cncl }}">Cancel</button></div>
            </div>
        @endif
        <div class="px-3.5 py-1.5">
            @forelse($p->conditions as $c)
                <div class="flex items-start justify-between gap-2 py-1.5 border-b border-slate-50 last:border-0" wire:key="co-{{ $c->id }}">
                    <div class="text-sm min-w-0 {{ $c->status === 'resolved' ? 'text-slate-400' : '' }}">
                        <span class="font-medium {{ $c->status === 'resolved' ? 'line-through' : 'text-slate-800' }}">{{ $c->condition_name }}</span>
                        @if($c->icd10_code)<span class="ml-1 text-xs font-mono text-blue-600" title="{{ $icdNames[$c->icd10_code] ?? '' }}">{{ $c->icd10_code }}</span>@endif
                        @if($c->diagnosed_date)<span class="text-xs text-slate-400"> · {{ $c->diagnosed_date->format('M Y') }}</span>@endif
                        @if($c->icd10_code && ($icdNames[$c->icd10_code] ?? null) && strcasecmp($icdNames[$c->icd10_code], $c->condition_name) !== 0)
                            <p class="text-xs text-slate-500">ICD-10 {{ $c->icd10_code }}: {{ $icdNames[$c->icd10_code] }}</p>
                        @endif
                        @if($c->notes)<p class="text-xs text-slate-500">{{ $c->notes }}</p>@endif
                    </div>
                    @if($canEdit)
                        <select wire:change="setConditionStatus({{ $c->id }}, $event.target.value)" aria-label="Status of {{ $c->condition_name }}"
                                class="text-[11px] border border-slate-200 rounded-md pl-1.5 pr-6 py-0.5 bg-white flex-shrink-0">
                            @foreach(MB::STATUSES as $k => $l)<option value="{{ $k }}" @selected($c->status === $k)>{{ $l }}</option>@endforeach
                        </select>
                    @else
                        <span class="text-[11px] text-slate-500 flex-shrink-0">{{ MB::STATUSES[$c->status] ?? $c->status }}</span>
                    @endif
                </div>
            @empty
                <p class="text-xs text-slate-400 italic py-2">No conditions recorded.</p>
            @endforelse
        </div>
    </div>
    @endif

    {{-- ── Medications ── --}}
    @if(in_array('medications', $sections))
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <p class="{{ $ttl }}">Current medications ({{ $p->medications->count() }})</p>
            @if($canEdit && $adding !== 'medication')<button type="button" wire:click="startAdding('medication')" class="{{ $add }}">+ Add</button>@endif
        </div>
        @if($adding === 'medication')
            <div class="p-3 bg-blue-50/60 border-b border-blue-100 space-y-2">
                <div class="{{ $grid }}">
                    <div class="{{ $compact ? '' : 'sm:col-span-2' }}">
                        <input wire:model="medication.name" wire:keydown.enter.prevent="saveMedication" placeholder="Medication, e.g. Metformin *" class="{{ $in }}" autofocus>
                        @if($e = $err('medication.name'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <input wire:model="medication.dosage" placeholder="Dose, e.g. 500 mg" class="{{ $in }}">
                    <input wire:model="medication.frequency" placeholder="How often, e.g. twice daily" class="{{ $in }}">
                    <input wire:model="medication.route" placeholder="Route, e.g. oral" class="{{ $in }}">
                    <input wire:model="medication.start" type="date" max="{{ now()->toDateString() }}" title="Started (optional)" class="{{ $in }}">
                </div>
                <div class="flex gap-2"><button type="button" wire:click="saveMedication" wire:loading.attr="disabled" class="{{ $save }}">Save medication</button><button type="button" wire:click="cancel" class="{{ $cncl }}">Cancel</button></div>
            </div>
        @endif
        <div class="px-3.5 py-1.5">
            @forelse($p->medications as $m)
                <div class="flex items-start justify-between gap-2 py-1.5 border-b border-slate-50 last:border-0" wire:key="me-{{ $m->id }}">
                    <div class="text-sm min-w-0">
                        <span class="font-medium text-slate-800">{{ $m->medication_name }}</span>
                        <span class="text-slate-500">{{ trim($m->dosage . ' ' . $m->frequency) }}{{ $m->route ? ' · ' . $m->route : '' }}</span>
                    </div>
                    @if($canEdit)<button type="button" wire:click="stopMedication({{ $m->id }})" wire:confirm="Mark {{ $m->medication_name }} as stopped?" class="text-xs text-slate-400 hover:text-orange-600 flex-shrink-0">Stop</button>@endif
                </div>
            @empty
                <p class="text-xs text-slate-400 italic py-2">No current medications recorded.</p>
            @endforelse
        </div>
    </div>
    @endif

    {{-- ── Past surgeries ── --}}
    @if(in_array('surgeries', $sections))
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <p class="{{ $ttl }}">Past surgeries ({{ $p->surgeries->count() }})</p>
            @if($canEdit && $adding !== 'surgery')<button type="button" wire:click="startAdding('surgery')" class="{{ $add }}">+ Add</button>@endif
        </div>
        @if($adding === 'surgery')
            <div class="p-3 bg-blue-50/60 border-b border-blue-100 space-y-2">
                <div class="{{ $grid }}">
                    <div class="{{ $compact ? '' : 'sm:col-span-2' }}">
                        <input wire:model="surgery.name" wire:keydown.enter.prevent="saveSurgery" placeholder="Surgery, e.g. Appendectomy *" class="{{ $in }}" autofocus>
                        @if($e = $err('surgery.name'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <div>
                        <input wire:model="surgery.year" type="number" min="1900" max="{{ now()->year }}" placeholder="Year, e.g. 2015" class="{{ $in }}">
                        @if($e = $err('surgery.year'))<p class="text-xs text-red-600 mt-1">{{ $e }}</p>@endif
                    </div>
                    <input wire:model="surgery.hospital" placeholder="Hospital" class="{{ $in }}">
                    <input wire:model="surgery.notes" placeholder="Notes, e.g. complications" class="{{ $in }} {{ $compact ? '' : 'sm:col-span-2' }}">
                </div>
                <div class="flex gap-2"><button type="button" wire:click="saveSurgery" wire:loading.attr="disabled" class="{{ $save }}">Save surgery</button><button type="button" wire:click="cancel" class="{{ $cncl }}">Cancel</button></div>
            </div>
        @endif
        <div class="px-3.5 py-1.5">
            @forelse($p->surgeries as $s)
                <div class="flex items-start justify-between gap-2 py-1.5 border-b border-slate-50 last:border-0" wire:key="su-{{ $s->id }}">
                    <div class="text-sm min-w-0">
                        <span class="font-medium text-slate-800">{{ $s->procedure_name }}</span>
                        @if($s->surgery_year)<span class="text-slate-500"> · {{ $s->surgery_year }}</span>@endif
                        @if($s->hospital)<span class="text-slate-500"> · {{ $s->hospital }}</span>@endif
                        @if($s->notes)<p class="text-xs text-slate-500">{{ $s->notes }}</p>@endif
                    </div>
                    @if($canEdit)<button type="button" wire:click="removeSurgery({{ $s->id }})" wire:confirm="Remove {{ $s->procedure_name }} from past surgeries?" class="text-xs text-slate-400 hover:text-red-600 flex-shrink-0">Remove</button>@endif
                </div>
            @empty
                <p class="text-xs text-slate-400 italic py-2">No past surgeries recorded.</p>
            @endforelse
        </div>
    </div>
    @endif

    {{-- ── History notes ── --}}
    @if(in_array('history', $sections))
    @php $h = $p->medicalHistory; $filled = collect(MB::HISTORY_FIELDS)->filter(fn ($_, $k) => filled($h?->$k)); @endphp
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <p class="{{ $ttl }}">Medical history notes</p>
            @if($canEdit && !$editingHistory)<button type="button" wire:click="editHistory" class="{{ $add }}">{{ $filled->isEmpty() ? '+ Add' : 'Edit' }}</button>@endif
        </div>
        @if($editingHistory)
            <div class="p-3 bg-blue-50/60 space-y-2">
                <div class="{{ $grid }}">
                    @foreach(MB::HISTORY_FIELDS as $k => $label)
                        <label class="block">
                            <span class="block text-[11px] font-semibold text-slate-500 mb-0.5">{{ $label }}</span>
                            <textarea wire:model="history.{{ $k }}" rows="{{ $compact ? 2 : 3 }}" class="{{ $in }} resize-y"></textarea>
                        </label>
                    @endforeach
                </div>
                <div class="flex gap-2"><button type="button" wire:click="saveHistory" wire:loading.attr="disabled" class="{{ $save }}">Save history</button><button type="button" wire:click="cancel" class="{{ $cncl }}">Cancel</button></div>
            </div>
        @else
            <div class="px-3.5 py-2 space-y-2">
                @forelse($filled as $k => $label)
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400 uppercase">{{ $label }}</p>
                        <p class="text-sm text-slate-700 whitespace-pre-line">{{ $h->$k }}</p>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 italic py-1">No history notes recorded.</p>
                @endforelse
            </div>
        @endif
    </div>
    @endif
</div>
