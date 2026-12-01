{{-- Must load BEFORE @livewireScripts so Alpine finds these when it boots. --}}
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/growth-reference-data.js') }}"></script>
<script src="{{ asset('js/growth-charts.js') }}"></script>
<script src="{{ asset('js/specialty-charts.js') }}"></script>
<script src="{{ asset('js/report-charts.js') }}"></script>
<script src="{{ asset('js/scribe-recorder.js') }}"></script>
<script>
// Patient profile → Pediatrics tab. Measurements keys: age_months, date, weight_kg, height_cm, head_cm, bmi.
window.pedProfileChart = function (measurements, sex, currentAge) {
    var chart = null; // kept outside Alpine's reactive proxy, or Chart.js breaks on redraw
    var keys = { weight: 'weight_kg', height: 'height_cm', head: 'head_cm', bmi: 'bmi' };
    return {
        measurements: measurements,
        sex: sex,
        chartType: 'weight',
        summary: '',
        init() { this.$nextTick(() => this.draw()); },
        points() {
            var k = keys[this.chartType];
            return this.measurements.map(function (m) { return { x: m.age_months, y: m[k], date: m.date }; });
        },
        draw() {
            var canvas = this.$refs.canvas;
            if (!canvas || !window.GrowthRef) return;
            if (chart) { chart.destroy(); chart = null; }
            var pts = this.points();
            chart = GrowthRef.render(canvas, { type: this.chartType, sex: this.sex, points: pts, currentAge: currentAge });
            this.summary = GrowthRef.latestSummary(this.chartType, this.sex, pts);
        }
    };
};
</script>
