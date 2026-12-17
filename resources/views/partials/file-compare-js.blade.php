<script>
/* Side-by-side file comparison with zoom and pan (used by livewire/tenant/documents/file-compare). */
window.fileCompare = function (files, preselect) {
    const MIN = 0.25, MAX = 10;
    const clamp = z => Math.min(MAX, Math.max(MIN, z));
    const blank = key => ({ key, z: 1, x: 0, y: 0, invert: false });
    return {
        files, q: '', group: '', picked: [...preselect], sync: true,
        mode: preselect.length === 2 ? 'view' : 'pick',
        panes: preselect.length === 2 ? preselect.map(blank) : [],
        drag: null,
        get groups() { return [...new Set(this.files.map(f => f.group))]; },
        shown() {
            const q = this.q.trim().toLowerCase();
            return this.files.filter(f => (!this.group || f.group === this.group) && (!q || (f.title + ' ' + f.group + ' ' + (f.date || '')).toLowerCase().includes(q)));
        },
        file(key) { return this.files.find(f => f.key === key); },
        toggle(key) {
            const i = this.picked.indexOf(key);
            if (i >= 0) this.picked.splice(i, 1); else if (this.picked.length < 2) this.picked.push(key);
        },
        startView() { if (this.picked.length === 2) { this.panes = this.picked.map(blank); this.mode = 'view'; } },
        setPane(i, key) { this.panes[i] = blank(key); this.picked[i] = key; },
        swap() { this.panes.reverse(); this.picked.reverse(); },
        targets(i) { return this.sync && this.panes.every(p => this.file(p.key)?.kind === this.file(this.panes[i].key)?.kind) ? this.panes : [this.panes[i]]; },
        zoom(i, f) { this.targets(i).forEach(p => { p.z = clamp(p.z * f); if (p.z === 1) { p.x = 0; p.y = 0; } }); },
        fit(i) { this.targets(i).forEach(p => { p.z = 1; p.x = 0; p.y = 0; }); },
        wheel(i, e) {
            // Zoom toward the cursor so the point under it stays put.
            const box = e.currentTarget.getBoundingClientRect();
            const cx = e.clientX - box.left - box.width / 2, cy = e.clientY - box.top - box.height / 2;
            const f = e.deltaY < 0 ? 1.15 : 1 / 1.15;
            this.targets(i).forEach(p => {
                const nz = clamp(p.z * f), k = nz / p.z;
                p.x = cx - (cx - p.x) * k; p.y = cy - (cy - p.y) * k; p.z = nz;
            });
        },
        down(i, e) {
            if (this.file(this.panes[i].key)?.kind !== 'image' || e.button !== 0) return;
            e.currentTarget.setPointerCapture(e.pointerId);
            this.drag = { i, x: e.clientX, y: e.clientY };
        },
        move(i, e) {
            if (!this.drag || this.drag.i !== i) return;
            const dx = e.clientX - this.drag.x, dy = e.clientY - this.drag.y;
            this.drag.x = e.clientX; this.drag.y = e.clientY;
            this.targets(i).forEach(p => { p.x += dx; p.y += dy; });
        },
        up() { this.drag = null; },
    };
};
</script>
