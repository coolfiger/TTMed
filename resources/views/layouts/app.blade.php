<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ app(\App\Tenancy\TenantContext::class)->get()?->name ?? config('app.name') }} – @yield('title', 'Dashboard')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full" x-data="{ sidebarOpen: false }">

<div class="min-h-full flex">
    {{-- Sidebar --}}
    <div class="fixed inset-y-0 z-50 flex w-64 flex-col bg-white shadow-sm border-r border-slate-200">
        <div class="flex h-16 shrink-0 items-center px-6 border-b border-slate-200">
            @php
                $sidebarLogo = app(\App\Services\CentreSettingsService::class)->get('branding_sidebar_logo_path');
                $sidebarTz   = app(\App\Services\CentreSettingsService::class)->get('timezone', 'America/Port_of_Spain');
            @endphp
            <div class="flex-1 min-w-0 flex items-start justify-between gap-2"
                 x-data="{
                     time: '',
                     tz: '{{ $sidebarTz }}',
                     tick() {
                         this.time = new Intl.DateTimeFormat('en-US', {
                             hour: 'numeric', minute: '2-digit', hour12: true,
                             timeZone: this.tz
                         }).format(new Date());
                     },
                     init() { this.tick(); setInterval(() => this.tick(), 10000); }
                 }">
                @if($sidebarLogo && file_exists(storage_path('app/' . $sidebarLogo)))
                    <img src="{{ route('tenant.branding.logo', ['type' => 'sidebar']) }}"
                         alt="{{ app(\App\Tenancy\TenantContext::class)->get()?->name ?? 'TTMed' }}"
                         class="h-8 max-w-36 object-contain" />
                @else
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-800 text-sm leading-tight truncate">
                            {{ app(\App\Tenancy\TenantContext::class)->get()?->name ?? 'TTMed' }}
                        </p>
                        <p class="text-xs text-slate-500">Medical Practice</p>
                    </div>
                @endif
                <p class="text-xs text-slate-400 tabular-nums flex-shrink-0 mt-0.5" x-text="time"></p>
            </div>
        </div>
        <nav class="flex flex-1 flex-col px-3 py-4 overflow-y-auto">
            <ul class="space-y-1 text-sm">
                @php $user = auth()->guard('tenant')->user(); @endphp

                <x-nav-item route="tenant.dashboard" label="Dashboard" />

                @if($user?->hasAnyPermission(['patients.view', 'patients.create']))
                    <x-nav-item route="tenant.patients.index" label="Patients" />
                @endif

                @if($user?->hasPermission('queue.view'))
                    <x-nav-item route="tenant.reception.dashboard" label="Reception" />
                    <x-nav-item route="tenant.queue.manage" label="Queue" />
                @endif

                @if($user?->hasPermission('nursing.assess'))
                    <x-nav-item route="tenant.nursing.dashboard" label="Nursing" />
                @endif

                @if($user?->hasPermission('encounters.view'))
                    <x-nav-item route="tenant.consultations.dashboard" label="Consultations" />
                @endif

                @if($user?->hasPermission('appointments.view'))
                    <x-nav-item route="tenant.appointments.calendar" label="Appointments" />
                @endif

                @if($user?->hasPermission('prescriptions.view'))
                    <x-nav-item route="tenant.prescriptions.index" label="Prescriptions" />
                @endif

                @if($user?->hasPermission('documents.view'))
                @endif

                @if($user?->hasPermission('billing.view'))
                    <x-nav-item route="tenant.billing.index" label="Billing" />
                @endif

                @if($user?->hasPermission('payments.view'))
                    <x-nav-item route="tenant.payments.index" label="Payments" />
                @endif

                @if($user?->hasPermission('shifts.view'))
                    <x-nav-item route="tenant.billing.shifts" label="Cash Management" />
                @endif

                @if($user?->hasPermission('reports.operational'))
                    <x-nav-item route="tenant.reports.index" label="Reports" />
                @endif

                @if($user?->hasPermission('staff.view'))
                    <x-nav-item route="tenant.staff.index" label="Staff" />
                @endif

                @if($user?->hasPermission('insurance.view'))
                    <x-nav-item route="tenant.insurance.index" label="Insurance" />
                @endif

                @if($user?->hasPermission('settings.view'))
                @php
                    $inSettings = request()->routeIs('tenant.settings.*')
                        || request()->routeIs('tenant.users.*')
                        || request()->routeIs('tenant.branches.*')
                        || request()->routeIs('tenant.services.*');
                @endphp
                <li x-data="{ open: {{ $inSettings ? 'true' : 'false' }} }">
                    <button @click="open = !open"
                            class="w-full flex items-center justify-between rounded-md px-3 py-2 text-sm font-medium focus:outline-none active:bg-slate-100 {{ $inSettings ? 'bg-blue-50 text-blue-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-800' }}">
                        <span>Settings</span>
                        <svg :class="open ? 'rotate-90' : ''" class="h-4 w-4 transition-transform duration-150" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>
                    <ul x-show="open" x-cloak class="mt-0.5 ml-3 border-l border-slate-200 pl-2 space-y-0.5">
                        @php
                            $subLink = 'flex rounded-md px-3 py-1.5 text-sm focus:outline-none';
                            $subActive = 'bg-blue-50 text-blue-700 font-medium';
                            $subInactive = 'text-slate-500 hover:bg-slate-100 hover:text-slate-800';
                        @endphp
                        <li>
                            <a href="{{ route('tenant.settings.index') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.settings.index') ? $subActive : $subInactive }}">
                                General
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tenant.settings.templates') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.settings.templates*') ? $subActive : $subInactive }}">
                                Templates
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tenant.users.index') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.users.*') ? $subActive : $subInactive }}">
                                Users
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tenant.branches.index') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.branches.*') ? $subActive : $subInactive }}">
                                Branches
                            </a>
                        </li>
                        @if($user?->hasPermission('services.view'))
                        <li>
                            <a href="{{ route('tenant.services.index') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.services.*') ? $subActive : $subInactive }}">
                                Services
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('tenant.settings.observation-rooms') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.settings.observation-rooms') ? $subActive : $subInactive }}">
                                Obs. Rooms
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tenant.settings.vaccines') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.settings.vaccines') ? $subActive : $subInactive }}">
                                Vaccines
                            </a>
                        </li>
                        @if($user?->hasPermission('settings.manage'))
                        <li>
                            <a href="{{ route('tenant.settings.integrations') }}"
                               class="{{ $subLink }} {{ request()->routeIs('tenant.settings.integrations') ? $subActive : $subInactive }}">
                                Integrations
                            </a>
                        </li>
                        @endif
                    </ul>
                </li>
                @endif
            </ul>

            <div class="mt-auto pt-4 border-t border-slate-200">
                <div class="px-3 py-2">
                    <p class="text-sm font-medium text-slate-700">{{ auth()->guard('tenant')->user()?->name }}</p>
                    <p class="text-xs text-slate-500">{{ auth()->guard('tenant')->user()?->roles->first()?->name }}</p>
                </div>
                <a href="{{ route('tenant.logout') }}" class="flex gap-x-3 rounded-md px-3 py-2 text-sm text-slate-500 hover:text-slate-800 hover:bg-slate-100">
                    Sign out
                </a>
            </div>
        </nav>
    </div>

    {{-- Main content --}}
    <div class="pl-64 flex-1">
        <header class="h-16 flex items-center px-8 bg-white border-b border-slate-200">
            <h1 class="text-lg font-semibold text-slate-800">@yield('heading', 'Dashboard')</h1>
        </header>
        <main class="p-8">
            @if(session('message'))
                <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800 ring-1 ring-green-200">
                    {{ session('message') }}
                </div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>

<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script>
window.pedProfileChart = function(measurements, sex) {
    const WHO = {
        weight: {
            M: [[0,2.5,2.9,3.3,3.9,4.3],[1,3.4,3.9,4.5,5.1,5.5],[2,4.4,4.9,5.6,6.3,6.8],[3,5.1,5.7,6.4,7.2,7.7],[4,5.6,6.3,7.0,7.9,8.5],[5,6.1,6.7,7.5,8.4,9.0],[6,6.4,7.1,7.9,8.9,9.5],[9,7.2,7.9,8.9,9.9,10.6],[12,7.8,8.6,9.6,10.8,11.5],[18,8.8,9.7,10.9,12.2,13.1],[24,9.7,10.7,12.0,13.5,14.5],[36,11.4,12.5,14.3,16.2,17.4],[48,13.0,14.4,16.3,18.5,20.0],[60,14.4,16.0,18.3,21.0,22.8]],
            F: [[0,2.4,2.8,3.2,3.7,4.1],[1,3.2,3.6,4.2,4.8,5.2],[2,4.0,4.5,5.1,5.8,6.2],[3,4.6,5.2,5.8,6.6,7.1],[4,5.1,5.7,6.4,7.3,7.8],[5,5.5,6.1,6.9,7.8,8.4],[6,5.8,6.4,7.3,8.2,8.8],[9,6.6,7.3,8.2,9.3,9.9],[12,7.1,7.9,8.9,10.1,10.9],[18,8.1,9.0,10.2,11.6,12.5],[24,9.0,10.0,11.5,13.1,14.1],[36,10.6,11.8,13.9,16.0,17.3],[48,12.2,13.6,16.1,18.7,20.3],[60,13.7,15.4,18.3,21.5,23.5]]
        },
        height: {
            M: [[0,46.1,47.5,49.9,52.3,53.7],[1,51.0,52.5,54.7,57.0,58.5],[2,54.4,56.0,58.4,60.9,62.4],[3,57.3,58.9,61.4,64.0,65.5],[6,63.3,65.1,67.6,70.2,71.9],[9,68.0,69.9,72.3,74.9,76.5],[12,71.7,73.6,75.7,78.6,80.2],[18,76.9,79.1,82.3,85.6,87.7],[24,81.7,84.1,87.8,91.5,93.9],[36,88.7,91.4,96.1,100.9,103.6],[48,94.9,97.8,102.9,108.1,111.2],[60,100.7,103.9,109.4,115.0,118.3]],
            F: [[0,45.4,46.8,49.1,51.5,52.9],[1,50.0,51.5,53.7,56.0,57.4],[2,53.0,54.6,57.1,59.6,61.1],[3,55.6,57.3,59.8,62.4,63.9],[6,61.5,63.3,65.7,68.2,69.8],[9,66.3,68.2,70.1,73.3,75.0],[12,69.2,71.3,74.0,76.9,78.6],[18,74.9,77.2,80.7,84.3,86.4],[24,80.0,82.5,86.4,90.3,92.9],[36,87.4,90.3,95.1,100.1,103.0],[48,93.8,96.9,102.7,108.6,111.9],[60,99.9,103.2,109.4,115.8,119.4]]
        },
        head: {
            M: [[0,32.1,33.0,34.5,36.0,36.9],[1,35.1,36.0,37.3,38.7,39.5],[2,37.0,37.9,39.1,40.4,41.1],[3,38.3,39.2,40.5,41.7,42.5],[4,39.4,40.2,41.5,42.8,43.6],[5,40.2,41.1,42.3,43.7,44.5],[6,41.0,41.8,43.0,44.4,45.2],[9,42.5,43.4,44.6,46.0,46.8],[12,43.5,44.4,45.6,47.0,47.8],[18,44.9,45.8,47.0,48.4,49.2],[24,45.9,46.8,48.0,49.4,50.2],[36,47.1,47.9,49.1,50.4,51.2],[48,47.9,48.8,49.9,51.2,52.0],[60,48.5,49.4,50.4,51.8,52.6]],
            F: [[0,31.7,32.5,33.9,35.3,36.1],[1,34.3,35.1,36.5,37.9,38.7],[2,36.0,36.8,38.3,39.7,40.5],[3,37.1,38.0,39.5,40.9,41.7],[4,38.1,38.9,40.4,41.8,42.6],[5,38.8,39.6,41.2,42.6,43.4],[6,39.5,40.4,41.9,43.3,44.0],[9,41.0,41.9,43.4,44.8,45.5],[12,42.0,42.9,44.3,45.7,46.5],[18,43.3,44.2,45.6,47.0,47.8],[24,44.3,45.2,46.6,48.0,48.8],[36,45.5,46.4,47.7,49.0,49.8],[48,46.4,47.3,48.6,49.9,50.7],[60,47.0,47.9,49.2,50.5,51.3]]
        }
    };
    // Chart instance must live outside Alpine's reactive proxy, or Chart.js breaks on redraw.
    var chart = null;
    return {
        measurements: measurements,
        sex: sex,
        chartType: 'weight',
        init() { this.$nextTick(function(){ this.draw(); }.bind(this)); },
        draw() {
            var self = this;
            var type = self.chartType;
            var ref  = (WHO[type] && WHO[type][self.sex]) ? WHO[type][self.sex] : [];
            var maxMonth = ref.length ? ref[ref.length - 1][0] : 60;
            var yKey = type === 'weight' ? 'weight_kg' : type === 'height' ? 'height_cm' : 'head_cm';
            var patientPts = self.measurements
                .filter(function(m){ return m.age_months !== null && m[yKey] !== null; })
                .map(function(m){ return { x: m.age_months, y: m[yKey], date: m.date }; });
            var yLabel = type === 'weight' ? 'Weight (kg)' : type === 'height' ? 'Height (cm)' : 'Head Circ. (cm)';
            var title  = (type === 'weight' ? 'Weight-for-Age' : type === 'height' ? 'Height-for-Age' : 'Head Circumference-for-Age')
                       + ' — WHO 2006 (' + (self.sex === 'F' ? 'Girls' : 'Boys') + ')';
            var canvas = document.getElementById('pedProfileGrowthChart');
            if (!canvas) return;
            if (chart) { chart.destroy(); chart = null; }
            chart = new Chart(canvas, {
                type: 'line',
                data: { datasets: [
                    { label:'3rd',   data: ref.map(function(r){ return {x:r[0],y:r[1]}; }), borderColor:'#cbd5e1', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                    { label:'50th',  data: ref.map(function(r){ return {x:r[0],y:r[3]}; }), borderColor:'#3b82f6', borderWidth:1.5, pointRadius:0, tension:0.3 },
                    { label:'97th',  data: ref.map(function(r){ return {x:r[0],y:r[5]}; }), borderColor:'#cbd5e1', borderDash:[4,3], borderWidth:1, pointRadius:0, tension:0.3 },
                    { label:'Patient', data: patientPts, borderColor:'#dc2626', backgroundColor:'#dc2626', borderWidth:2, pointRadius:5, pointHoverRadius:7, fill:false, tension:0 }
                ]},
                options: {
                    responsive:true, maintainAspectRatio:false, parsing:false,
                    scales: {
                        x: { type:'linear', min:0, max:maxMonth, title:{ display:true, text:'Age (months)', font:{size:11} }, ticks:{ callback:function(v){ return v%12===0?(v/12)+'y':(v%6===0?v+'m':''); }, font:{size:10}, maxRotation:0 }, grid:{color:'#f1f5f9'} },
                        y: { title:{ display:true, text:yLabel, font:{size:11} }, ticks:{font:{size:10}}, grid:{color:'#f1f5f9'} }
                    },
                    plugins: {
                        title:{ display:true, text:title, font:{size:12} },
                        legend:{ labels:{ font:{size:10}, filter:function(i){ return i.text!=='10th' && i.text!=='90th'; } } },
                        tooltip:{ callbacks:{ label:function(ctx){ return ctx.dataset.label==='Patient'?(ctx.raw.date+': '+ctx.raw.y):(ctx.dataset.label+': '+ctx.parsed.y); } } }
                    }
                }
            });
        }
    };
};
</script>
@livewireScripts
</body>
</html>
