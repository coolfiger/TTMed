@php
    $input = 'w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:border-blue-500 focus:outline-none bg-white';
    $label = 'block text-xs font-semibold text-slate-500 uppercase mb-1';
    $kindName = $kind === 'emr' ? 'EMR' : 'EHR';
    $kindLong = $kind === 'emr' ? 'electronic medical record (EMR) systems, such as another clinic\'s practice software' : 'electronic health record (EHR) systems, such as a hospital or Regional Health Authority';
    $statusColour = ['completed' => 'bg-emerald-100 text-emerald-800', 'staged' => 'bg-amber-100 text-amber-800', 'failed' => 'bg-red-100 text-red-800', 'running' => 'bg-blue-100 text-blue-800'];
@endphp
<div class="max-w-4xl space-y-5">
    @unless($moduleOn)
        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900 flex items-center justify-between gap-3">
            <span>{{ $kindName }} record import is <b>switched off</b>. You can set up sources here; nothing syncs or imports until it is switched on.</span>
            <a href="{{ route('tenant.settings.integrations', ['tab' => 'modules']) }}" class="shrink-0 text-sm font-semibold text-amber-900 underline">Modules</a>
        </div>
    @endunless
    @if($message)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $message }}</div>
    @endif
    @if($error)
        <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    <div class="flex items-start justify-between gap-4">
        <p class="text-sm text-slate-600 max-w-2xl">Bring in patients, allergies, conditions, medications, vitals and visit history from {{ $kindLong }}. Records are staged first, matched to existing TTMed patients, and only merged once they are confirmed. TTMed values are never overwritten and signed notes are never changed.</p>
        <div class="flex items-center gap-2 shrink-0">
            @if($canReview)
                <a href="{{ route('tenant.integrations.review', ['kind' => $kind]) }}" class="border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-medium px-4 py-2 rounded-xl">Review staging</a>
            @endif
            <button wire:click="create" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-xl">Add {{ $kindName }} source</button>
        </div>
    </div>

    @if($showForm)
        <div class="bg-white rounded-2xl border border-blue-200 overflow-hidden">
            <div class="px-5 py-3 bg-blue-50 border-b border-blue-200 flex items-center justify-between">
                <p class="text-sm font-semibold text-slate-700">{{ $editingId ? 'Edit' : 'New' }} {{ $kindName }} source</p>
                <button wire:click="$set('showForm', false)" class="text-slate-400 hover:text-slate-600 text-sm">✕</button>
            </div>
            <div class="p-5 space-y-4">
                <div class="grid grid-cols-3 gap-4">
                    <div class="col-span-1">
                        <label class="{{ $label }}">Name</label>
                        <input wire:model="form.name" type="text" placeholder="{{ $kind === 'ehr' ? 'e.g. NWRHA hospital EHR' : 'e.g. Previous clinic EMR' }}" class="{{ $input }}" />
                        @error('form.name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="{{ $label }}">Data format</label>
                        <select wire:model.live="form.format" class="{{ $input }}">
                            @foreach(\App\Models\Tenant\ExternalRecordSource::FORMATS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $label }}">How records arrive</label>
                        <select wire:model.live="form.transport" class="{{ $input }}">
                            @foreach(\App\Models\Tenant\ExternalRecordSource::TRANSPORTS as $k => $v)
                                @if($k !== 'fhir_api' || $form['format'] === 'fhir_r4')<option value="{{ $k }}">{{ $v }}</option>@endif
                            @endforeach
                        </select>
                    </div>
                </div>

                @if($form['transport'] === 'fhir_api')
                    <div class="grid grid-cols-3 gap-4">
                        <div class="col-span-2">
                            <label class="{{ $label }}">FHIR base URL</label>
                            <input wire:model="form.base_url" type="url" placeholder="https://fhir.example.org/r4" class="{{ $input }}" />
                            @error('form.base_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">Pull method</label>
                            <select wire:model.live="form.fhir_mode" class="{{ $input }}">
                                <option value="search">Search (changed since last sync)</option>
                                <option value="bulk">Bulk Data $export</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        @if($form['fhir_mode'] === 'bulk')
                            <div>
                                <label class="{{ $label }}">Group ID (for Group/[id]/$export)</label>
                                <input wire:model="form.group_id" type="text" placeholder="Leave blank for system-level export" class="{{ $input }}" />
                            </div>
                        @else
                            <div>
                                <label class="{{ $label }}">Patient search filter (optional)</label>
                                <input wire:model="form.patient_filter" type="text" placeholder="e.g. organization=Organization/123" class="{{ $input }}" />
                            </div>
                        @endif
                        <div>
                            <label class="{{ $label }}">Authentication</label>
                            <select wire:model.live="form.auth_type" class="{{ $input }}">
                                <option value="none">None</option>
                                <option value="bearer">Bearer token</option>
                                <option value="basic">Username and password</option>
                                <option value="oauth2_client">OAuth 2.0 client credentials</option>
                            </select>
                        </div>
                    </div>
                    @if($form['auth_type'] === 'bearer')
                        <div>
                            <label class="{{ $label }}">Bearer token</label>
                            <input wire:model="form.token" type="password" autocomplete="new-password" placeholder="{{ ($secretSet['token'] ?? false) ? '•••••••• saved — leave blank to keep' : '' }}" class="{{ $input }}" />
                        </div>
                    @elseif($form['auth_type'] === 'basic')
                        <div class="grid grid-cols-2 gap-4">
                            <div><label class="{{ $label }}">Username</label><input wire:model="form.username" type="text" class="{{ $input }}" /></div>
                            <div><label class="{{ $label }}">Password</label><input wire:model="form.password" type="password" autocomplete="new-password" placeholder="{{ ($secretSet['password'] ?? false) ? '•••••••• saved — leave blank to keep' : '' }}" class="{{ $input }}" /></div>
                        </div>
                    @elseif($form['auth_type'] === 'oauth2_client')
                        <div class="grid grid-cols-2 gap-4">
                            <div class="col-span-2"><label class="{{ $label }}">Token URL</label><input wire:model="form.token_url" type="url" class="{{ $input }}" />@error('form.token_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $label }}">Client ID</label><input wire:model="form.client_id" type="text" class="{{ $input }}" />@error('form.client_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $label }}">Client secret</label><input wire:model="form.client_secret" type="password" autocomplete="new-password" placeholder="{{ ($secretSet['client_secret'] ?? false) ? '•••••••• saved — leave blank to keep' : '' }}" class="{{ $input }}" /></div>
                            <div class="col-span-2"><label class="{{ $label }}">Scope</label><input wire:model="form.scope" type="text" class="{{ $input }}" /></div>
                        </div>
                    @endif
                    <div>
                        <label class="{{ $label }}">Resources to pull</label>
                        <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                            @foreach(\App\Integrations\Records\FhirR4Mapper::RESOURCE_TYPES as $t)
                                <label class="flex items-center gap-1.5 text-sm text-slate-700"><input type="checkbox" wire:model="form.resource_types" value="{{ $t }}" class="rounded text-blue-600"> {{ $t }}</label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}">National ID identifier system (optional)</label>
                        <input wire:model="form.national_id_system" type="text" placeholder="{{ $form['format'] === 'hl7_v2' ? 'PID-3 assigning authority' : 'Identifier.system URI' }}" class="{{ $input }}" />
                        <p class="text-xs text-slate-400 mt-1">Used to recognise the national ID for patient matching.</p>
                    </div>
                    <div>
                        <label class="{{ $label }}">Branch for new patients</label>
                        <select wire:model="form.default_branch_id" class="{{ $input }}">
                            <option value="">Main branch</option>
                            @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                        </select>
                        @error('form.default_branch_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="space-y-2 rounded-xl bg-slate-50 border border-slate-200 p-4">
                    <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="form.is_active" class="mt-0.5 rounded text-blue-600"> <span><b>Active</b></span></label>
                    @if($form['transport'] !== 'upload')
                        <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="form.nightly_sync" class="mt-0.5 rounded text-blue-600"> <span><b>Refresh every night</b> <span class="text-slate-500">(about 2:15 am)</span></span></label>
                    @endif
                    <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="form.auto_import" class="mt-0.5 rounded text-blue-600">
                        <span><b>Import confident matches automatically.</b> <span class="text-slate-500">New patients and exact matches (national ID + date of birth, or exact name + date of birth) go straight in. Possible matches and conflicts always wait for review. Leave off to review everything.</span></span></label>
                </div>

                <div class="flex items-center gap-2">
                    <button wire:click="save" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-xl">Save source</button>
                    <button wire:click="$set('showForm', false)" class="text-sm text-slate-600 px-3 py-2">Cancel</button>
                </div>
            </div>
        </div>
    @endif

    @forelse($sources as $s)
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden" wire:key="src-{{ $s->id }}">
            <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                        {{ $s->name }}
                        <span class="text-[11px] font-medium px-2 py-0.5 rounded-full {{ $s->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $s->is_active ? 'Active' : 'Off' }}</span>
                        @if(($pending[$s->id] ?? 0) > 0)
                            <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">{{ $pending[$s->id] }} awaiting review</span>
                        @endif
                    </p>
                    <p class="text-xs text-slate-500 mt-0.5">{{ \App\Models\Tenant\ExternalRecordSource::FORMATS[$s->format] ?? $s->format }} · {{ \App\Models\Tenant\ExternalRecordSource::TRANSPORTS[$s->transport] ?? $s->transport }}{{ $s->transport !== 'upload' && $s->nightly_sync ? ' · nightly' : '' }}{{ $s->auto_import ? ' · auto-import' : ' · review all' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if($s->transport === 'fhir_api')<button wire:click="testConnection({{ $s->id }})" class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 hover:bg-white">Test</button>@endif
                    @if($moduleOn && $s->transport !== 'upload')<button wire:click="syncNow({{ $s->id }})" class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 hover:bg-white">Sync now</button>@endif
                    @if($moduleOn && $s->transport !== 'fhir_api')<button wire:click="startUpload({{ $s->id }})" class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 hover:bg-white">Upload file</button>@endif
                    <button wire:click="edit({{ $s->id }})" class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 hover:bg-white">Edit</button>
                    <button wire:click="toggle({{ $s->id }})" class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 hover:bg-white">{{ $s->is_active ? 'Disable' : 'Enable' }}</button>
                    <button wire:click="delete({{ $s->id }})" wire:confirm="Remove {{ $s->name }}? Imported records stay on patient files; pending staged records are discarded." class="text-xs text-red-600 border border-red-200 rounded-lg px-2.5 py-1.5 hover:bg-red-50">Remove</button>
                </div>
            </div>
            <div class="p-5 space-y-3 text-sm">
                @if($uploadSourceId === $s->id)
                    <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 space-y-2">
                        <p class="text-xs text-slate-600">{{ $s->format === 'csv' ? 'CSV with a header row (first_name, last_name, date_of_birth, national_id, phone, …; allergies/conditions/medications as ";"-separated lists).' : ($s->format === 'hl7_v2' ? 'A file of HL7 v2 messages (ADT, ORU, VXU).' : 'A FHIR Bundle (.json) or Bulk Data NDJSON file.') }} Up to 10 MB; use the drop folder for larger files.</p>
                        <div class="flex items-center gap-2">
                            <input type="file" wire:model="upload" class="text-sm" />
                            <button wire:click="importUpload" wire:loading.attr="disabled" class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg">
                                <span wire:loading.remove wire:target="importUpload,upload">Stage file</span><span wire:loading wire:target="importUpload,upload">Working…</span>
                            </button>
                            <button wire:click="$set('uploadSourceId', null)" class="text-xs text-slate-500">Cancel</button>
                        </div>
                        @error('upload')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                @endif

                @if($s->transport === 'inbox')
                    <p class="text-xs text-slate-500">Drop folder on the server: <code class="bg-slate-100 px-1.5 py-0.5 rounded text-slate-700 break-all">{{ $inboxRoot($s) }}</code>. Files are picked up nightly and moved to <code>processed/</code> or <code>failed/</code> next to it.</p>
                @endif

                @if($s->last_sync_at)
                    <p class="text-xs {{ $s->last_status === 'failed' ? 'text-red-700' : 'text-slate-600' }}">Last run {{ $s->last_sync_at->diffForHumans() }}: {{ $s->last_message }}</p>
                @endif

                @if($s->batches->isNotEmpty())
                    <table class="w-full text-xs">
                        <thead><tr class="text-left text-slate-400 uppercase tracking-wide"><th class="py-1 font-semibold">Run</th><th class="font-semibold">Started</th><th class="font-semibold">Status</th><th class="font-semibold text-right">Read</th><th class="font-semibold text-right">Staged</th><th class="font-semibold text-right">Imported</th><th class="font-semibold text-right">Review</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                        @foreach($s->batches as $b)
                            <tr>
                                <td class="py-1.5 text-slate-600">#{{ $b->id }} {{ $b->trigger }}{{ $b->file_name ? ' · ' . \Illuminate\Support\Str::limit($b->file_name, 30) : '' }}</td>
                                <td class="text-slate-600">{{ $b->started_at->format('d M H:i') }}</td>
                                <td><span class="px-1.5 py-0.5 rounded {{ $statusColour[$b->status] ?? 'bg-slate-100' }}" @if($b->error) title="{{ $b->error }}" @endif>{{ $b->status }}</span></td>
                                <td class="text-right tabular-nums">{{ $b->counts['fetched'] ?? 0 }}</td>
                                <td class="text-right tabular-nums">{{ $b->counts['staged'] ?? 0 }}</td>
                                <td class="text-right tabular-nums">{{ $b->counts['imported'] ?? 0 }}</td>
                                <td class="text-right tabular-nums">{{ $b->counts['needs_review'] ?? 0 }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="text-xs text-slate-400">No runs yet.</p>
                @endif
            </div>
        </div>
    @empty
        @unless($showForm)
            <div class="bg-white rounded-2xl border border-dashed border-slate-300 px-6 py-10 text-center">
                <p class="text-sm font-medium text-slate-700">No {{ $kindName }} sources yet</p>
                <p class="text-xs text-slate-500 mt-1">Supported: HL7 FHIR R4 (API pull or files), HL7 v2 messages, and CSV patient lists.</p>
            </div>
        @endunless
    @endforelse
</div>
