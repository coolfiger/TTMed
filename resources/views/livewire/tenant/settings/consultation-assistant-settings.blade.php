@php
    $input = 'w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:border-blue-500 focus:outline-none bg-white';
    $label = 'block text-xs font-semibold text-slate-500 uppercase mb-1';
    $pill = fn ($on) => '<a href="' . route('tenant.settings.integrations', ['tab' => 'modules']) . '" class="text-[11px] font-semibold px-2 py-0.5 rounded-full ' . ($on ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600') . '" title="Switch on or off in the Modules tab">' . ($on ? 'On' : 'Off') . '</a>';
    $card = 'bg-white rounded-2xl border border-slate-200 overflow-hidden';
    $head = 'px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3';
    $btn = 'bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-xl';
@endphp
<div class="max-w-3xl space-y-5">
    @if($message)<div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $message }}</div>@endif
    @if($error)<div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">{{ $error }}</div>@endif

    <p class="text-sm text-slate-600">Set up the consultation tools here, then switch each one on or off in the <a href="{{ route('tenant.settings.integrations', ['tab' => 'modules']) }}" class="text-blue-700 hover:underline">Modules</a> tab.</p>

    {{-- Claude --}}
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <div>
                <p class="text-sm font-semibold text-slate-700">Claude (Anthropic) API</p>
                <p class="text-xs text-slate-500">Drafts AI scribe notes and summarises evidence-search results.</p>
            </div>
        </div>
        <div class="p-5 space-y-4">
            <div class="grid grid-cols-3 gap-4">
                <div class="col-span-2">
                    <label class="{{ $label }}">API key</label>
                    <input wire:model="anthropicKey" type="password" autocomplete="new-password" placeholder="{{ $hasAnthropicKey ? '•••••••• saved, leave blank to keep' : 'sk-ant-…' }}" class="{{ $input }}" />
                    @if($hasAnthropicKey)<button type="button" wire:click="removeKey('anthropic_key')" wire:confirm="Remove the Claude key? The AI scribe will be switched off." class="mt-1 text-xs text-red-600 hover:underline">Remove key</button>@endif
                </div>
                <div>
                    <label class="{{ $label }}">Thoroughness</label>
                    <select wire:model="effort" class="{{ $input }}"><option value="low">Low (fastest)</option><option value="medium">Medium</option><option value="high">High</option></select>
                </div>
            </div>
            <div>
                <label class="{{ $label }}">Model</label>
                <select wire:model="model" class="{{ $input }}">@foreach($models as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </div>
            <p class="text-xs text-slate-500">Roughly US$0.02–0.05 per drafted note on Opus 5.5. Sign a data processing agreement with Anthropic and turn on zero data retention before using real patient data.</p>
            <div class="flex items-center gap-2">
                <button wire:click="saveClaude" class="{{ $btn }}">Save Claude settings</button>
                <button wire:click="testScribe" wire:loading.attr="disabled" class="border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-medium px-4 py-2 rounded-xl">
                    <span wire:loading.remove wire:target="testScribe">Test connection</span><span wire:loading wire:target="testScribe">Testing…</span>
                </button>
            </div>
        </div>
    </div>

    {{-- AI scribe --}}
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <div>
                <p class="text-sm font-semibold text-slate-700">AI scribe</p>
                <p class="text-xs text-slate-500">Records the consultation with consent, transcribes it, and drafts the SOAP note.</p>
            </div>
            {!! $pill($states['ai_scribe']) !!}
        </div>
        <div class="p-5 space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}">Speech-to-text</label>
                    <select wire:model.live="sttProvider" class="{{ $input }}">
                        <option value="whisper_local">Local Whisper on this server (free){{ $whisperReady ? '' : ' (not installed)' }}</option>
                        <option value="deepgram">Deepgram Nova-3 Medical (about US$0.004/min)</option>
                        <option value="assemblyai">AssemblyAI</option>
                        <option value="none">None (doctor types or pastes the conversation)</option>
                    </select>
                    @error('sttProvider')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                @if(in_array($sttProvider, ['deepgram', 'assemblyai'], true))
                    <div>
                        <label class="{{ $label }}">{{ $sttProvider === 'deepgram' ? 'Deepgram' : 'AssemblyAI' }} API key</label>
                        <input wire:model="sttKey" type="password" autocomplete="new-password" placeholder="{{ $hasSttKey ? '•••••••• saved, leave blank to keep' : 'Paste key' }}" class="{{ $input }}" />
                        @if($hasSttKey)<button type="button" wire:click="removeKey('stt_key')" wire:confirm="Remove the speech-to-text key? Recording will be unavailable." class="mt-1 text-xs text-red-600 hover:underline">Remove key</button>@endif
                    </div>
                @elseif($sttProvider === 'whisper_local')
                    <p class="text-xs {{ $whisperReady ? 'text-emerald-700' : 'text-amber-700' }} self-end pb-2">
                        {{ $whisperReady ? 'Installed. Audio never leaves this server; transcription takes a few minutes per consultation on CPU.' : 'Not installed on this server yet. The platform administrator needs to install whisper.cpp first.' }}
                    </p>
                @endif
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div><label class="{{ $label }}">Max recording</label><div class="flex items-center gap-1.5"><input wire:model="maxMinutes" type="number" min="1" max="60" class="{{ $input }}" /><span class="text-xs text-slate-500">min</span></div></div>
                <div><label class="{{ $label }}">Keep transcripts</label><div class="flex items-center gap-1.5"><input wire:model="retentionDays" type="number" min="1" max="365" class="{{ $input }}" /><span class="text-xs text-slate-500">days</span></div></div>
                <div><label class="{{ $label }}">Language</label><select wire:model="language" class="{{ $input }}"><option value="en">English</option><option value="en-US">English (US)</option><option value="en-GB">English (UK)</option></select></div>
            </div>
            @foreach(['retentionDays','maxMinutes'] as $f) @error($f)<p class="text-xs text-red-600">{{ $message }}</p>@enderror @endforeach
            <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 text-xs text-slate-600 space-y-1.5">
                <p class="font-semibold text-slate-700">How patient data is handled</p>
                <p>The doctor records the patient's consent before each session. Audio is deleted as soon as it is transcribed. Claude receives the transcript with age, sex, chief complaint and triage vitals, never the patient's name, number or contact details. Drafts are labelled as AI-generated and only reach the record when the doctor inserts, edits and signs them. Transcripts are cleared after the retention period, and every step is audited.</p>
            </div>
            <button wire:click="saveScribe" class="{{ $btn }}">Save AI scribe</button>
        </div>
    </div>

    {{-- Evidence search --}}
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <div>
                <p class="text-sm font-semibold text-slate-700">Evidence search (PubMed)</p>
                <p class="text-xs text-slate-500">Free literature search from the consultation screen. Works for every doctor; no US licence needed.</p>
            </div>
            {!! $pill($states['evidence_search']) !!}
        </div>
        <div class="p-5 space-y-4">
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" wire:model="evSummarize" class="mt-0.5 rounded text-blue-600">
                <span><b>Summarise the papers with Claude</b> <span class="text-slate-500">(uses the Claude key above, about US$0.01–0.03 per question). Without it, doctors get the list of papers and abstracts only, which is completely free.</span></span>
            </label>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="{{ $label }}">Papers per search</label><input wire:model="evMaxPapers" type="number" min="3" max="10" class="{{ $input }}" />@error('evMaxPapers')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                <div>
                    <label class="{{ $label }}">NCBI API key (optional)</label>
                    <input wire:model="ncbiKey" type="password" autocomplete="new-password" placeholder="{{ $hasNcbiKey ? '•••••••• saved, leave blank to keep' : 'Free from ncbi.nlm.nih.gov' }}" class="{{ $input }}" />
                    @if($hasNcbiKey)<button type="button" wire:click="removeKey('ncbi_key')" class="mt-1 text-xs text-red-600 hover:underline">Remove key</button>@endif
                </div>
            </div>
            <p class="text-xs text-slate-500">Only the clinical question is sent to PubMed. The current patient's name, numbers and contact details are removed automatically. Searches favour systematic reviews, guidelines and trials from the last 10 years.</p>
            <button wire:click="saveEvidence" class="{{ $btn }}">Save evidence search</button>
        </div>
    </div>

    {{-- OpenEvidence --}}
    <div class="{{ $card }}">
        <div class="{{ $head }}">
            <div>
                <p class="text-sm font-semibold text-slate-700">OpenEvidence link</p>
                <p class="text-xs text-slate-500">Opens OpenEvidence in a new tab with a de-identified question copied to paste.</p>
            </div>
            {!! $pill($states['openevidence']) !!}
        </div>
        <div class="p-5 space-y-4">
            <div>
                <label class="{{ $label }}">OpenEvidence address</label>
                <input wire:model="oeUrl" type="url" class="{{ $input }}" />
                @error('oeUrl')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3">OpenEvidence has no public API, so nothing is sent from TTMed. Free accounts need a verified US clinician (NPI); other doctors need an enterprise arrangement or can use Evidence search instead.</p>
            <button wire:click="saveOpenEvidence" class="{{ $btn }}">Save OpenEvidence</button>
        </div>
    </div>
</div>
