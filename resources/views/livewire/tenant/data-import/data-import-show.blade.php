@php
    $rowBadge = ['ready' => 'bg-blue-50 text-blue-700', 'decide' => 'bg-amber-100 text-amber-800', 'duplicate' => 'bg-slate-100 text-slate-600',
        'error' => 'bg-red-50 text-red-700', 'imported' => 'bg-emerald-50 text-emerald-700', 'linked' => 'bg-teal-50 text-teal-700',
        'skipped' => 'bg-slate-100 text-slate-500', 'failed' => 'bg-red-100 text-red-800', 'new' => 'bg-slate-50 text-slate-400'];
    $sel = 'rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800';
    $busy = in_array($imp->status, ['checking', 'importing'], true);
    $processed = (int) ($imp->counts['processed'] ?? 0);
    $pct = $imp->total_rows ? min(100, (int) round($processed / $imp->total_rows * 100)) : 0;
    $toImport = $imp->count('ready') + ($imp->count('decide') - $imp->count('undecided'));
    $tile = fn ($key, $label, $n, $tone) => compact('key', 'label', 'n', 'tone');
    $tiles = match (true) {
        in_array($imp->status, ['review', 'checking']) => [
            $tile('ready', 'Ready to import', $imp->count('ready'), 'blue'),
            $tile('decide', 'Need a decision', $imp->count('decide'), 'amber'),
            $tile('duplicate', 'Already in TTMed', $imp->count('duplicate'), 'slate'),
            $tile('error', 'Have errors', $imp->count('error'), 'red'),
        ],
        default => [
            $tile('imported', 'Imported', $imp->count('imported'), 'emerald'),
            $tile('linked', 'Linked', $imp->count('linked'), 'teal'),
            $tile('duplicate', 'Already in TTMed', $imp->count('duplicate'), 'slate'),
            $tile('skipped', 'Skipped', $imp->count('skipped'), 'slate'),
            $tile('failed', 'Failed', $imp->count('failed'), 'red'),
            $tile('error', 'Had errors', $imp->count('error'), 'red'),
        ],
    };
    $tone = ['blue' => 'text-blue-700', 'amber' => 'text-amber-700', 'slate' => 'text-slate-700', 'red' => 'text-red-700', 'emerald' => 'text-emerald-700', 'teal' => 'text-teal-700'];
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div class="min-w-0">
            <h1 class="text-lg font-bold">Import: {{ $type->label() }}</h1>
            <p class="text-xs mt-0.5 opacity-50 truncate">{{ $imp->file_name }} · {{ number_format($imp->total_rows) }} {{ $imp->total_rows === 1 ? 'row' : 'rows' }} · uploaded {{ $imp->created_at->format('d M Y H:i') }} by {{ $imp->creator?->name }}@if($imp->source_name) · from {{ $imp->source_name }}@endif</p>
        </div>
        @if($imp->migration_id)
            <a href="{{ route('tenant.data-import.migrations.show', $imp->migration_id) }}" class="text-sm font-medium opacity-80 hover:opacity-100" data-back-to-migration>Back to migration →</a>
        @else
            <a href="{{ route('tenant.data-import.index') }}" class="text-sm font-medium opacity-80 hover:opacity-100">All imports →</a>
        @endif
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4">
        {{-- Steps --}}
        <ol class="flex flex-wrap gap-2 text-xs font-medium">
            @foreach(['mapping' => '1 Match columns', 'checking' => '2 Check rows', 'review' => '3 Review and decide', 'importing' => '4 Import', 'completed' => '5 Done'] as $s => $l)
                @php $order = array_search($imp->status === 'cancelled' ? 'mapping' : $imp->status, ['mapping', 'checking', 'review', 'importing', 'completed']); $mine = array_search($s, ['mapping', 'checking', 'review', 'importing', 'completed']); @endphp
                <li class="rounded-full px-3 py-1 {{ $s === $imp->status ? 'bg-blue-600 text-white' : ($mine < $order ? 'bg-blue-100 text-blue-800' : 'bg-white text-slate-500 border border-slate-200') }}">{{ $l }}</li>
            @endforeach
            @if($imp->status === 'cancelled')<li class="rounded-full px-3 py-1 bg-slate-700 text-white">Cancelled</li>@endif
        </ol>

        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-error>{{ $error }}</div>@endif
        @if($imp->status === 'mapping' && $imp->option('profile_used'))<div class="rounded-lg bg-blue-50 border border-blue-200 px-4 py-2.5 text-sm text-blue-900" data-profile-used>Columns were matched using what you confirmed last time for {{ $imp->source_name }}. Check them, then continue.</div>@endif
        @if($imp->error)<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-900">{{ $imp->error }}</div>@endif

        {{-- 1. Column matching --}}
        @if($imp->status === 'mapping')
            @php
                $usedHeaders = array_filter($mapping);
                $ignored = array_values(array_diff($imp->headers ?? [], $usedHeaders));
            @endphp
            <form wire:submit="check" class="space-y-4">
                <section class="bg-white rounded-xl border border-slate-200 p-5">
                    <h2 class="text-sm font-bold text-slate-900">Which column in your file holds each field?</h2>
                    <p class="text-xs text-slate-500 mt-0.5">TTMed matched what it could by name. Check each one against the sample values from your first rows. Fields marked required must have a column.</p>
                    <div class="mt-3 divide-y divide-slate-100">
                        @foreach($type->columns() as $field => [$label, $required, $hint])
                            @php $h = $mapping[$field] ?? ''; @endphp
                            <div class="grid grid-cols-1 md:grid-cols-[14rem_16rem_1fr] gap-x-4 gap-y-1 py-2 items-center" wire:key="map-{{ $field }}">
                                <div>
                                    <p class="text-sm font-medium text-slate-800">{{ $label }}@if($required)<span class="text-red-600"> *</span>@endif</p>
                                    @if($hint)<p class="text-[11px] text-slate-500 leading-snug">{{ $hint }}</p>@endif
                                </div>
                                <select wire:model.live="mapping.{{ $field }}" class="{{ $sel }} {{ $required && !$h ? 'border-red-300 bg-red-50' : '' }}" data-field="{{ $field }}">
                                    <option value="">Not in my file</option>
                                    @foreach($imp->headers ?? [] as $header)
                                        <option value="{{ $header }}">{{ $header }}</option>
                                    @endforeach
                                </select>
                                <p class="text-xs text-slate-500 truncate">
                                    @if($h)
                                        @foreach($sample as $s)<span class="inline-block mr-2 rounded bg-slate-100 px-1.5 py-0.5 text-slate-700">{{ \Illuminate\Support\Str::limit(($s[$h] ?? '') !== '' ? $s[$h] : '(blank)', 30) }}</span>@endforeach
                                    @endif
                                </p>
                            </div>
                        @endforeach
                    </div>
                    @if($ignored)
                        <p class="mt-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">Not imported (no field chosen): {{ implode(', ', $ignored) }}</p>
                    @endif
                </section>

                <section class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Settings</h2>
                    <label class="flex flex-wrap items-center gap-3">
                        <span class="w-72 text-sm text-slate-700">Dates like 03/04/2020 mean</span>
                        <select wire:model="options.date_order" class="{{ $sel }}">
                            <option value="dmy">3 April 2020 (day first, usual in T&amp;T)</option>
                            <option value="mdy">March 4, 2020 (month first, US style)</option>
                        </select>
                    </label>
                    @foreach($settings as $k => [$label, $choices])
                        <label class="flex flex-wrap items-center gap-3">
                            <span class="w-72 text-sm text-slate-700">{{ $label }}</span>
                            <select wire:model="options.{{ $k }}" class="{{ $sel }}" data-option="{{ $k }}">
                                @foreach($choices ?? [] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                    @if($type->usesSource())
                        <label class="flex flex-wrap items-center gap-3">
                            <span class="w-72 text-sm text-slate-700">Previous system's name</span>
                            @if($imp->migration_id)
                                <span class="text-sm font-medium text-slate-800">{{ $imp->source_name }} <span class="text-xs font-normal text-slate-500">(set by the migration)</span></span>
                            @else
                                <input type="text" wire:model="options.source_name" maxlength="120" class="{{ $sel }} w-64">
                            @endif
                        </label>
                    @endif
                </section>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="btn btn-primary" data-action="check">Check rows</button>
                    <button type="button" wire:click="cancel" wire:confirm="Cancel this import? Nothing has been written to TTMed." class="btn btn-ghost">Cancel import</button>
                    <p class="text-xs text-slate-500">Checking writes nothing. You will see what would happen to every row first.</p>
                </div>
            </form>
        @endif

        {{-- 2 and 4. Progress --}}
        @if($busy)
            <section class="bg-white rounded-xl border border-slate-200 p-5" wire:poll.keep-alive.750ms="step" data-progress>
                <p class="text-sm font-semibold text-slate-800">{{ $imp->status === 'checking' ? 'Checking rows against TTMed…' : 'Importing…' }}</p>
                <div class="mt-3 h-3 w-full rounded-full bg-slate-100 overflow-hidden"><div class="h-3 bg-blue-600 transition-all" style="width: {{ $pct }}%"></div></div>
                <p class="mt-2 text-xs text-slate-500">{{ number_format($processed) }} of {{ number_format($imp->total_rows) }} rows · keep this page open</p>
                @if($imp->status === 'importing')
                    <button type="button" wire:click="cancel" wire:confirm="Stop the import? Rows already imported stay imported; the rest are left untouched." class="mt-3 btn btn-ghost btn-sm">Stop</button>
                @endif
            </section>
        @endif

        {{-- Summary tiles --}}
        @if(!in_array($imp->status, ['mapping'], true))
            <div class="grid grid-cols-2 {{ count($tiles) === 4 ? 'md:grid-cols-4' : 'md:grid-cols-6' }} gap-3">
                @foreach($tiles as $t)
                    <button type="button" wire:click="$set('filter', '{{ $t['key'] }}')" data-tile="{{ $t['key'] }}"
                            class="text-left bg-white rounded-xl border px-4 py-3 {{ $filter === $t['key'] ? 'border-blue-500 ring-2 ring-blue-100' : 'border-slate-200 hover:border-slate-300' }}">
                        <p class="text-2xl font-bold {{ $tone[$t['tone']] }}">{{ number_format($t['n']) }}</p>
                        <p class="text-xs text-slate-500">{{ $t['label'] }}@if($t['key'] === 'decide' && $imp->count('undecided')) · <span class="text-amber-700 font-semibold">{{ $imp->count('undecided') }} undecided</span>@endif</p>
                    </button>
                @endforeach
            </div>
        @endif

        {{-- 3. Review actions --}}
        @if($imp->status === 'review')
            <section class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
                <button type="button" wire:click="startImport" data-action="import" class="btn btn-primary" @disabled($toImport === 0 && $imp->count('duplicate') === 0)
                        wire:confirm="Import {{ $toImport }} rows into TTMed?{{ $imp->count('undecided') ? ' ' . $imp->count('undecided') . ' rows still need a decision and will be skipped.' : '' }} Records already in TTMed will not be changed.">
                    Import {{ number_format($toImport) }} {{ $toImport === 1 ? 'row' : 'rows' }}
                </button>
                <button type="button" wire:click="recheck" class="btn btn-secondary btn-sm">Check again</button>
                <button type="button" wire:click="backToMapping" class="btn btn-secondary btn-sm">Change columns or settings</button>
                <a href="{{ route('tenant.data-import.report', ['id' => $imp->id, 'filter' => 'problems']) }}" class="btn btn-ghost btn-sm">Download rows to fix (CSV)</a>
                <button type="button" wire:click="cancel" wire:confirm="Cancel this import? Nothing has been written to TTMed." class="btn btn-ghost btn-sm text-red-600">Cancel import</button>
                <p class="w-full text-xs text-slate-500">Rows with errors are left out. Fix them in your file and upload it again later: rows that made it in will show as "Already in TTMed", so nothing is doubled.</p>
            </section>
        @elseif(in_array($imp->status, ['completed', 'cancelled'], true))
            <section class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center gap-3">
                <p class="text-sm text-slate-700">
                    @if($imp->status === 'completed')Finished {{ $imp->finished_at?->format('d M Y H:i') }}.@else Cancelled. Nothing from this file was written to TTMed.@endif
                </p>
                <a href="{{ route('tenant.data-import.report', ['id' => $imp->id]) }}" class="btn btn-secondary btn-sm" data-action="report">Download results (CSV)</a>
                @if($imp->count('error') + $imp->count('failed'))
                    <a href="{{ route('tenant.data-import.report', ['id' => $imp->id, 'filter' => 'problems']) }}" class="btn btn-ghost btn-sm">Rows to fix</a>
                @endif
                <a href="{{ route('tenant.data-import.index', ['type' => $imp->type]) }}" class="btn btn-ghost btn-sm">Upload another file</a>
            </section>
        @endif

        {{-- Rows --}}
        @if(!in_array($imp->status, ['mapping'], true))
            <section class="bg-white rounded-xl border border-slate-200">
                <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center gap-3">
                    <select wire:model.live="filter" class="{{ $sel }}" data-filter>
                        <option value="all">All rows</option>
                        @foreach(\App\Models\Tenant\DataImportRow::STATUSES as $k => $l)<option value="{{ $k }}">{{ $l }} ({{ $imp->count($k) }})</option>@endforeach
                        <option value="undecided">Undecided ({{ $imp->count('undecided') }})</option>
                    </select>
                    <input type="search" wire:model.live.debounce.400ms="search" placeholder="Search rows" class="{{ $sel }} w-56">
                    @if($imp->status === 'review' && in_array($filter, ['decide', 'undecided'], true) && $imp->count('undecided'))
                        <div class="ml-auto flex flex-wrap gap-2">
                            @if($type->group() === 'Patient history')
                                <button type="button" wire:click="decideAll('append')" class="btn btn-secondary btn-sm">Add all undecided</button>
                            @elseif($type->key() === 'patients')
                                <button type="button" wire:click="decideAll('create', true)" wire:confirm="Import as new every undecided patient whose only match is a shared phone number, email or a similar first name?" class="btn btn-secondary btn-sm">New where only phone/email matches</button>
                            @else
                                <button type="button" wire:click="decideAll('create')" class="btn btn-secondary btn-sm">Import all undecided</button>
                            @endif
                            <button type="button" wire:click="decideAll('skip')" class="btn btn-ghost btn-sm">Skip all undecided</button>
                        </div>
                    @endif
                </div>

                @if($rows->isEmpty())
                    <p class="px-4 py-6 text-sm text-slate-500">{{ $busy ? 'Working…' : 'No rows here.' }}</p>
                @else
                <ul class="divide-y divide-slate-100">
                    @foreach($rows as $r)
                        <li class="px-4 py-3" wire:key="row-{{ $r->id }}" data-row="{{ $r->line }}" data-status="{{ $r->status }}">
                            <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                                <span class="w-14 flex-shrink-0 text-xs text-slate-400 pt-0.5">Row {{ $r->line }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-slate-800 break-words">{{ $type->summary($r) }}</p>
                                    @if($r->message)<p class="text-xs mt-0.5 {{ in_array($r->status, ['error', 'failed']) ? 'text-red-700' : 'text-slate-500' }}">{{ $r->message }}</p>@endif
                                    @if(in_array($r->status, ['imported', 'linked']) && $r->patient_id && $type->key() === 'patients')
                                        <a href="{{ route('tenant.patients.show', $r->patient_id) }}" class="text-xs text-blue-600 hover:underline">Open patient</a>
                                    @endif
                                </div>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap {{ $rowBadge[$r->status] ?? '' }}">
                                    {{ \App\Models\Tenant\DataImportRow::STATUSES[$r->status] ?? $r->status }}
                                </span>
                            </div>

                            {{-- Decisions --}}
                            @if($r->status === 'decide')
                                <div class="mt-2 ml-0 md:ml-[4.25rem] rounded-lg border border-amber-200 bg-amber-50/60 p-3 space-y-2">
                                    @if($r->decision)
                                        <div class="flex flex-wrap items-center gap-3 text-sm">
                                            <span class="font-semibold text-slate-800">Decision: {{ $type->decisions($r)[$r->decision] ?? $r->decision }}
                                                @if($r->decision === 'link' && $r->target_id)
                                                    @php $c = collect($r->candidates ?? [])->firstWhere('id', $r->target_id); @endphp
                                                    @if($c) → {{ $c['name'] }} ({{ $c['number'] }})@endif
                                                @endif
                                            </span>
                                            @if($imp->status === 'review')<button type="button" wire:click="undecide({{ $r->id }})" class="text-xs text-blue-600 hover:underline">Change</button>@endif
                                        </div>
                                    @elseif($imp->status === 'review')
                                        @if($r->candidates)
                                            <div class="space-y-1.5">
                                                @foreach($r->candidates as $c)
                                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-white border border-slate-200 px-3 py-2">
                                                        <div class="min-w-0 flex-1 text-sm">
                                                            <span class="font-semibold text-slate-800">{{ $c['name'] }}</span>
                                                            <span class="text-slate-500">{{ $c['number'] }}@if(!empty($c['dob'])) · born {{ $c['dob'] }}@endif @if(!empty($c['id_label'])) · {{ $c['id_label'] }}@endif @if(!empty($c['phone'])) · {{ $c['phone'] }}@endif</span>
                                                            @if(!empty($c['archived']))<span class="text-xs text-amber-700"> · archived</span>@endif
                                                            <p class="text-[11px] text-amber-800">{{ implode(' · ', $c['reasons'] ?? []) }}</p>
                                                        </div>
                                                        @if(isset($type->decisions($r)['link']))
                                                            <button type="button" wire:click="decide({{ $r->id }}, 'link', {{ (int) $c['id'] }})" class="btn btn-secondary btn-sm" data-decide="link">{{ $type->key() === 'patients' ? 'Same person: link' : 'Same' }}</button>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="flex flex-wrap items-center gap-2">
                                            @foreach($type->decisions($r) as $d => $label)
                                                @continue($d === 'link')
                                                <button type="button" wire:click="decide({{ $r->id }}, '{{ $d }}')" data-decide="{{ $d }}" class="btn btn-sm {{ $d === 'skip' ? 'btn-ghost' : 'btn-secondary' }}">{{ $label }}</button>
                                            @endforeach
                                            @if($r->decision_type === 'existing_history' && $r->patient_id)
                                                <span class="text-xs text-slate-500 ml-2">For all of this patient's rows:</span>
                                                <button type="button" wire:click="decidePatient({{ $r->patient_id }}, 'append')" class="text-xs font-medium text-blue-600 hover:underline">add all</button>
                                                <button type="button" wire:click="decidePatient({{ $r->patient_id }}, 'skip')" class="text-xs font-medium text-slate-600 hover:underline">skip all</button>
                                            @endif
                                        </div>
                                    @else
                                        <p class="text-sm text-slate-600">No decision was made.</p>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="px-4 py-3">{{ $rows->links() }}</div>
                @endif
            </section>
        @endif
    </div>
</div>
