/*
 * Pediatric growth charts — CDC standard.
 *   0–24 months : WHO Child Growth Standards 2006 (CDC recommends WHO under 2 years)
 *   24+ months  : CDC 2000 growth charts (to 20 years; head circumference to 36 months)
 * Reference data: window.GROWTH_REFERENCE_DATA (public/js/growth-reference-data.js, generated).
 * Requires Chart.js. Exposes window.GrowthRef.
 */
(function () {
    var COL = { L: 1, M: 2, S: 3, P5: 4, P10: 5, P25: 6, P50: 7, P75: 8, P90: 9, P95: 10 };
    var BANDS = [
        { key: 'P95', label: '95th' }, { key: 'P90', label: '90th' }, { key: 'P75', label: '75th' },
        { key: 'P50', label: '50th' }, { key: 'P25', label: '25th' }, { key: 'P10', label: '10th' },
        { key: 'P5', label: '5th' }
    ];
    var META = {
        weight: { label: 'Weight-for-age', unit: 'kg', axis: 'Weight (kg)', maxAge: 240 },
        height: { label: 'Length/Stature-for-age', unit: 'cm', axis: 'Length / Height (cm)', maxAge: 240 },
        head:   { label: 'Head circumference-for-age', unit: 'cm', axis: 'Head circumference (cm)', maxAge: 36 },
        bmi:    { label: 'BMI-for-age', unit: 'kg/m²', axis: 'BMI (kg/m²)', maxAge: 240, minAge: 24 }
    };

    function curve(type, sex) {
        var d = window.GROWTH_REFERENCE_DATA && window.GROWTH_REFERENCE_DATA[type];
        if (!d || !d[sex]) return [];
        return d[sex].who.concat(d[sex].cdc);
    }

    // Standard normal CDF (Abramowitz & Stegun 7.1.26).
    function normCdf(z) {
        var t = 1 / (1 + 0.3275911 * Math.abs(z) / Math.SQRT2);
        var y = 1 - (((((1.061405429 * t - 1.453152027) * t) + 1.421413741) * t - 0.284496736) * t + 0.254829592) * t * Math.exp(-z * z / 2);
        return z >= 0 ? (1 + y) / 2 : (1 - y) / 2;
    }

    function lmsAt(rows, age) {
        if (!rows.length || age < rows[0][0] || age > rows[rows.length - 1][0]) return null;
        for (var i = 0; i < rows.length - 1; i++) {
            var a = rows[i], b = rows[i + 1];
            if (age >= a[0] && age <= b[0]) {
                var f = b[0] === a[0] ? 0 : (age - a[0]) / (b[0] - a[0]);
                return [a[COL.L] + f * (b[COL.L] - a[COL.L]), a[COL.M] + f * (b[COL.M] - a[COL.M]), a[COL.S] + f * (b[COL.S] - a[COL.S])];
            }
        }
        var last = rows[rows.length - 1];
        return [last[COL.L], last[COL.M], last[COL.S]];
    }

    function assess(type, sex, age, value) {
        if (value === null || value === undefined || age === null || age === undefined) return null;
        var lms = lmsAt(curve(type, sex), age);
        if (!lms) return null;
        var L = lms[0], M = lms[1], S = lms[2];
        var z = Math.abs(L) < 1e-7 ? Math.log(value / M) / S : (Math.pow(value / M, L) - 1) / (L * S);
        var pct = normCdf(z) * 100;
        var under2 = age < 24;
        var level = 'normal', text;
        if (type === 'bmi') {
            if (pct < 5) { level = 'alert'; text = 'Underweight (BMI < 5th percentile)'; }
            else if (pct < 85) { text = 'Healthy weight (5th–85th percentile)'; }
            else if (pct < 95) { level = 'warn'; text = 'Overweight (85th–95th percentile)'; }
            else { level = 'alert'; text = 'Obesity (BMI ≥ 95th percentile)'; }
        } else {
            // CDC guidance: WHO charts under 2 y use 2.3rd / 97.7th cut-offs; CDC charts use 5th / 95th.
            var lo = under2 ? 2.3 : 5, hi = under2 ? 97.7 : 95;
            if (pct < lo) { level = 'alert'; text = 'Below ' + (under2 ? '2nd' : '5th') + ' percentile — clinical review recommended'; }
            else if (pct > hi) { level = 'warn'; text = 'Above ' + (under2 ? '98th' : '95th') + ' percentile — clinical review recommended'; }
            else { text = 'Within normal range'; }
        }
        return { z: z, percentile: pct, level: level, text: text, standard: under2 ? 'WHO' : 'CDC' };
    }

    function formatPct(p) {
        if (p < 0.1) return '<0.1';
        if (p > 99.9) return '>99.9';
        return p < 1 || p > 99 ? p.toFixed(1) : Math.round(p).toString();
    }

    function axisMax(type, points, currentAge) {
        var meta = META[type];
        var latest = Math.max(currentAge || 0, points.length ? points[points.length - 1].x : 0);
        var max = latest <= 24 ? 24 : Math.max(60, Math.ceil((latest + 6) / 12) * 12);
        if (type === 'head') max = latest <= 24 ? 24 : 36;
        return Math.min(max, meta.maxAge);
    }

    // Draws the percentile name at the right end of each reference curve and the WHO→CDC handover line.
    var labelsPlugin = {
        id: 'growthLabels',
        afterDatasetsDraw: function (chart) {
            var ctx = chart.ctx, area = chart.chartArea, x = chart.scales.x;
            ctx.save();
            ctx.font = '10px sans-serif';
            ctx.textBaseline = 'middle';
            chart.data.datasets.forEach(function (ds, i) {
                if (!ds.percentileLabel || !chart.isDatasetVisible(i)) return;
                var pts = chart.getDatasetMeta(i).data, last = null;
                for (var j = pts.length - 1; j >= 0; j--) { if (pts[j].x <= area.right + 0.5) { last = pts[j]; break; } }
                if (!last) return;
                ctx.fillStyle = ds.borderColor;
                ctx.fillText(ds.percentileLabel, area.right + 4, last.y);
            });
            if (x.min < 24 && x.max > 24) {
                var px = x.getPixelForValue(24);
                ctx.strokeStyle = '#94a3b8';
                ctx.setLineDash([3, 3]);
                ctx.beginPath(); ctx.moveTo(px, area.top); ctx.lineTo(px, area.bottom); ctx.stroke();
                ctx.setLineDash([]);
                ctx.fillStyle = '#64748b';
                ctx.textAlign = 'right'; ctx.fillText('WHO', px - 4, area.top + 8);
                ctx.textAlign = 'left'; ctx.fillText('CDC', px + 4, area.top + 8);
            }
            ctx.restore();
        }
    };

    /*
     * opts: { type, sex: 'M'|'F', points: [{x: ageMonths, y: value, date}], currentAge }
     * Returns the Chart instance. Callers must keep it OUT of Alpine reactive state.
     */
    function render(canvas, opts) {
        var meta = META[opts.type];
        var rows = curve(opts.type, opts.sex);
        var minAge = meta.minAge || 0;
        var points = (opts.points || []).filter(function (p) { return p.y !== null && p.y !== undefined && p.x >= minAge && p.x <= meta.maxAge; })
            .sort(function (a, b) { return a.x - b.x; });
        var maxAge = axisMax(opts.type, points, opts.currentAge);
        var visible = rows.filter(function (r) { return r[0] >= minAge && r[0] <= maxAge + 1; });

        var datasets = BANDS.map(function (b) {
            var median = b.key === 'P50';
            var outer = b.key === 'P5' || b.key === 'P95';
            return {
                label: b.label, percentileLabel: b.label,
                data: visible.map(function (r) { return { x: r[0], y: r[COL[b.key]] }; }),
                borderColor: median ? '#16a34a' : (outer ? '#f59e0b' : '#94a3b8'),
                borderWidth: median ? 1.75 : 1, borderDash: median ? [] : [4, 3],
                pointRadius: 0, tension: 0.3, fill: false, order: 2
            };
        });
        datasets[0].fill = '+6';
        datasets[0].backgroundColor = 'rgba(34,197,94,0.07)';
        datasets.push({
            label: 'Patient', data: points.map(function (p) {
                var a = assess(opts.type, opts.sex, p.x, p.y);
                return { x: p.x, y: p.y, date: p.date, pct: a ? a.percentile : null };
            }),
            borderColor: '#2563eb', backgroundColor: '#2563eb', borderWidth: 2,
            pointRadius: 5, pointHoverRadius: 7, tension: 0, fill: false, order: 1
        });

        var ex = Chart.getChart(canvas);
        if (ex) ex.destroy();

        return new Chart(canvas, {
            type: 'line',
            data: { datasets: datasets },
            plugins: [labelsPlugin],
            options: {
                responsive: true, maintainAspectRatio: false, parsing: false, animation: false,
                layout: { padding: { right: 34 } },
                interaction: { mode: 'nearest', intersect: true },
                scales: {
                    x: {
                        type: 'linear', min: minAge, max: maxAge,
                        title: { display: true, text: maxAge > 36 ? 'Age (years)' : 'Age (months)', font: { size: 11 } },
                        ticks: {
                            stepSize: maxAge > 36 ? 12 : (maxAge > 24 ? 3 : 2), font: { size: 10 }, maxRotation: 0,
                            callback: function (v) { return maxAge > 36 ? (v / 12) : v; }
                        },
                        grid: { color: '#f1f5f9' }
                    },
                    y: { title: { display: true, text: meta.axis, font: { size: 11 } }, ticks: { font: { size: 10 } }, grid: { color: '#f1f5f9' } }
                },
                plugins: {
                    title: {
                        display: true, font: { size: 12 },
                        text: meta.label + ' — ' + (opts.sex === 'F' ? 'Girls' : 'Boys') + ' (CDC: WHO 0–2 y, CDC 2000 2–20 y)'
                    },
                    legend: { labels: { font: { size: 10 }, boxWidth: 14, filter: function (i) { return ['5th', '50th', '95th', 'Patient'].indexOf(i.text) !== -1; } } },
                    tooltip: {
                        filter: function (item) { return item.dataset.label === 'Patient'; },
                        callbacks: {
                            title: function (items) { var m = items[0].raw.x; return 'Age ' + (m >= 24 ? Math.floor(m / 12) + 'y ' + Math.round(m % 12) + 'm' : m + ' months'); },
                            label: function (ctx) {
                                var r = ctx.raw;
                                return (r.date ? r.date + ': ' : '') + r.y + ' ' + meta.unit + (r.pct !== null ? ' — ' + formatPct(r.pct) + 'th percentile' : '');
                            }
                        }
                    }
                }
            }
        });
    }

    // Summary of the most recent plotted measurement, as an HTML string.
    function latestSummary(type, sex, points) {
        var meta = META[type];
        var pts = (points || []).filter(function (p) { return p.y !== null && p.y !== undefined && p.x >= (meta.minAge || 0) && p.x <= meta.maxAge; })
            .sort(function (a, b) { return a.x - b.x; });
        if (!pts.length) {
            return type === 'bmi' ? 'BMI-for-age is used from 2 years (CDC). No BMI recorded at 2 years or older.'
                : type === 'head' ? 'No head circumference recorded up to 36 months (CDC charts stop at 36 months).'
                : 'No measurements recorded for this chart.';
        }
        var p = pts[pts.length - 1], a = assess(type, sex, p.x, p.y);
        if (!a) return 'Latest measurement is outside the reference age range.';
        var colour = a.level === 'alert' ? '#dc2626' : a.level === 'warn' ? '#d97706' : '#16a34a';
        return 'Latest: <strong>' + p.y + ' ' + meta.unit + '</strong> at ' + p.x + ' months' + (p.date ? ' (' + p.date + ')' : '')
            + ' — <strong>' + formatPct(a.percentile) + 'th percentile</strong> (z ' + a.z.toFixed(2) + ', ' + a.standard + ') — '
            + '<span style="color:' + colour + ';font-weight:600">' + a.text + '</span>';
    }

    window.GrowthRef = { curve: curve, assess: assess, render: render, latestSummary: latestSummary, META: META };
})();
