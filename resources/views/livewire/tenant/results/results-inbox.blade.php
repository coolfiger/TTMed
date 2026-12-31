<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Results</h1>
            <p class="text-xs mt-0.5 opacity-50">Lab results and imaging reports waiting for review. Critical first, then abnormal, then the longest waiting.</p>
        </div>
    </div>
    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800" data-message>{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-error>{{ $error }}</div>@endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex gap-2">
                @foreach(['mine' => 'Waiting for me' . ($mine ? " ({$mine})" : ''), 'everyone' => "Everyone's", 'reviewed' => 'Reviewed by me (14 days)'] as $k => $l)
                    <button type="button" wire:click="$set('show', '{{ $k }}')" class="rounded-full px-3 py-1.5 text-sm {{ $show === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}" data-show="{{ $k }}">{{ $l }}</button>
                @endforeach
            </div>
            @if($normalCount > 1)
                <button type="button" wire:click="reviewAllNormal" wire:confirm="Mark all {{ $normalCount }} lab orders whose results are all normal as reviewed?" class="btn btn-secondary btn-sm" data-review-normal>Mark all {{ $normalCount }} normal lab results reviewed</button>
            @endif
        </div>

        <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
            @if($items->isEmpty())
                <p class="px-5 py-12 text-center text-sm text-slate-500" data-empty>{{ $show === 'reviewed' ? 'Nothing reviewed in the last 14 days.' : 'Nothing waiting. All caught up.' }}</p>
            @else
            <ul class="divide-y divide-slate-100" data-items>
                @foreach($items as $i)
                    <li class="px-5 py-3 {{ $i['critical'] && $show !== 'reviewed' ? 'bg-red-50/60' : '' }}" wire:key="{{ $i['key'] }}" data-item="{{ $i['kind'] }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 text-sm">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase {{ $i['kind'] === 'lab' ? 'bg-indigo-50 text-indigo-700' : 'bg-teal-50 text-teal-700' }}">{{ $i['kind'] === 'lab' ? 'Lab' : 'Imaging' }}</span>
                                    @if($i['critical'])<span class="rounded bg-red-600 px-1.5 py-0.5 text-[10px] font-bold text-white">CRITICAL</span>
                                    @elseif($i['abnormal'])<span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800">{{ $i['abnormal'] }} ABNORMAL</span>
                                    @elseif($show !== 'reviewed' && !$i['partial'] && $i['kind'] === 'lab')<span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">ALL NORMAL</span>@endif
                                    @if($i['partial'])<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">PARTIAL</span>@endif
                                    @if($i['patient'])<a href="{{ route('tenant.patients.show', $i['patient']->id) }}" class="font-semibold text-slate-900 hover:text-blue-700">{{ $i['patient']->first_name }} {{ $i['patient']->last_name }}</a>
                                        <span class="text-xs text-slate-500">{{ $i['patient']->patient_number }}</span>@endif
                                </p>
                                <p class="mt-0.5 text-slate-700">{{ $i['title'] }}</p>
                                @if($i['detail'])<p class="mt-0.5 text-xs {{ $i['critical'] ? 'text-red-700 font-medium' : 'text-slate-600' }} {{ $open === $i['key'] ? '' : 'line-clamp-2' }}">{{ $i['detail'] }}</p>@endif
                                <p class="mt-0.5 text-xs text-slate-400">{{ $i['number'] }} · @if($show === 'reviewed')reviewed {{ $i['reviewed_at']?->format('d M H:i') }} @else received {{ $i['received_at']?->diffForHumans() }} @endif @if($i['ordered_by'] && $show !== 'mine') · ordered by {{ $i['ordered_by'] }}@endif</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if($i['detail'] && strlen($i['detail']) > 140)<button type="button" wire:click="$set('open', '{{ $open === $i['key'] ? '' : $i['key'] }}')" class="text-xs text-slate-500 hover:underline">{{ $open === $i['key'] ? 'Less' : 'More' }}</button>@endif
                                <a href="{{ $i['url'] }}" class="btn btn-secondary btn-sm">Open</a>
                                @if($show !== 'reviewed' && !$i['critical'] && !$i['abnormal'] && !$i['partial'])
                                    <button type="button" wire:click="review('{{ $i['kind'] }}', {{ $i['id'] }})" class="btn btn-primary btn-sm" data-quick-review>Reviewed</button>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            @endif
        </section>
        <p class="text-xs text-slate-500">Critical and abnormal results, and orders still waiting for some results, open on their own page to be reviewed. Results that are all normal can be marked reviewed here.</p>
    </div>
</div>
