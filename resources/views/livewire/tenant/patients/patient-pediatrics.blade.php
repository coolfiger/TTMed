<div class="p-5 space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h3 class="text-sm font-semibold text-slate-800">Growth Charts</h3>
            @if($dobFormatted)
                <p class="text-xs text-slate-500 mt-0.5">
                    DOB {{ $dobFormatted }}
                    @if($ageInMonths !== null)
                        &nbsp;·&nbsp;
                        @if($ageInMonths >= 12)
                            {{ floor($ageInMonths / 12) }}y {{ $ageInMonths % 12 }}m
                        @else
                            {{ $ageInMonths }}m
                        @endif
                    @endif
                    &nbsp;·&nbsp; {{ $sex === 'F' ? 'Girl' : 'Boy' }}
                </p>
            @endif
        </div>
    </div>

    @if($measurements->isEmpty())
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-8 text-center">
            <p class="text-sm text-slate-500">No vital signs with measurements recorded yet.</p>
            <p class="text-xs text-slate-400 mt-1">Weight, height and head circumference are captured during nursing assessment.</p>
        </div>
    @else

    {{--
        wire:ignore: Livewire never touches this block after initial render.
        Alpine owns the select, the canvas, and all chart logic.
        All data comes from PHP on the first render via @js() / blade echo.
    --}}
    <div wire:ignore
         x-data="pedProfileChart(@js($measurements->toArray()), '{{ $sex }}')"
         x-init="init()">

        {{-- Chart type selector --}}
        <div class="flex items-center justify-end gap-2 mb-3">
            <span class="text-xs text-slate-500">Chart:</span>
            <select x-model="chartType" @change="draw()"
                class="text-xs rounded-md border border-slate-300 px-2 py-1 focus:outline-none focus:border-blue-500">
                <option value="weight">Weight-for-Age</option>
                <option value="height">Height-for-Age</option>
                <option value="head">Head Circumference-for-Age</option>
            </select>
        </div>

        {{-- Chart --}}
        <div class="rounded-lg border border-slate-200 bg-white p-4" style="position:relative;height:380px">
            <canvas id="pedProfileGrowthChart"></canvas>
        </div>

    </div>

    {{-- Measurements table (outside wire:ignore so it renders normally) --}}
    <div class="rounded-lg border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-2.5 text-left text-xs font-medium text-slate-500">Date</th>
                    <th class="px-4 py-2.5 text-left text-xs font-medium text-slate-500">Age</th>
                    <th class="px-4 py-2.5 text-right text-xs font-medium text-slate-500">Weight (kg)</th>
                    <th class="px-4 py-2.5 text-right text-xs font-medium text-slate-500">Height (cm)</th>
                    <th class="px-4 py-2.5 text-right text-xs font-medium text-slate-500">Head Circ. (cm)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($measurements as $m)
                <tr>
                    <td class="px-4 py-2.5 text-slate-700">{{ $m['date'] }}</td>
                    <td class="px-4 py-2.5 text-slate-500 text-xs">
                        @if($m['age_months'] >= 12)
                            {{ floor($m['age_months'] / 12) }}y {{ $m['age_months'] % 12 }}m
                        @else
                            {{ $m['age_months'] }}m
                        @endif
                    </td>
                    <td class="px-4 py-2.5 text-right text-slate-700">{{ $m['weight_kg'] ?? '—' }}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">{{ $m['height_cm'] ?? '—' }}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">{{ $m['head_cm'] ?? '—' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @endif

</div>

<script>
// Define once — Livewire evaluates this on first render via eval().
// All chart logic lives in Alpine; no Livewire round-trips needed for type changes.
if (!window.pedProfileChart) {
    window.pedProfileChart = function(measurements, sex) {

        // WHO Child Growth Standards — P3 / P10 / P50 / P90 / P97
        // Format per row: [month, p3, p10, p50, p90, p97]
        const WHO = {
            weight: {
                M: [
                    [0,2.5,2.9,3.3,3.9,4.3],[1,3.4,3.9,4.5,5.1,5.5],[2,4.4,4.9,5.6,6.3,6.8],
                    [3,5.1,5.7,6.4,7.2,7.7],[4,5.6,6.3,7.0,7.9,8.5],[5,6.1,6.7,7.5,8.4,9.0],
                    [6,6.4,7.1,7.9,8.9,9.5],[9,7.2,7.9,8.9,9.9,10.6],[12,7.8,8.6,9.6,10.8,11.5],
                    [18,8.8,9.7,10.9,12.2,13.1],[24,9.7,10.7,12.0,13.5,14.5],
                    [36,11.4,12.5,14.3,16.2,17.4],[48,13.0,14.4,16.3,18.5,20.0],
                    [60,14.4,16.0,18.3,21.0,22.8],[72,15.9,17.7,20.5,23.8,25.9],
                    [84,17.5,19.5,22.9,27.0,29.6],[96,19.2,21.6,25.6,30.6,33.8],
                    [108,21.2,24.0,28.6,34.6,38.6],[120,23.5,26.8,32.0,39.3,44.2]
                ],
                F: [
                    [0,2.4,2.8,3.2,3.7,4.1],[1,3.2,3.6,4.2,4.8,5.2],[2,4.0,4.5,5.1,5.8,6.2],
                    [3,4.6,5.2,5.8,6.6,7.1],[4,5.1,5.7,6.4,7.3,7.8],[5,5.5,6.1,6.9,7.8,8.4],
                    [6,5.8,6.4,7.3,8.2,8.8],[9,6.6,7.3,8.2,9.3,9.9],[12,7.1,7.9,8.9,10.1,10.9],
                    [18,8.1,9.0,10.2,11.6,12.5],[24,9.0,10.0,11.5,13.1,14.1],
                    [36,10.6,11.8,13.9,16.0,17.3],[48,12.2,13.6,16.1,18.7,20.3],
                    [60,13.7,15.4,18.3,21.5,23.5],[72,15.3,17.2,20.7,24.6,27.1],
                    [84,16.9,19.1,23.3,27.9,30.9],[96,18.7,21.4,26.3,32.0,35.7],
                    [108,20.9,24.1,29.9,36.8,41.3],[120,23.4,27.2,34.0,42.3,48.0]
                ]
            },
            height: {
                M: [
                    [0,46.1,47.5,49.9,52.3,53.7],[1,51.0,52.5,54.7,57.0,58.5],[2,54.4,56.0,58.4,60.9,62.4],
                    [3,57.3,58.9,61.4,64.0,65.5],[6,63.3,65.1,67.6,70.2,71.9],[9,68.0,69.9,72.3,74.9,76.5],
                    [12,71.7,73.6,75.7,78.6,80.2],[18,76.9,79.1,82.3,85.6,87.7],[24,81.7,84.1,87.8,91.5,93.9],
                    [36,88.7,91.4,96.1,100.9,103.6],[48,94.9,97.8,102.9,108.1,111.2],
                    [60,100.7,103.9,109.4,115.0,118.3],[72,106.1,109.5,115.6,121.8,125.4],
                    [84,111.2,114.9,121.7,128.6,132.5],[96,116.0,119.9,127.3,135.0,139.3],
                    [108,120.5,124.6,132.6,141.1,145.9],[120,124.8,129.3,138.0,147.3,152.6]
                ],
                F: [
                    [0,45.4,46.8,49.1,51.5,52.9],[1,50.0,51.5,53.7,56.0,57.4],[2,53.0,54.6,57.1,59.6,61.1],
                    [3,55.6,57.3,59.8,62.4,63.9],[6,61.5,63.3,65.7,68.2,69.8],[9,66.3,68.2,70.1,73.3,75.0],
                    [12,69.2,71.3,74.0,76.9,78.6],[18,74.9,77.2,80.7,84.3,86.4],[24,80.0,82.5,86.4,90.3,92.9],
                    [36,87.4,90.3,95.1,100.1,103.0],[48,93.8,96.9,102.7,108.6,111.9],
                    [60,99.9,103.2,109.4,115.8,119.4],[72,105.3,108.9,115.9,123.0,127.0],
                    [84,110.3,114.2,121.8,129.7,134.0],[96,115.1,119.3,127.7,136.4,141.0],
                    [108,119.6,124.1,133.5,142.9,148.0],[120,124.0,128.9,139.3,149.6,155.1]
                ]
            },
            head: {
                M: [
                    [0,32.1,33.0,34.5,36.0,36.9],[1,35.1,36.0,37.3,38.7,39.5],[2,37.0,37.9,39.1,40.4,41.1],
                    [3,38.3,39.2,40.5,41.7,42.5],[4,39.4,40.2,41.5,42.8,43.6],[5,40.2,41.1,42.3,43.7,44.5],
                    [6,41.0,41.8,43.0,44.4,45.2],[9,42.5,43.4,44.6,46.0,46.8],[12,43.5,44.4,45.6,47.0,47.8],
                    [18,44.9,45.8,47.0,48.4,49.2],[24,45.9,46.8,48.0,49.4,50.2],
                    [36,47.1,47.9,49.1,50.4,51.2],[48,47.9,48.8,49.9,51.2,52.0],
                    [60,48.5,49.4,50.4,51.8,52.6]
                ],
                F: [
                    [0,31.7,32.5,33.9,35.3,36.1],[1,34.3,35.1,36.5,37.9,38.7],[2,36.0,36.8,38.3,39.7,40.5],
                    [3,37.1,38.0,39.5,40.9,41.7],[4,38.1,38.9,40.4,41.8,42.6],[5,38.8,39.6,41.2,42.6,43.4],
                    [6,39.5,40.4,41.9,43.3,44.0],[9,41.0,41.9,43.4,44.8,45.5],[12,42.0,42.9,44.3,45.7,46.5],
                    [18,43.3,44.2,45.6,47.0,47.8],[24,44.3,45.2,46.6,48.0,48.8],
                    [36,45.5,46.4,47.7,49.0,49.8],[48,46.4,47.3,48.6,49.9,50.7],
                    [60,47.0,47.9,49.2,50.5,51.3]
                ]
            }
        };

        return {
            measurements: measurements,
            sex: sex,
            chartType: 'weight',
            chartInstance: null,

            init() {
                this.loadChartJs(() => this.draw());
            },

            loadChartJs(cb) {
                if (typeof Chart !== 'undefined') { cb(); return; }
                const s = document.createElement('script');
                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js';
                s.onload = cb;
                document.head.appendChild(s);
            },

            draw() {
                const type    = this.chartType;
                const sexKey  = this.sex;
                const ref     = (WHO[type] && WHO[type][sexKey]) ? WHO[type][sexKey] : [];
                const maxMonth = ref.length ? ref[ref.length - 1][0] : 60;

                const yKey = type === 'weight' ? 'weight_kg' : type === 'height' ? 'height_cm' : 'head_cm';
                const patientPts = this.measurements
                    .filter(m => m.age_months !== null && m[yKey] !== null)
                    .map(m => ({ x: m.age_months, y: m[yKey], date: m.date }));

                const yLabel = type === 'weight' ? 'Weight (kg)' : type === 'height' ? 'Height (cm)' : 'Head Circ. (cm)';
                const title  = (type === 'weight' ? 'Weight-for-Age' : type === 'height' ? 'Height-for-Age' : 'Head Circumference-for-Age')
                             + ' — WHO 2006 (' + (sexKey === 'F' ? 'Girls' : 'Boys') + ')';

                const canvas = document.getElementById('pedProfileGrowthChart');
                if (!canvas) return;

                if (this.chartInstance) { this.chartInstance.destroy(); this.chartInstance = null; }

                this.chartInstance = new Chart(canvas, {
                    type: 'line',
                    data: {
                        datasets: [
                            { label:'3rd %ile',  data: ref.map(r=>({x:r[0],y:r[1]})), borderColor:'#cbd5e1', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                            { label:'10th %ile', data: ref.map(r=>({x:r[0],y:r[2]})), borderColor:'#94a3b8', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                            { label:'50th %ile', data: ref.map(r=>({x:r[0],y:r[3]})), borderColor:'#3b82f6', borderDash:[],    borderWidth:1.5, pointRadius:0, tension:0.3 },
                            { label:'90th %ile', data: ref.map(r=>({x:r[0],y:r[4]})), borderColor:'#94a3b8', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                            { label:'97th %ile', data: ref.map(r=>({x:r[0],y:r[5]})), borderColor:'#cbd5e1', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                            {
                                label: 'Patient',
                                data: patientPts,
                                borderColor: '#dc2626', backgroundColor: '#dc2626',
                                borderWidth: 2, pointRadius: 5, pointHoverRadius: 7,
                                fill: false, tension: 0
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        parsing: false,
                        scales: {
                            x: {
                                type: 'linear',
                                title: { display: true, text: 'Age (months)', font: { size: 11 } },
                                min: 0, max: maxMonth,
                                ticks: {
                                    callback: v => v % 12 === 0 ? (v/12)+'y' : (v % 6 === 0 ? v+'m' : ''),
                                    font: { size: 10 }, maxRotation: 0
                                },
                                grid: { color: '#f1f5f9' }
                            },
                            y: {
                                title: { display: true, text: yLabel, font: { size: 11 } },
                                ticks: { font: { size: 10 } },
                                grid: { color: '#f1f5f9' }
                            }
                        },
                        plugins: {
                            title: { display: true, text: title, font: { size: 12 } },
                            legend: {
                                labels: {
                                    font: { size: 10 },
                                    filter: i => i.text !== '10th %ile' && i.text !== '90th %ile'
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: ctx => ctx.dataset.label === 'Patient'
                                        ? ctx.raw.date + ': ' + ctx.raw.y
                                        : ctx.dataset.label + ': ' + ctx.parsed.y
                                }
                            }
                        }
                    }
                });
            }
        };
    };
}
</script>
