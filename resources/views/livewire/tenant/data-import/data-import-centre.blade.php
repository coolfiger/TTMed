@php
    $statusBadge = ['mapping' => 'bg-slate-100 text-slate-700', 'checking' => 'bg-blue-50 text-blue-700', 'review' => 'bg-amber-50 text-amber-800',
        'importing' => 'bg-blue-50 text-blue-700', 'completed' => 'bg-emerald-50 text-emerald-700', 'cancelled' => 'bg-slate-100 text-slate-500', 'failed' => 'bg-red-50 text-red-700'];
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Data import</h1>
            <p class="text-xs mt-0.5 opacity-50">Bring patients, history, inventory and prices over from a previous system</p>
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
        <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
            <p class="font-semibold">How it works</p>
            <p class="mt-1">Download the template for what you are importing, fill it in (or use your old system's export), and upload it. TTMed checks every row and shows you what will happen before anything is saved. Records already in TTMed are never changed: duplicates are skipped, and anything unclear waits for your decision.</p>
            <p class="mt-1 text-blue-800">Suggested order for a new centre: insurance companies, patients, then the patient history files, then suppliers, inventory items, opening stock and the price list.</p>
        </div>

        @if($groups)
        <section class="bg-white rounded-xl border border-slate-200 p-5" data-migration-card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-slate-900">Moving a whole centre from other medical software?</h2>
                    <p class="text-sm text-slate-600 mt-0.5">A guided migration lays out every file in the right order, remembers how that system's columns match TTMed, and keeps a reconciliation of every row so you can sign off with confidence.</p>
                </div>
                @unless($showMigrationForm)
                    <button type="button" wire:click="openMigrationForm" class="btn btn-primary btn-sm" data-start-migration>Start a guided migration</button>
                @endunless
            </div>

            @if($showMigrationForm)
                <form wire:submit="startMigration" class="mt-4 space-y-4 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $error }}</div>@endif
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <label class="block">
                            <span class="block text-xs font-medium text-slate-600 mb-1">Previous system's name</span>
                            <input type="text" wire:model="migrationSource" maxlength="120" required placeholder="The software the centre used before" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm" data-migration-source>
                        </label>
                        <label class="block">
                            <span class="block text-xs font-medium text-slate-600 mb-1">Name for this migration (optional)</span>
                            <input type="text" wire:model="migrationName" maxlength="150" placeholder="e.g. Move from old system, Jan 2027" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        </label>
                    </div>
                    <fieldset>
                        <legend class="text-xs font-medium text-slate-600 mb-2">What is coming across? Untick anything the old system doesn't have.</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-x-4 gap-y-3">
                            @foreach($groups as $group => $types)
                                <div>
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ $group }}</p>
                                    @foreach($types as $k => $t)
                                        <label class="mt-1 flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="migrationTypes" value="{{ $k }}" class="rounded border-slate-300"> {{ $t->label() }}</label>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Create migration checklist</button>
                        <button type="button" wire:click="$set('showMigrationForm', false)" class="btn btn-secondary btn-sm">Cancel</button>
                    </div>
                </form>
            @endif

            @if($migrations->isNotEmpty())
                <ul class="mt-4 divide-y divide-slate-100 border-t border-slate-100">
                    @foreach($migrations as $mg)
                        <li class="py-2 flex flex-wrap items-center justify-between gap-2 text-sm" wire:key="mig-{{ $mg->id }}">
                            <span class="min-w-0"><span class="font-medium text-slate-800">{{ $mg->name }}</span>
                                <span class="text-slate-500"> · from {{ $mg->source_name }} · {{ $mg->created_at->format('d M Y') }} · {{ \App\Models\Tenant\DataMigration::STATUSES[$mg->status] ?? $mg->status }}</span></span>
                            <a href="{{ route('tenant.data-import.migrations.show', $mg->id) }}" class="font-medium text-blue-600 hover:underline">{{ $mg->isOpen() ? 'Continue' : 'View' }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        @endif

        @if(!$groups)
            <div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">Your role does not allow any kind of import. Ask an administrator.</div>
        @else
        <div class="grid grid-cols-1 lg:grid-cols-[16rem_1fr] gap-5">
            <nav class="bg-white rounded-xl border border-slate-200 p-3 space-y-4 self-start" aria-label="What to import">
                @foreach($groups as $group => $types)
                    <div>
                        <p class="px-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">{{ $group }}</p>
                        <ul class="mt-1 space-y-0.5">
                            @foreach($types as $k => $t)
                                <li><button type="button" wire:click="$set('type', '{{ $k }}')" data-type="{{ $k }}"
                                        class="w-full text-left rounded-lg px-2.5 py-1.5 text-sm {{ $type === $k ? 'bg-blue-600 text-white font-semibold' : 'text-slate-700 hover:bg-slate-100' }}">{{ $t->label() }}</button></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>

            @if($current)
            <section class="bg-white rounded-xl border border-slate-200 p-5 space-y-5 min-w-0" wire:key="type-{{ $current->key() }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">{{ $current->label() }}</h2>
                        <p class="text-sm text-slate-600 mt-0.5">{{ $current->description() }}</p>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('tenant.data-import.template', ['type' => $current->key(), 'format' => 'xlsx']) }}" class="btn btn-secondary btn-sm" data-template="xlsx">Excel template</a>
                        <a href="{{ route('tenant.data-import.template', ['type' => $current->key(), 'format' => 'csv']) }}" class="btn btn-secondary btn-sm" data-template="csv">CSV template</a>
                    </div>
                </div>

                <form wire:submit="submitFile" class="rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 space-y-3">
                    @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $error }}</div>@endif
                    @error('file')<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $message }}</div>@enderror
                    <div class="flex flex-wrap items-end gap-4">
                        <label class="block min-w-0 flex-1">
                            <span class="block text-xs font-medium text-slate-600 mb-1">File (.xlsx or .csv, up to 10,000 rows)</span>
                            <input type="file" wire:model="file" accept=".csv,.xlsx,.txt" class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-600 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-white">
                        </label>
                        @if($current->usesSource())
                        <label class="block w-64">
                            <span class="block text-xs font-medium text-slate-600 mb-1">Previous system's name</span>
                            <input type="text" wire:model="sourceName" maxlength="120" placeholder="e.g. ClinicPro" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                        </label>
                        @endif
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="file,submitFile">
                            <span wire:loading.remove wire:target="submitFile">Upload and match columns</span>
                            <span wire:loading wire:target="submitFile">Reading file…</span>
                        </button>
                    </div>
                    @if($current->usesSource())
                        <p class="text-xs text-slate-500">Use the same name for the patient file and the history files from that system. TTMed remembers which old patient ID belongs to which TTMed patient, so history rows can use the old IDs.</p>
                    @endif
                    <div wire:loading wire:target="file" class="text-xs text-slate-500">Uploading…</div>
                </form>

                <div>
                    <p class="text-sm font-semibold text-slate-800">Columns</p>
                    <p class="text-xs text-slate-500">Your file can use other column names: you match them on the next screen. Only the required ones must be there.
                        @foreach($current->requiredAny() as $g) {{ $g['message'] }} @endforeach</p>
                    <div class="mt-2 overflow-x-auto rounded-lg border border-slate-200">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 text-left text-xs text-slate-500">
                                <tr><th class="px-3 py-2 font-medium">Column</th><th class="px-3 py-2 font-medium">What to enter</th><th class="px-3 py-2 font-medium">Example</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($current->columns() as $key => [$label, $required, $hint, $example])
                                    <tr>
                                        <td class="px-3 py-1.5 align-top whitespace-nowrap"><code class="text-xs text-slate-800">{{ $key }}</code>@if($required)<span class="ml-1 text-[10px] font-semibold uppercase text-red-600">required</span>@endif</td>
                                        <td class="px-3 py-1.5 align-top text-slate-700">{{ $label }}@if($hint)<span class="text-slate-500">. {{ $hint }}</span>@endif</td>
                                        <td class="px-3 py-1.5 align-top text-slate-500 whitespace-nowrap">{{ $example }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
            @endif
        </div>
        @endif

        <section class="bg-white rounded-xl border border-slate-200">
            <div class="px-5 py-3 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-900">Imports</h2></div>
            @if($imports->isEmpty())
                <p class="px-5 py-6 text-sm text-slate-500">No imports yet.</p>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs text-slate-500">
                        <tr><th class="px-4 py-2 font-medium">Started</th><th class="px-4 py-2 font-medium">What</th><th class="px-4 py-2 font-medium">File</th>
                            <th class="px-4 py-2 font-medium">By</th><th class="px-4 py-2 font-medium">Status</th><th class="px-4 py-2 font-medium">Rows</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($imports as $i)
                            <tr wire:key="imp-{{ $i->id }}">
                                <td class="px-4 py-2 whitespace-nowrap text-slate-600">{{ $i->created_at->format('d M Y H:i') }}</td>
                                <td class="px-4 py-2 font-medium text-slate-800">{{ $i->typeLabel() }}</td>
                                <td class="px-4 py-2 text-slate-600 max-w-[14rem] truncate" title="{{ $i->file_name }}">{{ $i->file_name }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $i->creator?->name }}</td>
                                <td class="px-4 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusBadge[$i->status] ?? '' }}">{{ \App\Models\Tenant\DataImport::STATUSES[$i->status] ?? $i->status }}</span></td>
                                <td class="px-4 py-2 text-xs text-slate-600 whitespace-nowrap">
                                    {{ number_format($i->total_rows) }} total
                                    @if($i->count('imported'))<span class="text-emerald-700"> · {{ $i->count('imported') }} imported</span>@endif
                                    @if($i->count('linked'))<span class="text-teal-700"> · {{ $i->count('linked') }} linked</span>@endif
                                    @if($i->count('duplicate'))<span class="text-slate-500"> · {{ $i->count('duplicate') }} already in TTMed</span>@endif
                                    @if($i->count('error') + $i->count('failed'))<span class="text-red-700"> · {{ $i->count('error') + $i->count('failed') }} problems</span>@endif
                                </td>
                                <td class="px-4 py-2 text-right"><a href="{{ route('tenant.data-import.show', $i->id) }}" class="text-sm font-medium text-blue-600 hover:underline">{{ $i->isOpen() ? 'Continue' : 'View' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3">{{ $imports->links() }}</div>
            @endif
        </section>
    </div>
</div>
