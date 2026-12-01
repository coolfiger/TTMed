@php
    $st = $session?->status ?? $status;
    $busy = in_array($st, ['uploaded', 'transcribing', 'drafting'], true);
    $sections = ['subjective' => 'Subjective', 'objective' => 'Objective', 'assessment' => 'Assessment', 'plan' => 'Plan',
                 'investigations_ordered' => 'Investigations ordered', 'follow_up_instructions' => 'Follow-up'];
@endphp
<div>
@if($scribeOn || $oeUrl || $evidenceOn)
<div class="bg-white rounded-xl border border-violet-200 overflow-hidden" x-data="{ oeOpen: false, evOpen: false }" @if($busy) wire:poll.2s="refreshStatus" @endif>
    <div class="px-4 py-2.5 bg-violet-50 border-b border-violet-200 flex items-center justify-between gap-3">
        <button type="button" wire:click="$toggle('open')" class="flex items-center gap-2 text-left">
            <svg class="w-4 h-4 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 18.5a6.5 6.5 0 006.5-6.5V11M12 18.5A6.5 6.5 0 015.5 12v-1M12 18.5V22m0-7a3 3 0 01-3-3V5a3 3 0 116 0v7a3 3 0 01-3 3z"/></svg>
            <span class="text-xs font-semibold uppercase tracking-wide text-violet-700">Consultation assistant</span>
            @if($busy)<span class="text-xs text-violet-600">· working…</span>@elseif($st === 'drafted')<span class="text-xs font-semibold text-violet-700">· draft ready</span>@endif
        </button>
        <div class="flex items-center gap-2">
            @if($evidenceOn)
                <button type="button" x-on:click="evOpen = !evOpen; oeOpen = false" class="text-xs font-semibold text-emerald-700 border border-emerald-300 hover:bg-emerald-50 rounded-lg px-2.5 py-1">Search evidence</button>
            @endif
            @if($oeUrl)
                <button type="button" x-on:click="oeOpen = !oeOpen; evOpen = false" class="text-xs font-semibold text-sky-700 border border-sky-300 hover:bg-sky-50 rounded-lg px-2.5 py-1">Ask OpenEvidence</button>
            @endif
        </div>
    </div>

    @if($evidenceOn)
        <div x-show="evOpen" x-cloak class="px-4 py-3 border-b border-slate-100 bg-emerald-50/40 space-y-3">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Clinical question (patient names and numbers are removed automatically)</label>
                <div class="flex items-start gap-2">
                    <textarea wire:model="evQuestion" rows="2" wire:keydown.ctrl.enter="searchEvidence" class="flex-1 rounded-lg border border-slate-200 text-sm px-3 py-2 focus:ring-2 focus:ring-emerald-500 focus:outline-none resize-none" placeholder="e.g. first-line treatment for uncomplicated hypertension in adults of African descent"></textarea>
                    <button type="button" wire:click="searchEvidence" wire:loading.attr="disabled" wire:target="searchEvidence" class="text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2 shrink-0">
                        <span wire:loading.remove wire:target="searchEvidence">Search</span><span wire:loading wire:target="searchEvidence">Searching…</span>
                    </button>
                </div>
            </div>
            @if($evError)<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $evError }}</div>@endif
            @if($evResult)
                @if($evResult['summary'])
                    <div class="rounded-lg border border-emerald-200 bg-white p-3" x-data="{ copied: false }">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">AI summary of the papers below. Check the sources.</p>
                            <button type="button" class="text-xs text-emerald-700 hover:underline" x-on:click="navigator.clipboard?.writeText(@js($evResult['summary'])).then(() => { copied = true; setTimeout(() => copied = false, 2500) })"><span x-show="!copied">Copy</span><span x-show="copied" x-cloak>Copied</span></button>
                        </div>
                        <p class="mt-1 text-sm text-slate-800 whitespace-pre-line">{{ $evResult['summary'] }}</p>
                    </div>
                @elseif($evResult['summary_error'])
                    <p class="text-xs text-amber-800">{{ $evResult['summary_error'] }}</p>
                @endif
                @forelse($evResult['papers'] as $paper)
                    <details class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                        <summary class="cursor-pointer text-sm text-slate-800">
                            <span class="font-medium">{{ $paper['title'] }}</span>
                            <span class="text-xs text-slate-500">· {{ $paper['journal'] }} {{ $paper['year'] }}@if($paper['types']) · {{ implode(', ', $paper['types']) }}@endif · PMID {{ $paper['pmid'] }}</span>
                        </summary>
                        <p class="mt-2 text-xs text-slate-600 whitespace-pre-line">{{ $paper['abstract'] ?: 'No abstract available.' }}</p>
                        <a href="{{ $paper['url'] }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block text-xs text-blue-700 hover:underline">Open on PubMed ↗</a>
                    </details>
                @empty
                    <p class="text-sm text-slate-500">No papers found. Try fewer or more general terms.</p>
                @endforelse
                <p class="text-[11px] text-slate-500">Searched PubMed for: <i>{{ $evResult['terms'] }}</i>. Results are not saved to the patient record.</p>
            @endif
        </div>
    @endif

    @if($oeUrl)
        <div x-show="oeOpen" x-cloak class="px-4 py-3 border-b border-slate-100 bg-sky-50/50" x-data="{ q: @js($question), copied: false }">
            <label class="block text-xs font-semibold text-slate-600 mb-1">Clinical question (de-identified — do not add names, IDs or contact details)</label>
            <textarea x-model="q" rows="2" class="w-full rounded-lg border border-slate-200 text-sm px-3 py-2 focus:ring-2 focus:ring-sky-500 focus:outline-none resize-none"></textarea>
            <div class="mt-2 flex items-center gap-2">
                <button type="button" class="text-xs font-semibold bg-sky-600 hover:bg-sky-700 text-white rounded-lg px-3 py-1.5"
                        x-on:click="navigator.clipboard?.writeText(q).then(() => { copied = true; setTimeout(() => copied = false, 3000) }); window.open(@js($oeUrl), '_blank', 'noopener'); $wire.logOpenEvidence()">
                    Copy question &amp; open OpenEvidence
                </button>
                <span x-show="copied" x-cloak class="text-xs text-emerald-700">Copied — paste it into OpenEvidence.</span>
            </div>
            <p class="mt-1.5 text-[11px] text-slate-500">Opens in a new tab with your own OpenEvidence account. Nothing is sent from TTMed. Answers are not saved to the patient record; copy anything you use into your note.</p>
        </div>
    @endif

    @if($scribeOn && $open)
    <div class="p-4 space-y-3">
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $error }}</div>@endif

        @if($locked)
            <p class="text-sm text-slate-500">This note is finalised. The AI scribe is not available.</p>

        {{-- 1. Consent --}}
        @elseif(!$session || in_array($st, ['discarded'], true))
            <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 space-y-2">
                <p class="text-sm text-slate-700">Before recording, tell the patient: <i>"I'd like to use an AI assistant that listens to our conversation and drafts my notes. I'll check everything. The recording is deleted once it's transcribed. Is that okay?"</i></p>
                <label class="flex items-start gap-2 text-sm text-slate-800">
                    <input type="checkbox" wire:model="consent" class="mt-0.5 rounded text-violet-600">
                    <span>The patient (or guardian) agreed to AI-assisted note taking.</span>
                </label>
                <div class="flex items-center gap-3 text-xs text-slate-600">
                    <span>Consent was</span>
                    <label class="flex items-center gap-1"><input type="radio" wire:model="consentMethod" value="verbal"> verbal</label>
                    <label class="flex items-center gap-1"><input type="radio" wire:model="consentMethod" value="written"> written</label>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($canRecord)
                    <button type="button" wire:click="begin('recording')" class="text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white rounded-lg px-3 py-1.5">Start recording</button>
                @endif
                <button type="button" wire:click="begin('text')" class="text-sm font-medium border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5">Type or paste the conversation instead</button>
                @unless($canRecord)<span class="text-xs text-slate-500">Recording isn't set up for this centre.</span>@endunless
            </div>

        {{-- 2a. Record --}}
        @elseif($st === 'consented' && $session->mode === 'recording')
            <div wire:key="recorder-{{ $session->id }}" x-data="scribeRecorder({{ $maxMinutes }})" x-init="{{ $justStarted ? 'start()' : '' }}" class="space-y-2">
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-1.5 text-sm font-semibold" :class="paused ? 'text-amber-700' : 'text-red-600'">
                        <span class="w-2.5 h-2.5 rounded-full" :class="paused ? 'bg-amber-500' : 'bg-red-600 animate-pulse'"></span>
                        <span x-text="state === 'uploading' ? 'Uploading…' : (state === 'upload-failed' ? 'Upload failed' : (paused ? 'Paused' : (state === 'recording' ? 'Recording' : (state === 'starting' ? 'Starting microphone…' : 'Ready to record'))))"></span>
                    </span>
                    <span class="font-mono text-sm text-slate-700" x-text="clock()"></span>
                    <span class="text-xs text-slate-400">max {{ $maxMinutes }} min</span>
                </div>
                <div class="flex items-center gap-2" x-show="state === 'idle'">
                    <button type="button" x-on:click="start()" class="text-sm font-semibold bg-red-600 hover:bg-red-700 text-white rounded-lg px-3 py-1.5">Start microphone</button>
                    <button type="button" wire:click="discard" class="text-sm text-slate-500 hover:text-red-600 px-2">Cancel</button>
                </div>
                <div class="flex items-center gap-2" x-show="state === 'upload-failed'">
                    <button type="button" x-on:click="upload()" class="text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white rounded-lg px-3 py-1.5">Retry upload</button>
                    <button type="button" x-on:click="cancel()" class="text-sm text-slate-500 hover:text-red-600 px-2">Discard recording</button>
                </div>
                <div class="flex items-center gap-2" x-show="state === 'recording'">
                    <button type="button" x-on:click="togglePause()" class="text-sm border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5" x-text="paused ? 'Resume' : 'Pause'"></button>
                    <button type="button" x-on:click="stop()" class="text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white rounded-lg px-3 py-1.5">Stop &amp; draft note</button>
                    <button type="button" x-on:click="cancel()" class="text-sm text-slate-500 hover:text-red-600 px-2">Cancel</button>
                </div>
                <p x-show="micError" x-text="micError" class="text-sm text-red-700"></p>
                <div class="h-1.5 bg-slate-100 rounded" x-show="state === 'uploading'"><div class="h-1.5 bg-violet-500 rounded" :style="`width:${progress}%`"></div></div>
            </div>

        {{-- 2b. Type / paste --}}
        @elseif($st === 'consented')
            <textarea wire:model="transcriptText" rows="6" placeholder="Paste or type the conversation, or use your device's dictation. Label speakers if you can (Doctor: … / Patient: …)."
                      class="w-full rounded-lg border border-slate-200 text-sm px-3 py-2 focus:ring-2 focus:ring-violet-500 focus:outline-none"></textarea>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="submitText" class="text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white rounded-lg px-3 py-1.5">Draft note</button>
                <button type="button" wire:click="discard" class="text-sm text-slate-500 hover:text-red-600 px-2">Cancel</button>
            </div>

        {{-- 3. Working --}}
        @elseif($busy)
            <div class="flex items-center gap-3 text-sm text-slate-700">
                <svg class="w-4 h-4 animate-spin text-violet-600" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                {{ $st === 'transcribing' ? 'Transcribing the recording…' : ($st === 'drafting' ? 'Drafting the note…' : 'Queued…') }}
                <span class="text-xs text-slate-400">You can keep working; this updates by itself.</span>
            </div>

        {{-- 4. Draft --}}
        @elseif($st === 'drafted' && $session->draft)
            <div class="rounded-lg border border-violet-200 bg-violet-50/40 p-3 space-y-2">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-violet-700">AI-generated draft — check every line before saving</p>
                @if(!empty($session->draft['flags']))
                    <div class="rounded-md bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-900">
                        <p class="font-semibold">Please verify</p>
                        <ul class="list-disc pl-4 mt-0.5 space-y-0.5">@foreach($session->draft['flags'] as $f)<li>{{ $f }}</li>@endforeach</ul>
                    </div>
                @endif
                @foreach($sections as $k => $label)
                    @if(($session->draft[$k] ?? '') !== '')
                        <div>
                            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">{{ $label }}</p>
                            <p class="text-sm text-slate-800 whitespace-pre-line">{{ $session->draft[$k] }}</p>
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" wire:click="insert('append')" class="text-sm font-semibold bg-violet-600 hover:bg-violet-700 text-white rounded-lg px-3 py-1.5">Insert into note</button>
                <button type="button" wire:click="insert('replace')" wire:confirm="Replace what is already in the SOAP fields with the draft?" class="text-sm border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5">Replace note fields</button>
                <button type="button" wire:click="discard" wire:confirm="Discard this draft and its transcript?" class="text-sm text-slate-500 hover:text-red-600 px-2">Discard</button>
                @if($session->transcript)
                    <details class="w-full mt-1"><summary class="text-xs text-slate-500 cursor-pointer">Show transcript</summary>
                        <p class="mt-1 text-xs text-slate-600 whitespace-pre-line max-h-60 overflow-y-auto border border-slate-200 rounded p-2 bg-slate-50">{{ $session->transcript }}</p>
                    </details>
                @endif
            </div>

        @elseif($st === 'applied')
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm text-emerald-700">Draft inserted into the note. Review and edit it, then Save and Finalize as usual.</p>
                <button type="button" wire:click="discard" class="text-xs text-slate-500 hover:text-slate-700">New recording</button>
            </div>

        @elseif($st === 'failed')
            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-800">{{ $session->error ?? 'Drafting failed.' }}</div>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="retry" class="text-sm border border-slate-300 hover:bg-slate-50 rounded-lg px-3 py-1.5">{{ $session->transcript ? 'Try drafting again' : 'Record again' }}</button>
                <button type="button" wire:click="discard" class="text-sm text-slate-500 hover:text-red-600 px-2">Discard</button>
            </div>
        @endif
    </div>
    @elseif($scribeOn && !$open)
        <div class="px-4 py-2.5"><button type="button" wire:click="$set('open', true)" class="text-sm text-violet-700 font-medium hover:underline">Use the AI scribe for this consultation</button></div>
    @endif
</div>
@endif
</div>
