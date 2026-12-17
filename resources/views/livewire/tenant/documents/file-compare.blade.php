<div>
@if($open)
<div class="fixed inset-0 z-[60] flex flex-col bg-slate-950 text-slate-100" data-file-compare
     x-data="fileCompare(@js($files), @js($chosen))" x-on:keydown.escape.window="if (!$event.defaultPrevented) $wire.close()">

    {{-- Top bar --}}
    <div class="flex items-center gap-3 px-4 py-2.5 bg-slate-900 border-b border-slate-800 flex-shrink-0">
        <p class="text-sm font-semibold">Compare files</p>
        <template x-if="mode === 'view'">
            <div class="flex items-center gap-3">
                <button type="button" @click="mode = 'pick'" class="text-xs text-sky-300 hover:text-sky-200">← Choose different files</button>
                <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer" title="Zoom and move both sides together">
                    <input type="checkbox" x-model="sync" class="rounded border-slate-600 bg-slate-800 text-sky-500"> Link zoom
                </label>
                <button type="button" @click="swap()" class="text-xs text-slate-300 hover:text-white">⇄ Swap sides</button>
            </div>
        </template>
        <div class="flex-1"></div>
        <p class="hidden md:block text-[11px] text-slate-500" x-show="mode === 'view'">Scroll to zoom · drag to move · double-click to fit</p>
        <button type="button" wire:click="close" class="px-3 py-1 rounded text-sm text-slate-300 hover:text-white hover:bg-slate-800">Close ✕</button>
    </div>

    {{-- Step 1: choose two files --}}
    <div x-show="mode === 'pick'" class="flex-1 overflow-y-auto">
        <div class="max-w-3xl mx-auto p-5 space-y-4">
            <div>
                <p class="text-base font-semibold">Pick two files from this patient's record</p>
                <p class="text-xs text-slate-400">Any visit, any date. For example last month's chest X-ray and this week's.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <input type="search" x-model="q" placeholder="Filter by name…" class="flex-1 min-w-[180px] rounded-lg bg-slate-800 border border-slate-700 text-slate-100 px-3 py-2 text-sm placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500">
                <template x-for="t in groups" :key="t">
                    <button type="button" @click="group = group === t ? '' : t" class="px-3 py-1.5 rounded-full text-xs border"
                            :class="group === t ? 'bg-sky-600 border-sky-500 text-white' : 'border-slate-700 text-slate-300 hover:bg-slate-800'" x-text="t"></button>
                </template>
            </div>
            <template x-if="files.length === 0">
                <p class="rounded-lg border border-slate-800 p-6 text-center text-sm text-slate-400">No viewable files on this patient's record yet.</p>
            </template>
            <div class="rounded-xl border border-slate-800 divide-y divide-slate-800 overflow-hidden">
                <template x-for="f in shown()" :key="f.key">
                    <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-slate-900" :class="picked.includes(f.key) ? 'bg-sky-950/60' : ''" :data-file="f.key">
                        <input type="checkbox" :checked="picked.includes(f.key)" @change="toggle(f.key)" :disabled="!picked.includes(f.key) && picked.length >= 2"
                               class="rounded border-slate-600 bg-slate-800 text-sky-500 disabled:opacity-30">
                        <span class="w-9 h-9 rounded bg-slate-800 flex items-center justify-center text-[10px] font-bold uppercase text-slate-400" x-text="f.kind === 'image' ? 'IMG' : 'PDF'"></span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm truncate" x-text="f.title"></span>
                            <span class="block text-[11px] text-slate-400" x-text="f.group"></span>
                        </span>
                        <span class="text-xs text-slate-400 flex-shrink-0" x-text="f.date"></span>
                        <span class="w-5 text-center text-xs font-bold text-sky-400" x-text="picked.indexOf(f.key) >= 0 ? (picked.indexOf(f.key) === 0 ? 'L' : 'R') : ''"></span>
                    </label>
                </template>
            </div>
            <div class="flex items-center justify-between sticky bottom-0 bg-slate-950 py-3">
                <p class="text-xs text-slate-400" x-text="picked.length === 2 ? 'Ready. Left and right are marked L and R.' : `Select ${2 - picked.length} more`"></p>
                <button type="button" @click="startView()" :disabled="picked.length !== 2" data-compare-go
                        class="px-5 py-2 rounded-lg bg-sky-600 text-white text-sm font-semibold hover:bg-sky-500 disabled:opacity-40">Compare side by side</button>
            </div>
        </div>
    </div>

    {{-- Step 2: side by side --}}
    <div x-show="mode === 'view'" class="flex-1 flex flex-col md:flex-row gap-px bg-slate-800 min-h-0">
        <template x-for="(pane, i) in panes" :key="i">
            <div class="flex-1 flex flex-col min-w-0 min-h-0 bg-slate-950" :data-pane="i">
                <div class="flex items-center gap-2 px-3 py-1.5 bg-slate-900 border-b border-slate-800 flex-shrink-0">
                    <span class="text-[11px] font-bold text-sky-400" x-text="i === 0 ? 'L' : 'R'"></span>
                    <select class="flex-1 min-w-0 rounded bg-slate-800 border border-slate-700 text-xs text-slate-100 px-2 py-1" :value="pane.key" @change="setPane(i, $event.target.value)">
                        <template x-for="f in files" :key="f.key"><option :value="f.key" :selected="f.key === pane.key" x-text="`${f.date || ''} · ${f.title}`"></option></template>
                    </select>
                    <button type="button" @click="zoom(i, 1/1.25)" class="w-7 h-7 rounded bg-slate-800 hover:bg-slate-700 text-sm" title="Zoom out">−</button>
                    <span class="w-12 text-center text-xs tabular-nums" x-text="Math.round(pane.z * 100) + '%'" data-zoom></span>
                    <button type="button" @click="zoom(i, 1.25)" class="w-7 h-7 rounded bg-slate-800 hover:bg-slate-700 text-sm" title="Zoom in" data-zoom-in>+</button>
                    <button type="button" @click="fit(i)" class="px-2 h-7 rounded bg-slate-800 hover:bg-slate-700 text-xs" title="Fit">Fit</button>
                    <button type="button" x-show="file(pane.key)?.kind === 'image'" @click="pane.invert = !pane.invert" :class="pane.invert ? 'bg-sky-700' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 h-7 rounded text-xs" title="Invert (negative)">Invert</button>
                </div>
                <div class="relative flex-1 min-h-0 overflow-hidden select-none" :class="file(pane.key)?.kind === 'image' ? 'cursor-grab active:cursor-grabbing' : ''"
                     @wheel.prevent="file(pane.key)?.kind === 'image' ? wheel(i, $event) : null"
                     @pointerdown="down(i, $event)" @pointermove="move(i, $event)" @pointerup="up(i, $event)" @pointercancel="up(i, $event)"
                     @dblclick="fit(i)">
                    <template x-if="file(pane.key)?.kind === 'image'">
                        <div class="absolute inset-0 flex items-center justify-center">
                            <img :src="file(pane.key).url" draggable="false" class="max-w-full max-h-full object-contain will-change-transform"
                                 :style="`transform: translate(${pane.x}px, ${pane.y}px) scale(${pane.z}); filter: ${pane.invert ? 'invert(1)' : 'none'}`" alt="">
                        </div>
                    </template>
                    <template x-if="file(pane.key) && file(pane.key).kind !== 'image'">
                        {{-- PDFs: enlarging the frame makes the viewer render the page bigger; the box scrolls. --}}
                        <div class="absolute inset-0 overflow-auto bg-slate-700">
                            <iframe :src="file(pane.key).url + '#toolbar=0&view=FitH'" class="block border-0 bg-white"
                                    :style="`width: ${pane.z * 100}%; height: ${pane.z * 100}%`"></iframe>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>
</div>
@endif
</div>
