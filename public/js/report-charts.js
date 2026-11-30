/* Report charts (Chart.js). Money values arrive in cents. */
window.ReportChart = function (canvas, def) {
  if (!canvas || typeof Chart === 'undefined') return;
  var existing = Chart.getChart(canvas); if (existing) existing.destroy();
  var palette = ['#2563eb', '#0f766e', '#d97706', '#7c3aed', '#dc2626', '#0891b2'];
  var money = !!def.money, horizontal = !!def.horizontal;
  var fmt = function (v) {
    if (!money) return Number(v).toLocaleString();
    return '$' + (v / 100).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 });
  };
  new Chart(canvas, {
    type: def.type === 'line' ? 'line' : 'bar',
    data: { labels: def.labels, datasets: def.series.map(function (s, i) {
      return { label: s.label, data: s.data, backgroundColor: palette[i % palette.length], borderColor: palette[i % palette.length], borderWidth: def.type === 'line' ? 2 : 0, borderRadius: 3, tension: 0.25, pointRadius: def.type === 'line' ? 2 : 0 };
    }) },
    options: {
      responsive: true, maintainAspectRatio: false, animation: false, indexAxis: horizontal ? 'y' : 'x',
      plugins: { legend: { display: def.series.length > 1, labels: { boxWidth: 12, font: { size: 11 } } },
                 tooltip: { callbacks: { label: function (ctx) { return ctx.dataset.label + ': ' + fmt(horizontal ? ctx.parsed.x : ctx.parsed.y); } } } },
      scales: (function () {
        var valueTicks = { font: { size: 10 }, callback: function (v) { return fmt(v); } };
        var labelTicks = { font: { size: 10 }, maxRotation: 0, autoSkip: true };
        return horizontal
          ? { x: { beginAtZero: true, ticks: valueTicks }, y: { ticks: labelTicks, grid: { display: false } } }
          : { x: { ticks: labelTicks, grid: { display: false } }, y: { beginAtZero: true, ticks: valueTicks } };
      })()
    }
  });
};
