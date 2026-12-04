<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">Queue Screens</h1>
            <p class="text-xs mt-0.5 opacity-50">Waiting-room display links for each branch</p>
        </div>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5">
        <div class="max-w-4xl space-y-4">
            <p class="text-sm text-slate-600">Open a branch's link on the waiting-room TV or display PC and make the browser full screen (F11). The screen needs no login and shows only queue numbers and shortened names. It updates by itself.</p>

            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <th class="px-4 py-2.5">Branch</th>
                            <th class="px-4 py-2.5">Screen link</th>
                            <th class="px-4 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($branches as $b)
                            @php $url = route('tenant.queue.screen', $b->screen_code ?: $b->id); @endphp
                            <tr wire:key="screen-{{ $b->id }}" x-data="{ copied: false }">
                                <td class="px-4 py-3 align-top">
                                    <p class="font-medium text-slate-800">{{ $b->name }}</p>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        {{ $b->is_main ? 'Main branch' : 'Branch' }}{{ $b->screen_code ? ' · code ' . $b->screen_code : '' }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    @if($b->is_active)
                                        <code class="text-xs bg-slate-100 text-slate-700 px-2 py-1 rounded break-all">{{ $url }}</code>
                                        @unless($b->screen_code)
                                            <p class="text-xs text-amber-700 mt-1">Using the branch number. Set a screen code on the branch for an easier link.</p>
                                        @endunless
                                    @else
                                        <span class="text-xs text-slate-500">Branch is inactive, so its screen is off.</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                                    @if($b->is_active)
                                        <button type="button" x-on:click="navigator.clipboard?.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                                class="text-xs border border-slate-300 hover:bg-slate-50 rounded-lg px-2.5 py-1.5">
                                            <span x-show="!copied">Copy link</span><span x-show="copied" x-cloak class="text-emerald-700">Copied</span>
                                        </button>
                                        <a href="{{ $url }}" target="_blank" rel="noopener" class="ml-1 text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-2.5 py-1.5">Open</a>
                                    @endif
                                    @if($canEdit)
                                        <a href="{{ route('tenant.branches.edit', $b->id) }}" class="ml-1 text-xs text-blue-700 hover:underline">{{ $b->screen_code ? 'Change code' : 'Set code' }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-8 text-center text-sm text-slate-500">No branches yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
