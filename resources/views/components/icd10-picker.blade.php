@props([
    'model',                 // Livewire property that receives the code, e.g. "condition.icd10"
    'textModel' => null,     // optional property filled with the condition text when a code is picked
    'idModel' => null,       // optional property that receives the icd10_codes id
    'fill' => 'empty',       // fill textModel: 'empty' (only if blank), 'always' or 'never'
    'code' => null,          // code already saved, shown on load
    'description' => null,
    'placeholder' => 'ICD-10: type a code or condition',
    'inputClass' => 'w-full text-sm border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500',
])
<div {{ $attributes->merge(['class' => 'relative']) }} wire:ignore
     x-data="icd10Picker(@js(['url' => route('tenant.icd10.search'), 'model' => $model, 'textModel' => $textModel, 'idModel' => $idModel, 'fill' => $fill, 'code' => $code, 'description' => $description]))"
     x-on:click.outside="open = false" data-icd10-picker>
    <div class="relative">
        <input type="text" x-model="q" x-on:input.debounce.150ms="search()" x-on:focus="if (results.length) open = true"
               x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
               x-on:keydown.enter.prevent.stop="enter()" x-on:keydown.escape="open = false"
               placeholder="{{ $placeholder }}" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" :aria-expanded="open"
               class="{{ $inputClass }} pr-7 font-mono uppercase placeholder:normal-case placeholder:font-sans">
        <span x-show="loading" x-cloak class="absolute right-2 top-1/2 -translate-y-1/2 text-[11px] text-slate-400">…</span>
        <button type="button" x-show="q && !loading" x-cloak x-on:click="clear()" title="Clear"
                class="absolute right-1.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-sm leading-none px-1">×</button>
    </div>
    <p x-show="picked && picked.description" x-cloak class="mt-1 text-xs text-emerald-700">
        <span class="font-mono font-semibold" x-text="picked?.code"></span> <span x-text="picked?.description"></span>
    </p>
    <div x-show="open" x-cloak role="listbox"
         class="absolute z-40 left-0 mt-1 w-full min-w-[22rem] max-w-[90vw] bg-white border border-slate-200 rounded-lg shadow-xl max-h-72 overflow-y-auto">
        <div x-ref="list">
            <template x-for="(r, i) in results" :key="r.id">
                <button type="button" role="option" x-on:mousedown.prevent="choose(r)" x-on:mouseenter="active = i"
                        :class="i === active ? 'bg-blue-50' : ''" class="w-full text-left px-3 py-2 border-b border-slate-50 last:border-0 flex gap-3">
                    <span class="font-mono text-xs font-semibold text-blue-700 w-16 flex-shrink-0 pt-0.5" x-text="r.code"></span>
                    <span class="min-w-0">
                        <span class="block text-sm text-slate-800" x-text="r.description"></span>
                        <span x-show="r.category" class="block text-[11px] text-slate-400" x-text="r.category"></span>
                    </span>
                </button>
            </template>
        </div>
        <p x-show="searched && !results.length" class="px-3 py-3 text-sm text-slate-500">No ICD-10 code matches “<span x-text="q"></span>”.</p>
    </div>
</div>
