<div class="relative inline-block text-left" data-email-document="{{ $type }}">
    @if($can)
    <button type="button" wire:click="toggle"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white font-medium text-slate-700 hover:bg-slate-50 transition {{ $size === 'sm' ? 'px-2.5 py-1 text-xs' : 'px-3 py-1.5 text-sm' }}"
            title="Email the {{ strtolower($label) }} as a PDF">
        <svg class="{{ $size === 'sm' ? 'w-3.5 h-3.5' : 'w-4 h-4' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
        Email
    </button>
    @if($result)<span class="ml-2 text-xs text-emerald-700" data-email-result>{{ $result }}</span>@endif

    @if($open)
    <div class="absolute z-50 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-4 shadow-xl {{ $align === 'right' ? 'right-0' : 'left-0' }}" wire:keydown.escape="toggle">
        <p class="text-sm font-semibold text-slate-800">Email {{ strtolower($label) }}</p>
        <p class="text-xs text-slate-500 mt-0.5">Sent as a PDF from your centre. Check the address: this contains private health information.</p>
        <label class="block mt-3 text-xs font-medium text-slate-600">To</label>
        <input type="email" wire:model="to" placeholder="patient@example.com" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:border-blue-500 focus:outline-none" data-email-to>
        @error('to')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        @if($to === '')<p class="mt-1 text-xs text-amber-700">No email on the patient's file. Type one to send it.</p>@endif
        <label class="block mt-3 text-xs font-medium text-slate-600">Note (optional)</label>
        <textarea wire:model="note" rows="2" maxlength="1000" class="mt-1 w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:border-blue-500 focus:outline-none"></textarea>
        @if($error)<p class="mt-2 text-xs text-red-700" data-email-error>{{ $error }}</p>@endif
        @if($lastSent)<p class="mt-2 text-[11px] text-slate-400">Last sent to {{ $lastSent }}.</p>@endif
        <div class="mt-3 flex justify-end gap-2">
            <button type="button" wire:click="toggle" class="rounded-md px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100">Cancel</button>
            <button type="button" wire:click="send" wire:loading.attr="disabled" class="rounded-md bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700" data-email-send>
                <span wire:loading.remove wire:target="send">Send</span><span wire:loading wire:target="send">Sending…</span></button>
        </div>
    </div>
    @endif
    @endif
</div>
