{{-- ICD-10 typeahead, used through <x-icd10-picker>. Searches this centre's own code list. --}}
<script>
window.icd10Picker = function (cfg) {
    return {
        q: cfg.code || '', picked: cfg.code ? { code: cfg.code, description: cfg.description || '' } : null,
        results: [], open: false, active: 0, loading: false, searched: false, ctrl: null,
        async search() {
            const q = this.q.trim();
            if (this.picked && q !== this.picked.code) { this.picked = null; }
            if (!this.picked) this.$wire.$set(cfg.model, q, false);
            if (q.length < 1) { this.results = []; this.open = false; this.searched = false; return; }
            if (this.ctrl) this.ctrl.abort();
            this.ctrl = new AbortController(); this.loading = true;
            try {
                const r = await fetch(cfg.url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: this.ctrl.signal, credentials: 'same-origin' });
                this.results = r.ok ? (await r.json()).results : [];
                this.active = 0; this.open = true; this.searched = true;
            } catch (e) { if (e.name !== 'AbortError') { this.results = []; this.open = false; } }
            this.loading = false;
        },
        move(d) { if (!this.open || !this.results.length) return; this.active = (this.active + d + this.results.length) % this.results.length;
                  this.$nextTick(() => this.$refs.list?.children[this.active]?.scrollIntoView({ block: 'nearest' })); },
        enter() { if (this.open && this.results[this.active]) this.choose(this.results[this.active]); },
        choose(r) {
            this.picked = r; this.q = r.code; this.open = false; this.results = [];
            if (cfg.idModel) this.$wire.$set(cfg.idModel, r.id, false);
            const fill = cfg.textModel && (cfg.fill === 'always' || (cfg.fill === 'empty' && !String(this.$wire.$get(cfg.textModel) || '').trim()));
            if (fill) this.$wire.$set(cfg.textModel, r.description, false);
            this.$wire.$set(cfg.model, r.code, true);
        },
        clear() { this.q = ''; this.picked = null; this.results = []; this.open = false;
                  if (cfg.idModel) this.$wire.$set(cfg.idModel, null, false); this.$wire.$set(cfg.model, '', true); },
    };
};
</script>
