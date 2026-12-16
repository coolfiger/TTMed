<div>
    @if(!$canUpload)
        {{-- Nothing to show: this person cannot add documents. --}}
    @elseif(!$session)
        <button type="button" wire:click="start"
            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
            Add with phone (QR)
        </button>
        @if($error) <p class="mt-2 text-xs text-red-600">{{ $error }}</p> @endif
    @else
        <div wire:poll.3s class="rounded-xl border border-blue-200 bg-blue-50/60 p-4">
            @if($session->isOpen())
                <div class="flex flex-col sm:flex-row gap-4">
                    <div class="bg-white rounded-lg p-2 self-center sm:self-start flex-shrink-0 [&_svg]:w-48 [&_svg]:h-48">{!! $qrSvg !!}</div>
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="font-semibold text-slate-800">Scan with a phone camera</p>
                        <ol class="mt-1 list-decimal list-inside text-slate-600 space-y-0.5">
                            <li>Point the phone's camera at this code and open the link.</li>
                            <li>Check the name on the phone matches this patient.</li>
                            <li>Take a photo of each page or X-ray. Each one appears below.</li>
                        </ol>
                        <p class="mt-2 text-xs text-slate-500">This code only adds files to this patient and stops working at {{ $session->expires_at->format('g:i A') }} or when you press Done.</p>
                    </div>
                </div>
            @else
                <p class="text-sm font-semibold text-slate-700">This QR code has {{ $session->ended_at ? 'been closed' : 'expired' }}.</p>
            @endif

            <div class="mt-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Received ({{ $received->count() }})</p>
                @forelse($received as $doc)
                    <div class="mt-1.5 flex items-center justify-between gap-3 rounded-lg bg-white border border-slate-200 px-3 py-2">
                        <span class="text-sm text-slate-800 truncate">✓ {{ $doc->title }}</span>
                        <a href="{{ route('tenant.documents.view', $doc->id) }}" target="_blank" class="text-xs font-semibold text-blue-600 hover:text-blue-800 flex-shrink-0">View</a>
                    </div>
                @empty
                    <p class="mt-1 text-sm text-slate-400">Waiting for the first photo…</p>
                @endforelse
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" wire:click="finish" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Done</button>
                <button type="button" wire:click="start" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">New QR code</button>
            </div>
        </div>
    @endif
</div>
