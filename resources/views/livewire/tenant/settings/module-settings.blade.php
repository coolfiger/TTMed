<div class="max-w-3xl space-y-5">
    @if($message)<div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">{{ $message }}</div>@endif
    @if($error)<div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">{{ $error }}</div>@endif

    <p class="text-sm text-slate-600">Switch each integration on or off for this centre. Switching a module off hides it from staff and stops its background jobs straight away; its settings and any records it already brought in are kept.</p>

    @foreach($groups as $group => $mods)
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-2.5 bg-slate-50 border-b border-slate-200">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $group }}</p>
            </div>
            <div class="divide-y divide-slate-100">
                @foreach($mods as $key => $m)
                    @php $on = $states[$key]; @endphp
                    <div class="px-5 py-3.5 flex items-center gap-4" wire:key="mod-{{ $key }}">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-800">{{ $m['label'] }}</p>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $m['about'] }}</p>
                            @if(!$on && $blockers[$key])
                                <p class="text-xs text-amber-700 mt-1">{{ $blockers[$key] }}</p>
                            @endif
                        </div>
                        <a href="{{ route('tenant.settings.integrations', ['tab' => $m['tab']]) }}" class="text-xs text-blue-700 hover:underline shrink-0">Configure</a>
                        <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $m['label'] }}"
                                wire:click="toggle('{{ $key }}')" wire:loading.attr="disabled"
                                class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition {{ $on ? 'bg-emerald-500' : 'bg-slate-300' }}">
                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition {{ $on ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
