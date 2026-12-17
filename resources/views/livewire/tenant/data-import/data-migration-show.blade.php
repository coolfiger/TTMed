@php
    $stepBadge = [
        'not_started' => ['Not started', 'bg-slate-100 text-slate-600'],
        'in_progress' => ['In progress', 'bg-blue-50 text-blue-700'],
        'done' => ['Done', 'bg-emerald-50 text-emerald-700'],
        'done_with_problems' => ['Done, rows to fix', 'bg-amber-50 text-amber-800'],
        'skipped' => ['Not needed', 'bg-slate-100 text-slate-400'],
    ];
    $migBadge = ['in_progress' => 'bg-blue-50 text-blue-700', 'completed' => 'bg-emerald-50 text-emerald-700', 'abandoned' => 'bg-slate-200 text-slate-600'];
    $pct = $totals['steps'] ? (int) round($totals['finished'] / $totals['steps'] * 100) : 0;
    $open = $m->isOpen();
    $n = 0;
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div class="min-w-0">
            <h1 class="text-lg font-bold truncate">{{ $m->name }}</h1>
            <p class="text-xs mt-0.5 opacity-50 truncate">Guided migration from {{ $m->source_name }} · started {{ $m->created_at->format('d M Y') }} by {{ $m->creator?->name }}</p>
        </div>
        <a href="{{ route('tenant.data-import.index') }}" class="text-sm font-medium opacity-80 hover:opacity-100">Data import →</a>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-5">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800">{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-error>{{ $error }}</div>@endif

        {{-- Progress --}}
        <section class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $migBadge[$m->status] ?? '' }}" data-migration-status>{{ \App\Models\Tenant\DataMigration::STATUSES[$m->status] ?? $m->status }}</span>
                    <p class="text-sm text-slate-700"><span class="font-semibold">{{ $totals['finished'] }} of {{ $totals['steps'] }}</span> steps finished</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('tenant.data-import.migrations.report', $m->id) }}" class="btn btn-secondary btn-sm">Download reconciliation</a>
                    @if($open)
                        <button type="button" wire:click="complete" class="btn btn-primary btn-sm" data-complete>Mark migration complete</button>
                        <button type="button" wire:click="abandon" wire:confirm="Abandon this migration? Open imports are cancelled. Anything already imported stays in TTMed." class="btn btn-secondary btn-sm text-red-700">Abandon</button>
                    @elseif($m->status === 'completed')
                        <button type="button" wire:click="reopen" class="btn btn-secondary btn-sm">Reopen</button>
                    @endif
                </div>
            </div>
            <div class="mt-3 h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-blue-600 transition-all" style="width: {{ $pct }}%"></div></div>
            @if($m->notes)<p class="mt-3 text-sm text-slate-600 whitespace-pre-line">{{ $m->notes }}</p>@endif
            @if($open)
                <p class="mt-3 text-xs text-slate-500">Work down the list in order. Each file goes through the usual checks and review, and nothing already in TTMed is changed. Column matches you confirm are remembered for {{ $m->source_name }}, so the next file from it is matched for you.</p>
            @endif
        </section>

        {{-- Steps --}}
        <section class="bg-white rounded-xl border border-slate-200">
            <div class="px-5 py-3 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-900">Steps</h2></div>
            <ol class="divide-y divide-slate-100">
                @foreach($recon as $type => $r)
                    @php
                        $n++;
                        $t = \App\DataImport\ImportTypes::has($type) ? \App\DataImport\ImportTypes::get($type) : null;
                        $can = $t && in_array($type, $allowed, true);
                        [$bLabel, $bClass] = $stepBadge[$r['status']];
                    @endphp
                    <li class="px-5 py-4 {{ $r['skipped'] ? 'opacity-60' : '' }}" wire:key="step-{{ $type }}" data-step="{{ $type }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ in_array($r['status'], ['done', 'skipped']) ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700' }}">{{ in_array($r['status'], ['done', 'skipped']) ? '✓' : $n }}</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">{{ $r['label'] }}
                                        <span class="ml-2 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $bClass }}" data-step-status>{{ $bLabel }}</span></p>
                                    @if($t)<p class="text-xs text-slate-500 mt-0.5">{{ $t->description() }}</p>@endif
                                    @if($r['files'])
                                        <p class="text-xs text-slate-600 mt-1">
                                            {{ $r['files'] }} {{ $r['files'] === 1 ? 'file' : 'files' }} · {{ number_format($r['rows']) }} rows
                                            @if($r['imported'])<span class="text-emerald-700"> · {{ number_format($r['imported']) }} imported</span>@endif
                                            @if($r['linked'])<span class="text-teal-700"> · {{ number_format($r['linked']) }} linked</span>@endif
                                            @if($r['duplicate'])<span class="text-slate-500"> · {{ number_format($r['duplicate']) }} already in TTMed</span>@endif
                                            @if($r['skipped_rows'])<span class="text-slate-500"> · {{ number_format($r['skipped_rows']) }} skipped</span>@endif
                                            @if($r['errors'] + $r['failed'])<span class="text-red-700"> · {{ number_format($r['errors'] + $r['failed']) }} problems</span>@endif
                                        </p>
                                    @endif
                                    @if($r['waiting_for'] && !$r['skipped'] && $r['status'] === 'not_started')
                                        <p class="text-xs text-amber-700 mt-1">Do {{ implode(' and ', $r['waiting_for']) }} first, so these rows can find what they refer to.</p>
                                    @endif
                                </div>
                            </div>
                            @if($open && $can)
                            <div class="flex flex-wrap items-center gap-2">
                                @if($r['skipped'])
                                    <button type="button" wire:click="unskip('{{ $type }}')" class="btn btn-secondary btn-sm">Restore step</button>
                                @else
                                    @if($r['open_import'])
                                        <a href="{{ route('tenant.data-import.show', $r['open_import']->id) }}" class="btn btn-primary btn-sm">Continue import</a>
                                    @endif
                                    <a href="{{ route('tenant.data-import.template', ['type' => $type, 'format' => 'xlsx']) }}" class="btn btn-secondary btn-sm">Template</a>
                                    <button type="button" wire:click="openUpload('{{ $type }}')" class="btn btn-secondary btn-sm" data-upload-toggle>{{ $r['files'] ? 'Upload another file' : 'Upload file' }}</button>
                                    @if(!$r['open'] && !$r['files'])
                                        <button type="button" wire:click="skip('{{ $type }}')" class="text-xs font-medium text-slate-500 hover:text-slate-800 hover:underline">Not needed</button>
                                    @endif
                                @endif
                            </div>
                            @endif
                        </div>

                        @if($open && $uploadType === $type)
                            <form wire:submit="submitFile" class="mt-3 ml-9 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 space-y-2">
                                @error('file')<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $message }}</div>@enderror
                                <div class="flex flex-wrap items-end gap-3">
                                    <label class="block min-w-0 flex-1">
                                        <span class="block text-xs font-medium text-slate-600 mb-1">File from {{ $m->source_name }} (.xlsx or .csv)</span>
                                        <input type="file" wire:model="file" accept=".csv,.xlsx,.txt" class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-blue-600 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-white">
                                    </label>
                                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="file,submitFile">
                                        <span wire:loading.remove wire:target="submitFile">Upload and match columns</span>
                                        <span wire:loading wire:target="submitFile">Reading file…</span>
                                    </button>
                                </div>
                                <div wire:loading wire:target="file" class="text-xs text-slate-500">Uploading…</div>
                            </form>
                        @endif

                        @if($r['imports']->isNotEmpty())
                            <ul class="mt-2 ml-9 space-y-1">
                                @foreach($r['imports'] as $i)
                                    <li class="text-xs text-slate-600 flex flex-wrap gap-x-2">
                                        <a href="{{ route('tenant.data-import.show', $i->id) }}" class="font-medium text-blue-600 hover:underline">{{ $i->file_name }}</a>
                                        <span>{{ \App\Models\Tenant\DataImport::STATUSES[$i->status] ?? $i->status }}</span>
                                        <span class="text-slate-400">{{ $i->created_at->format('d M H:i') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ol>
            @if($open && $addable)
                <div class="px-5 py-3 border-t border-slate-100 flex flex-wrap items-center gap-2">
                    <select wire:model="addType" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800">
                        <option value="">Add another kind of data…</option>
                        @foreach($addable as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                    <button type="button" wire:click="addStep" class="btn btn-secondary btn-sm">Add step</button>
                </div>
            @endif
        </section>

        {{-- Reconciliation --}}
        <section class="bg-white rounded-xl border border-slate-200">
            <div class="px-5 py-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">Reconciliation</h2>
                <p class="text-xs text-slate-500 mt-0.5">Every row in every file, accounted for. Compare the totals with the record counts in {{ $m->source_name }} before you sign off.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm" data-reconciliation>
                    <thead class="bg-slate-50 text-left text-xs text-slate-500">
                        <tr>
                            <th class="px-4 py-2 font-medium">Data</th><th class="px-4 py-2 font-medium text-right">Rows in files</th>
                            <th class="px-4 py-2 font-medium text-right">Imported</th><th class="px-4 py-2 font-medium text-right">Linked</th>
                            <th class="px-4 py-2 font-medium text-right">Already in TTMed</th><th class="px-4 py-2 font-medium text-right">Skipped</th>
                            <th class="px-4 py-2 font-medium text-right">Errors / failed</th><th class="px-4 py-2 font-medium text-right">Not yet imported</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($recon as $type => $r)
                            <tr>
                                <td class="px-4 py-2 text-slate-800">{{ $r['label'] }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ number_format($r['rows']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $r['imported'] ? 'text-emerald-700' : 'text-slate-400' }}">{{ number_format($r['imported']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $r['linked'] ? 'text-teal-700' : 'text-slate-400' }}">{{ number_format($r['linked']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ number_format($r['duplicate']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ number_format($r['skipped_rows']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $r['errors'] + $r['failed'] ? 'text-red-700 font-semibold' : 'text-slate-400' }}">{{ number_format($r['errors'] + $r['failed']) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $r['not_imported'] + $r['unaccounted'] ? 'text-amber-700 font-semibold' : 'text-slate-400' }}">{{ number_format($r['not_imported'] + $r['unaccounted']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-50 font-semibold text-slate-900">
                        <tr>
                            <td class="px-4 py-2">Total</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['rows']) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['imported']) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['linked']) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['duplicate']) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['skipped_rows']) }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($totals['errors'] + $totals['failed']) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="px-5 py-3 text-xs text-slate-600 border-t border-slate-100"><span class="font-semibold" data-patients-linked>{{ number_format($totals['patients_linked']) }}</span> TTMed patients are tied to their {{ $m->source_name }} patient ID, so history files can refer to them by the old ID.</p>
        </section>
    </div>
</div>
