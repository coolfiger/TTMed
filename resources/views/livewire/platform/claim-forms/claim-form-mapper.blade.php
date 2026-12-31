@php $readOnly = !$rev->isDraft(); @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('platform.claim-forms.show', $rev->claim_form_id) }}" class="text-sm text-slate-500 hover:text-slate-800">← {{ $rev->form->insurer }}: {{ $rev->form->title }}</a>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Boxes for version {{ $rev->revision_label }}</h1>
            <p class="text-sm text-slate-500 mt-1">@if($readOnly)This version is {{ strtolower(\App\Models\Platform\ClaimFormRevision::STATUS_LABELS[$rev->status]) }}, so it can't be changed. Use "Copy as draft" on the form's page to make changes. @else Choose what a box holds, then drag on the form where it goes. Drag a box to move it, or its corner to resize it. Arrow keys nudge the selected box. @endif</p>
        </div>
        <a href="{{ route('platform.claim-forms.test', $rev->id) }}" target="_blank" class="rounded-md bg-white px-3 py-2 text-sm ring-1 ring-slate-300 hover:bg-slate-50" x-data x-on:click="if (window.__mapperDirty && !confirm('You have unsaved changes. The test print uses the saved boxes. Open it anyway?')) $event.preventDefault()">Test print with sample details</a>
    </div>
    @if(session('warning'))<div class="rounded-md bg-amber-50 px-4 py-2.5 text-sm text-amber-900 ring-1 ring-amber-200" data-warning>{{ session('warning') }}</div>@endif

    <div wire:ignore x-data="claimMapper(@js(['fields' => $rev->fields ?? [], 'pages' => $rev->pages, 'catalogue' => $catalogue, 'readOnly' => $readOnly,
            'pdf' => route('platform.claim-forms.file', [$rev->id, 'fill']), 'module' => \Illuminate\Support\Facades\Vite::asset('resources/js/claim-forms.js'),
            'filename' => \Illuminate\Support\Str::slug($rev->form->insurer . ' ' . $rev->form->title . ' ' . $rev->revision_label) . '.json']))"
         class="flex gap-5 items-start" x-on:keydown.window="key($event)" data-mapper>
        {{-- Tools and properties --}}
        <aside class="w-80 shrink-0 sticky top-4 space-y-3 max-h-[calc(100vh-2rem)] overflow-y-auto">
            <div class="bg-white rounded-lg ring-1 ring-slate-200 p-4 space-y-2" x-show="!readOnly">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Add a box</p>
                <select x-model="add.type" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm" data-add-type>
                    <template x-for="(l, k) in cat.types" :key="k"><option :value="k" x-text="l"></option></template>
                </select>
                <template x-if="add.type === 'text' || add.type === 'check'">
                    <select x-model="add.key" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm" data-add-key>
                        <option value="" x-show="add.type === 'check'">Staff tick it when printing</option>
                        <template x-for="g in groups()" :key="g"><optgroup :label="g">
                            <template x-for="(d, k) in keysIn(g)" :key="k"><option :value="k" x-text="d.label"></option></template></optgroup></template>
                    </select>
                </template>
                <template x-if="add.type === 'list'">
                    <select x-model="add.key" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                        <template x-for="(d, k) in cat.lists" :key="k"><option :value="k" x-text="d.label"></option></template>
                    </select>
                </template>
                <button type="button" x-on:click="drawing = !drawing" class="w-full rounded-md px-3 py-1.5 text-sm font-semibold" :class="drawing ? 'bg-blue-600 text-white' : 'bg-slate-900 text-white'" data-draw>
                    <span x-text="drawing ? 'Now drag on the form… (Esc to stop)' : 'Draw it on the form'"></span></button>
            </div>

            <div class="bg-white rounded-lg ring-1 ring-slate-200 p-4 space-y-2 text-sm" x-show="sel" data-props>
                <template x-if="sel">
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Selected box · page <span x-text="sel.page + 1"></span></p>
                        <label class="block text-xs text-slate-600">Holds
                            <select x-model="sel.type" x-on:change="retype()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm">
                                <template x-for="(l, k) in cat.types" :key="k"><option :value="k" x-text="l" :selected="k === sel.type"></option></template></select></label>
                        <template x-if="sel.type === 'text' || sel.type === 'check'">
                            <label class="block text-xs text-slate-600"><span x-text="sel.type === 'check' ? 'Tick automatically when' : 'Value'"></span>
                                <select x-model="sel.key" x-on:change="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm" data-prop-key>
                                    <option value="" x-show="sel.type === 'check'" :selected="!sel.key">Never: staff tick it</option>
                                    <template x-for="g in groups()" :key="g"><optgroup :label="g">
                                        <template x-for="(d, k) in keysIn(g)" :key="k"><option :value="k" x-text="d.label" :selected="k === sel.key"></option></template></optgroup></template>
                                </select></label>
                        </template>
                        <template x-if="sel.type === 'list'">
                            <label class="block text-xs text-slate-600">Value
                                <select x-model="sel.key" x-on:change="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm">
                                    <template x-for="(d, k) in cat.lists" :key="k"><option :value="k" x-text="d.label" :selected="k === sel.key"></option></template></select></label>
                        </template>
                        <template x-if="sel.type === 'check' && sel.key">
                            <label class="block text-xs text-slate-600">…equals <input x-model="sel.equals" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm" placeholder="e.g. F"></label>
                        </template>
                        <template x-if="sel.type === 'manual' || sel.type === 'check'">
                            <label class="block text-xs text-slate-600">Question staff see <input x-model="sel.label" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm" placeholder="e.g. Date of first symptoms" data-prop-label></label>
                        </template>
                        <template x-if="sel.type === 'static'">
                            <label class="block text-xs text-slate-600">Text <input x-model="sel.text" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm"></label>
                        </template>
                        <template x-if="sel.type === 'list'">
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-xs text-slate-600">Rows on the form <input type="number" min="1" max="40" x-model.number="sel.rows" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm"></label>
                                <label class="text-xs text-slate-600">Row spacing <input type="number" step="0.001" min="0.004" max="0.2" x-model.number="sel.gap" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm"></label>
                            </div>
                        </template>
                        <div class="grid grid-cols-2 gap-2" x-show="sel.type !== 'check'">
                            <label class="text-xs text-slate-600">Text size <input type="number" min="5" max="20" step="0.5" x-model.number="sel.size" x-on:input="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 px-2 py-1 text-sm"></label>
                            <label class="text-xs text-slate-600">Line up <select x-model="sel.align" x-on:change="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm"><option value="L">Left</option><option value="C">Centre</option><option value="R">Right</option></select></label>
                        </div>
                        <template x-if="kind(sel) === 'date'">
                            <label class="block text-xs text-slate-600">Date written as
                                <select x-model="sel.date" x-on:change="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm">
                                    <template x-for="(ex, f) in cat.dates" :key="f"><option :value="f" x-text="ex" :selected="f === (sel.date || 'd/m/Y')"></option></template></select></label>
                        </template>
                        <template x-if="kind(sel) === 'money'">
                            <label class="block text-xs text-slate-600">Amount written as
                                <select x-model="sel.money" x-on:change="touch()" :disabled="readOnly" class="mt-0.5 w-full rounded-md border border-slate-300 bg-white px-2 py-1 text-sm"><option value="">150.00</option><option value="dollar">$150.00</option></select></label>
                        </template>
                        <div class="flex flex-wrap gap-3 text-xs text-slate-600" x-show="sel.type !== 'check'">
                            <label class="flex items-center gap-1"><input type="checkbox" :checked="sel.case === 'upper'" x-on:change="sel.case = $event.target.checked ? 'upper' : null; touch()" :disabled="readOnly" class="rounded border-slate-300"> CAPITALS</label>
                            <label class="flex items-center gap-1" x-show="sel.type !== 'list'"><input type="checkbox" :checked="!!sel.multiline" x-on:change="sel.multiline = $event.target.checked || null; touch()" :disabled="readOnly" class="rounded border-slate-300"> Wrap onto more lines</label>
                        </div>
                        <div class="flex gap-3 pt-1 text-xs" x-show="!readOnly">
                            <button type="button" x-on:click="duplicate()" class="text-blue-600 hover:underline">Duplicate</button>
                            <button type="button" x-on:click="remove()" class="text-red-600 hover:underline" data-remove>Delete box</button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="bg-white rounded-lg ring-1 ring-slate-200 p-4 text-sm">
                <div class="flex items-center justify-between"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Boxes (<span x-text="fields.length"></span>)</p>
                    <button type="button" x-show="!readOnly" x-on:click="save()" :disabled="saving" class="rounded-md px-3 py-1 text-xs font-semibold" :class="dirty ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500'" data-save>
                        <span x-text="saving ? 'Saving…' : (dirty ? 'Save' : 'Saved')"></span></button></div>
                <p class="mt-1 text-xs text-red-600" x-show="err" x-text="err"></p>
                <p class="mt-1 text-xs text-slate-400" x-show="savedAt" x-text="'Saved at ' + savedAt"></p>
                <div class="mt-2 flex flex-wrap gap-3 text-xs">
                    <button type="button" x-on:click="exportLayout()" class="text-blue-600 hover:underline" data-export>Download boxes</button>
                    <label x-show="!readOnly" class="cursor-pointer text-blue-600 hover:underline">Load boxes from a file<input type="file" accept="application/json,.json" class="hidden" x-on:change="importLayout($event)" data-import></label>
                </div>
                <ul class="mt-2 space-y-0.5 max-h-72 overflow-y-auto">
                    <template x-for="f in fields" :key="f.id">
                        <li><button type="button" x-on:click="select(f.id, true)" class="w-full text-left rounded px-1.5 py-0.5 text-xs hover:bg-slate-100" :class="sel && sel.id === f.id ? 'bg-blue-50 text-blue-800' : 'text-slate-700'">
                            <span class="text-slate-400" x-text="'p' + (f.page + 1)"></span> <span x-text="name(f)"></span></button></li>
                    </template>
                </ul>
            </div>
        </aside>

        {{-- The form's pages --}}
        <div class="flex-1 min-w-0 space-y-6" x-ref="pagesBox">
            <p class="text-sm text-slate-500" x-show="loading">Loading the form…</p>
            <p class="text-sm text-red-600" x-show="loadErr" x-text="loadErr"></p>
            <template x-for="(pg, i) in pages" :key="i">
                <div class="relative bg-white shadow ring-1 ring-slate-200 select-none" :style="'width:' + width + 'px;height:' + (width * pg.h / pg.w) + 'px'"
                     x-on:pointerdown="startDraw($event, i)" :class="drawing ? 'cursor-crosshair' : ''" :data-page="i">
                    <canvas class="absolute inset-0 pointer-events-none"></canvas>
                    <template x-for="f in fields.filter(x => x.page === i)" :key="f.id">
                        <div class="absolute" :style="boxStyle(f)" x-on:pointerdown.stop="startMove($event, f)" :data-box="f.id">
                            <div class="absolute inset-0 border" :class="boxClass(f)"></div>
                            <template x-if="f.type === 'list'">
                                <template x-for="n in Math.max(0, (f.rows || 1) - 1)" :key="n">
                                    <div class="absolute left-0 right-0 border border-dashed border-violet-300" :style="'top:' + (n * f.gap * pageH(i)) + 'px;height:100%'"></div>
                                </template>
                            </template>
                            <span class="absolute inset-0 overflow-hidden whitespace-nowrap px-0.5 leading-none flex items-center text-[#0a1450]"
                                  :style="'font-size:' + (f.size || 9) * (width / pages[i].w) + 'px;justify-content:' + ({L:'flex-start',C:'center',R:'flex-end'}[f.align || 'L'])" x-text="preview(f)"></span>
                            <div x-show="!readOnly && sel && sel.id === f.id" class="absolute -right-1.5 -bottom-1.5 h-3 w-3 cursor-se-resize rounded-sm bg-blue-600" x-on:pointerdown.stop="startResize($event, f)"></div>
                        </div>
                    </template>
                    <div x-show="draft && draft.page === i" class="absolute border-2 border-blue-500 bg-blue-500/10 pointer-events-none" :style="draft ? boxStyle(draft) : ''"></div>
                </div>
            </template>
        </div>
    </div>
<script>
window.claimMapper = (cfg) => ({
    fields: cfg.fields.map(f => ({ ...f })), pages: cfg.pages, cat: cfg.catalogue, readOnly: cfg.readOnly,
    width: 820, selId: null, drawing: false, draft: null, dirty: false, saving: false, savedAt: '', err: '', loading: true, loadErr: '',
    add: { type: 'text', key: 'patient.surname' }, action: null,
    get sel() { return this.fields.find(f => f.id === this.selId) || null; },
    async init() {
        this.width = Math.min(900, Math.max(560, this.$refs.pagesBox.clientWidth - 8));
        window.addEventListener('beforeunload', e => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
        window.addEventListener('pointermove', e => this.move(e));
        window.addEventListener('pointerup', e => this.end(e));
        this.$watch('add.type', t => { this.add.key = t === 'list' ? 'services.description' : (t === 'text' ? 'patient.surname' : ''); });
        try {
            await import(cfg.module); const mod = window.TTMedClaimForms;
            const doc = await mod.loadPdf(cfg.pdf);
            await this.$nextTick();
            for (let i = 0; i < this.pages.length; i++) {
                const c = this.$root.querySelector('[data-page="' + i + '"] canvas');
                await mod.renderPage(doc, i + 1, c, this.width);
            }
        } catch (e) { this.loadErr = 'The form could not be shown: ' + e.message; }
        this.loading = false;
    },
    groups() { return [...new Set(Object.values(this.cat.keys).map(k => k.group))]; },
    keysIn(g) { return Object.fromEntries(Object.entries(this.cat.keys).filter(([, d]) => d.group === g)); },
    kind(f) { return f.type === 'list' ? (this.cat.lists[f.key] || {}).kind : (f.type === 'text' ? (this.cat.keys[f.key] || {}).kind : 'text'); },
    pageH(i) { return this.width * this.pages[i].h / this.pages[i].w; },
    name(f) {
        if (f.type === 'text') return (this.cat.keys[f.key] || {}).label || f.key;
        if (f.type === 'list') return ((this.cat.lists[f.key] || {}).label || f.key) + ' (list)';
        if (f.type === 'check') return 'Tick: ' + (f.label || (f.key ? (this.cat.keys[f.key] || {}).label + ' = ' + (f.equals || '?') : 'staff decide'));
        if (f.type === 'manual') return 'Ask: ' + (f.label || 'filled in when printing');
        return '"' + (f.text || '') + '"';
    },
    preview(f) {
        if (f.type === 'check') return 'X';
        if (f.type === 'manual') return f.label || '…';
        if (f.type === 'static') return f.text || '';
        let s = f.type === 'list' ? ((this.cat.lists[f.key] || {}).sample || [''])[0] : (this.cat.keys[f.key] || {}).sample || '';
        if (this.kind(f) === 'money') s = (f.money === 'dollar' ? '$' : '') + (Number(s) / 100).toFixed(2);
        if (this.kind(f) === 'date') s = (this.cat.dates[f.date || 'd/m/Y'] || s);
        return f.case === 'upper' ? String(s).toUpperCase() : s;
    },
    boxStyle(f) { return `left:${f.x * 100}%;top:${f.y * 100}%;width:${f.w * 100}%;height:${f.h * 100}%`; },
    boxClass(f) {
        const c = { text: 'border-blue-500 bg-blue-500/10', list: 'border-violet-500 bg-violet-500/10', check: 'border-emerald-600 bg-emerald-500/10', manual: 'border-amber-500 bg-amber-400/15', static: 'border-slate-500 bg-slate-400/10' }[f.type];
        return c + (this.sel && this.sel.id === f.id ? ' ring-2 ring-blue-600' : '');
    },
    touch() { this.dirty = true; window.__mapperDirty = true; },
    select(id, scroll) {
        this.selId = id;
        if (scroll) this.$nextTick(() => this.$root.querySelector('[data-box="' + id + '"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    },
    rel(e, i) {
        const r = this.$root.querySelector('[data-page="' + i + '"]').getBoundingClientRect();
        return { x: Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)), y: Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)) };
    },
    startDraw(e, i) {
        if (this.readOnly) return;
        if (!this.drawing) { this.selId = null; return; }
        const p = this.rel(e, i);
        this.action = { kind: 'draw', page: i, x0: p.x, y0: p.y };
        this.draft = { page: i, x: p.x, y: p.y, w: 0, h: 0 };
    },
    startMove(e, f) {
        this.select(f.id);
        if (this.readOnly || this.drawing) return;
        const p = this.rel(e, f.page);
        this.action = { kind: 'move', id: f.id, dx: p.x - f.x, dy: p.y - f.y };
    },
    startResize(e, f) { if (!this.readOnly) this.action = { kind: 'resize', id: f.id }; },
    move(e) {
        const a = this.action; if (!a) return;
        if (a.kind === 'draw') {
            const p = this.rel(e, a.page);
            this.draft = { page: a.page, x: Math.min(a.x0, p.x), y: Math.min(a.y0, p.y), w: Math.abs(p.x - a.x0), h: Math.abs(p.y - a.y0) };
            return;
        }
        const f = this.fields.find(x => x.id === a.id); if (!f) return;
        const p = this.rel(e, f.page);
        if (a.kind === 'move') { f.x = Math.min(1 - f.w, Math.max(0, p.x - a.dx)); f.y = Math.min(1 - f.h, Math.max(0, p.y - a.dy)); }
        else { f.w = Math.max(0.005, p.x - f.x); f.h = Math.max(0.004, p.y - f.y); }
        this.touch();
    },
    end() {
        const a = this.action; this.action = null;
        if (!a || a.kind !== 'draw') return;
        let d = this.draft; this.draft = null;
        const check = this.add.type === 'check';
        if (d.w < 0.006 || d.h < 0.004) d = { ...d, w: check ? 0.016 : 0.2, h: check ? 0.012 : 0.017 };
        const f = { id: Math.random().toString(36).slice(2, 10), page: d.page, type: this.add.type, x: d.x, y: d.y, w: d.w, h: d.h, size: 9, align: 'L' };
        if (['text', 'list', 'check'].includes(f.type)) f.key = this.add.key || (f.type === 'check' ? '' : null);
        if (f.type === 'list') { f.rows = 5; f.gap = Math.max(0.01, d.h * 1.1); }
        if (f.type === 'check') { f.label = ''; f.equals = ''; }
        if (f.type === 'manual') f.label = '';
        if (f.type === 'static') f.text = '';
        this.fields.push(f); this.select(f.id); this.drawing = false; this.touch();
    },
    retype() {
        const f = this.sel; if (!f) return;
        if (f.type === 'list' && !this.cat.lists[f.key]) { f.key = 'services.description'; f.rows = f.rows || 5; f.gap = f.gap || 0.02; }
        if (f.type === 'text' && !this.cat.keys[f.key]) f.key = 'patient.surname';
        this.touch();
    },
    duplicate() {
        const f = this.sel; if (!f) return;
        const c = { ...f, id: Math.random().toString(36).slice(2, 10), y: Math.min(1 - f.h, f.y + f.h + 0.005) };
        this.fields.push(c); this.select(c.id); this.touch();
    },
    remove() { this.fields = this.fields.filter(f => f.id !== this.selId); this.selId = null; this.touch(); },
    key(e) {
        if (e.key === 'Escape') { this.drawing = false; this.draft = null; this.action = null; return; }
        const f = this.sel; if (!f || this.readOnly || ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
        const step = (e.shiftKey ? 5 : 1) / this.width;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
        if (moves) { e.preventDefault(); f.x = Math.max(0, f.x + moves[0]); f.y = Math.max(0, f.y + moves[1] * this.pages[f.page].w / this.pages[f.page].h); this.touch(); }
        if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); this.remove(); }
        if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); this.save(); }
    },
    exportLayout() {
        const blob = new Blob([JSON.stringify({ format: 'ttmed-claim-form-layout', version: 1, pages: this.pages, fields: this.fields }, null, 1)], { type: 'application/json' });
        const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = cfg.filename; a.click(); URL.revokeObjectURL(a.href);
    },
    async importLayout(e) {
        const file = e.target.files[0]; e.target.value = ''; if (!file) return;
        let d; try { d = JSON.parse(await file.text()); } catch (x) { this.err = "That file isn't a layout."; return; }
        if (d.format !== 'ttmed-claim-form-layout' || !Array.isArray(d.fields)) { this.err = "That file isn't a TTMed claim form layout."; return; }
        const pagesDiffer = (d.pages || []).length !== this.pages.length || (d.pages || []).some((p, i) => Math.abs(p.w - this.pages[i].w) > 2 || Math.abs(p.h - this.pages[i].h) > 2);
        if (!confirm('Replace the ' + this.fields.length + ' boxes here with the ' + d.fields.length + ' in the file?' + (pagesDiffer ? "\n\nThe file was made for a different page size, so check every box afterwards." : ''))) return;
        this.fields = d.fields.filter(f => f.page < this.pages.length); this.selId = null; this.touch(); this.err = '';
    },
    async save() {
        this.saving = true; this.err = '';
        const r = await this.$wire.save(JSON.parse(JSON.stringify(this.fields)));
        this.saving = false;
        if (r.error) { this.err = r.error; return; }
        this.fields = r.fields; this.dirty = false; window.__mapperDirty = false; this.savedAt = r.saved_at;
        if (this.selId && !this.fields.find(f => f.id === this.selId)) this.selId = null;
    },
});
</script>
</div>
