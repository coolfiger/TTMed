/*
 * Specialty module charts. Data comes from App\Specialties\ChartBuilder.
 * x_type: 'date' (x = epoch ms), 'linear' (numeric x such as gestation), 'audiogram' (Hz vs dB HL, y reversed).
 * Requires Chart.js. Exposes window.SpecialtyCharts.render(canvas, def).
 */
(function () {
    var PALETTE = ['#2563eb', '#dc2626', '#16a34a', '#d97706', '#7c3aed', '#0891b2'];

    function fmtDate(ms) {
        var d = new Date(ms);
        return d.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: '2-digit' });
    }

    // Shaded horizontal bands (e.g. target ranges).
    var bandsPlugin = {
        id: 'spBands',
        beforeDatasetsDraw: function (chart, args, opts) {
            var bands = (opts && opts.bands) || [];
            if (!bands.length) return;
            var ctx = chart.ctx, a = chart.chartArea, y = chart.scales.y;
            ctx.save();
            bands.forEach(function (b) {
                var top = y.getPixelForValue(b.to), bottom = y.getPixelForValue(b.from);
                var y1 = Math.max(Math.min(top, bottom), a.top), y2 = Math.min(Math.max(top, bottom), a.bottom);
                if (y2 <= y1) return;
                ctx.fillStyle = b.color || 'rgba(34,197,94,0.08)';
                ctx.fillRect(a.left, y1, a.right - a.left, y2 - y1);
                if (b.label) {
                    ctx.fillStyle = '#64748b'; ctx.font = '10px sans-serif'; ctx.textAlign = 'right';
                    ctx.fillText(b.label, a.right - 4, y1 + 11);
                }
            });
            ctx.restore();
        }
    };

    function referenceDatasets(def) {
        if (!def.reference) return [];
        if (def.reference.type === 'sfh') {
            var lo = [], hi = [], mid = [];
            for (var w = 20; w <= 36; w++) { lo.push({ x: w, y: w - 2 }); hi.push({ x: w, y: w + 2 }); mid.push({ x: w, y: w }); }
            return [
                { label: '+2 cm', data: hi, borderColor: '#f59e0b', borderDash: [4, 3], borderWidth: 1, pointRadius: 0, fill: '+2', backgroundColor: 'rgba(34,197,94,0.08)', isRef: true },
                { label: 'SFH = weeks', data: mid, borderColor: '#16a34a', borderWidth: 1.25, pointRadius: 0, fill: false, isRef: true },
                { label: '−2 cm', data: lo, borderColor: '#f59e0b', borderDash: [4, 3], borderWidth: 1, pointRadius: 0, fill: false, isRef: true }
            ];
        }
        if (def.reference.type === 'line') {
            return [{ label: def.reference.label, data: def.reference.points, borderColor: '#16a34a', borderDash: [4, 3], borderWidth: 1, pointRadius: 0, fill: false, isRef: true }];
        }
        return [];
    }

    function render(canvas, def) {
        if (!canvas || typeof Chart === 'undefined') return null;
        var existing = Chart.getChart(canvas);
        if (existing) existing.destroy();

        var audiogram = def.x_type === 'audiogram';
        var datasets = referenceDatasets(def);
        def.series.forEach(function (s, i) {
            var color = audiogram ? (s.ear === 'r' ? '#dc2626' : '#2563eb') : PALETTE[i % PALETTE.length];
            datasets.push({
                label: s.label, data: s.points, borderColor: color, backgroundColor: color,
                borderWidth: audiogram && !s.latest ? 1 : 2, borderDash: audiogram && !s.latest ? [4, 3] : [],
                pointRadius: audiogram ? 5 : 4, pointHoverRadius: 6, tension: 0, fill: false,
                pointStyle: audiogram ? (s.ear === 'r' ? 'circle' : 'crossRot') : 'circle'
            });
        });

        var xScale;
        if (audiogram) {
            xScale = {
                type: 'logarithmic', min: 200, max: 9000,
                title: { display: true, text: 'Frequency (Hz)', font: { size: 11 } },
                afterBuildTicks: function (axis) { axis.ticks = [250, 500, 1000, 2000, 4000, 8000].map(function (v) { return { value: v }; }); },
                ticks: { callback: function (v) { return v >= 1000 ? (v / 1000) + 'k' : v; }, font: { size: 10 } }
            };
        } else if (def.x_type === 'linear') {
            xScale = { type: 'linear', min: def.x_min !== null ? def.x_min : undefined, max: def.x_max !== null ? def.x_max : undefined,
                title: { display: !!def.x_label, text: def.x_label, font: { size: 11 } }, ticks: { font: { size: 10 } } };
        } else {
            var xs = [];
            def.series.forEach(function (s) { s.points.forEach(function (p) { xs.push(p.x); }); });
            var min = Math.min.apply(null, xs), max = Math.max.apply(null, xs);
            var pad = Math.max((max - min) * 0.05, 86400000 * 3);
            xScale = { type: 'linear', min: min - pad, max: max + pad,
                ticks: { callback: function (v) { return fmtDate(v); }, maxRotation: 0, autoSkip: true, maxTicksLimit: 6, font: { size: 10 } } };
        }

        var yScale = {
            reverse: !!def.reverse_y || audiogram,
            min: audiogram ? -10 : (def.y_min !== null ? def.y_min : undefined),
            max: audiogram ? 120 : (def.y_max !== null ? def.y_max : undefined),
            title: { display: true, text: audiogram ? 'Hearing level (dB HL)' : (def.unit || ''), font: { size: 11 } },
            ticks: { font: { size: 10 }, stepSize: audiogram ? 10 : undefined }
        };

        return new Chart(canvas, {
            type: 'line',
            data: { datasets: datasets },
            plugins: [bandsPlugin],
            options: {
                responsive: true, maintainAspectRatio: false, parsing: false, animation: false,
                interaction: { mode: 'nearest', intersect: true },
                scales: { x: xScale, y: yScale },
                plugins: {
                    spBands: { bands: audiogram ? [
                        { from: -10, to: 20, label: 'Normal', color: 'rgba(34,197,94,0.07)' },
                        { from: 20, to: 35, label: 'Mild', color: 'rgba(250,204,21,0.07)' },
                        { from: 35, to: 50, label: 'Moderate', color: 'rgba(249,115,22,0.07)' },
                        { from: 50, to: 65, label: 'Mod. severe', color: 'rgba(249,115,22,0.1)' },
                        { from: 65, to: 80, label: 'Severe', color: 'rgba(239,68,68,0.07)' },
                        { from: 80, to: 95, label: 'Profound', color: 'rgba(239,68,68,0.1)' },
                        { from: 95, to: 120, label: 'Complete', color: 'rgba(127,29,29,0.08)' }
                    ] : (def.bands || []) },
                    title: { display: true, text: def.title, font: { size: 12 } },
                    legend: { labels: { font: { size: 10 }, boxWidth: 12, filter: function (item, data) { return !data.datasets[item.datasetIndex].isRef || item.text === 'SFH = weeks'; } } },
                    tooltip: {
                        filter: function (item) { return !item.dataset.isRef; },
                        callbacks: {
                            title: function (items) {
                                var r = items[0].raw;
                                if (audiogram) return r.x + ' Hz';
                                return def.x_type === 'linear' ? (def.x_label || 'x') + ': ' + r.x + (r.date ? ' (' + r.date + ')' : '') : r.date;
                            },
                            label: function (ctx) { return ctx.dataset.label + ': ' + ctx.raw.y + (def.unit && !audiogram ? ' ' + def.unit : audiogram ? ' dB' : ''); }
                        }
                    }
                }
            }
        });
    }

    window.SpecialtyCharts = { render: render };
})();
