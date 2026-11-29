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

    {{-- wire:ignore: Livewire never re-renders this block. Alpine + Chart.js own it entirely. --}}
    <div wire:ignore
         x-data="pedProfileChart(@js($measurements->toArray()), '{{ $sex }}')"
         x-init="$nextTick(() => draw())">

        <div class="flex items-center justify-end gap-2 mb-3">
            <span class="text-xs text-slate-500">Chart:</span>
            <select x-model="chartType" @change="draw()"
                class="text-xs rounded-md border border-slate-300 px-2 py-1 focus:outline-none focus:border-blue-500">
                <option value="weight">Weight-for-Age</option>
                <option value="height">Height-for-Age</option>
                <option value="head">Head Circumference-for-Age</option>
            </select>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4" style="position:relative;height:380px">
            <canvas id="pedProfileGrowthChart"></canvas>
        </div>

    </div>

    {{-- Measurements table --}}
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
