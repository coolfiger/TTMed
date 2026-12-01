@php
    $input = 'w-full border border-slate-200 rounded-xl px-3 py-2 text-sm focus:border-blue-500 focus:outline-none bg-white';
    $label = 'block text-xs font-semibold text-slate-500 uppercase mb-1';
@endphp
<div class="max-w-3xl space-y-5">
    @if($message)
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $message }}</div>
    @endif
    @if($error)
        <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">{{ $error }}</div>
    @endif

    <p class="text-sm text-slate-600">Two optional tools for doctors in the consultation screen. Use one, the other, or both. The AI scribe drafts the SOAP note from the conversation; OpenEvidence answers clinical questions from the medical literature in a separate tab.</p>

    {{-- AI scribe --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <div>
                <p class="text-sm font-semibold text-slate-700">AI scribe</p>
                <p class="text-xs text-slate-500">Records the consultation (with consent), transcribes it, and drafts the SOAP note with Claude for the doctor to review.</p>
            </div>
            <label class="flex items-center gap-2 text-sm cursor-pointer shrink-0">
                <span class="text-slate-500">Enabled</span>
                <input type="checkbox" wire:model="scribeEnabled" class="w-4 h-4 rounded text-blue-600" />
            </label>
        </div>
        <div class="p-5 space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}">Note drafting model</label>
                    <select wire:model="model" class="{{ $input }}">
                        @foreach($models as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}">Anthropic API key</label>
                    <input wire:model="anthropicKey" type="password" autocomplete="new-password"
                           placeholder="{{ $hasAnthropicKey ? '•••••••• saved — leave blank to keep' : 'sk-ant-…' }}" class="{{ $input }}" />
                    @if($hasAnthropicKey)
                        <button type="button" wire:click="removeKey('anthropic_key')" wire:confirm="Remove the Anthropic key? The AI scribe will be switched off." class="mt-1 text-xs text-red-600 hover:underline">Remove key</button>
                    @endif
                </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="{{ $label }}">Speech-to-text</label>
                    <select wire:model.live="sttProvider" class="{{ $input }}">
                        <option value="deepgram">Deepgram Nova-3 Medical</option>
                        <option value="assemblyai">AssemblyAI</option>
                        <option value="none">None (doctor types or pastes the conversation)</option>
                    </select>
                </div>
                @if($sttProvider !== 'none')
                <div>
                    <label class="{{ $label }}">{{ $sttProvider === 'deepgram' ? 'Deepgram' : 'AssemblyAI' }} API key</label>
                    <input wire:model="sttKey" type="password" autocomplete="new-password"
                           placeholder="{{ $hasSttKey ? '•••••••• saved — leave blank to keep' : 'Paste key' }}" class="{{ $input }}" />
                    @if($hasSttKey)
                        <button type="button" wire:click="removeKey('stt_key')" wire:confirm="Remove the speech-to-text key? Recording will be unavailable." class="mt-1 text-xs text-red-600 hover:underline">Remove key</button>
                    @endif
                </div>
                @endif
            </div>
            <div class="grid grid-cols-4 gap-4">
                <div>
                    <label class="{{ $label }}">Thoroughness</label>
                    <select wire:model="effort" class="{{ $input }}">
                        <option value="low">Low (fastest)</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}">Max recording</label>
                    <div class="flex items-center gap-1.5"><input wire:model="maxMinutes" type="number" min="1" max="60" class="{{ $input }}" /><span class="text-xs text-slate-500">min</span></div>
                </div>
                <div>
                    <label class="{{ $label }}">Keep transcripts</label>
                    <div class="flex items-center gap-1.5"><input wire:model="retentionDays" type="number" min="1" max="365" class="{{ $input }}" /><span class="text-xs text-slate-500">days</span></div>
                </div>
                <div>
                    <label class="{{ $label }}">Language</label>
                    <select wire:model="language" class="{{ $input }}">
                        <option value="en">English</option>
                        <option value="en-US">English (US)</option>
                        <option value="en-GB">English (UK)</option>
                    </select>
                </div>
            </div>
            @foreach(['retentionDays','maxMinutes','model','sttProvider'] as $f) @error($f)<p class="text-xs text-red-600">{{ $message }}</p>@enderror @endforeach

            <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 text-xs text-slate-600 space-y-1.5">
                <p class="font-semibold text-slate-700">How patient data is handled</p>
                <p>The doctor must record the patient's consent before each recording. Audio stays in this centre's private storage only until transcription finishes, then it is deleted. Claude receives the transcript with age, sex, chief complaint and triage vitals, never the patient's name, number or contact details.</p>
                <p>Drafts are clearly labelled as AI-generated and are never saved to the patient's record until the doctor inserts, edits and signs them. Transcripts are cleared after the retention period; every step is in the audit log.</p>
                <p>Sign a Business Associate / data processing agreement with Anthropic and your speech-to-text provider before using this with real patients, and enable zero data retention on those accounts where available.</p>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <button wire:click="saveScribe" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-xl">Save AI scribe</button>
                <button wire:click="testScribe" wire:loading.attr="disabled" class="border border-slate-300 text-slate-700 hover:bg-slate-50 text-sm font-medium px-4 py-2 rounded-xl">
                    <span wire:loading.remove wire:target="testScribe">Test connection</span><span wire:loading wire:target="testScribe">Testing…</span>
                </button>
            </div>
        </div>
    </div>

    {{-- OpenEvidence --}}
    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <div>
                <p class="text-sm font-semibold text-slate-700">OpenEvidence</p>
                <p class="text-xs text-slate-500">Adds an "Ask OpenEvidence" button to the consultation screen.</p>
            </div>
            <label class="flex items-center gap-2 text-sm cursor-pointer shrink-0">
                <span class="text-slate-500">Enabled</span>
                <input type="checkbox" wire:model="oeEnabled" class="w-4 h-4 rounded text-blue-600" />
            </label>
        </div>
        <div class="p-5 space-y-4">
            <div>
                <label class="{{ $label }}">OpenEvidence address</label>
                <input wire:model="oeUrl" type="url" class="{{ $input }}" />
                @error('oeUrl')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900 space-y-1.5">
                <p class="font-semibold">Limits to know</p>
                <p>OpenEvidence has no public API, so TTMed cannot send it questions or receive answers. The button opens OpenEvidence in a new tab where each doctor signs in with their own account, and copies a de-identified question (age, sex, clinical question; no name or ID) for them to paste.</p>
                <p>Free OpenEvidence accounts require a verified US healthcare professional (NPI). Doctors without one will need an OpenEvidence enterprise arrangement.</p>
            </div>
            <button wire:click="saveOpenEvidence" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-xl">Save OpenEvidence</button>
        </div>
    </div>
</div>
