{{--
    Top of the side menu: the centre's logo when white label is on, TTMed's otherwise.
    Needs Alpine's `collapsed` and `toggle()` from the sidebar.
--}}
@php
    $brand = app(\App\Branding\Branding::class);
    $centreLogo = $brand->centreUrl('logo');
    $centreIcon = $brand->centreUrl('icon');
    $centre = $brand->centreName();
    $tz = app(\App\Services\CentreSettingsService::class)->get('timezone', 'America/Port_of_Spain');
@endphp
<div class="shrink-0 border-b border-slate-800" :class="collapsed ? 'px-1.5 py-2' : 'px-3 py-3'" data-brand-menu
     x-data="{ time: '', tz: @js($tz),
               tick() { this.time = new Intl.DateTimeFormat('en-US', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: this.tz }).format(new Date()); },
               init() { this.tick(); setInterval(() => this.tick(), 10000); } }">
    <div class="flex items-center gap-2" :class="collapsed ? 'flex-col' : ''">
        <a href="{{ route('tenant.dashboard') }}" class="block min-w-0" :class="collapsed ? '' : 'flex-1'" title="{{ $centre }}">
            <span x-show="!collapsed" class="block">
                @if($centreLogo)
                    <span class="flex h-11 items-center justify-center rounded-md bg-white px-2 py-1.5">
                        <img src="{{ $centreLogo }}" alt="{{ $centre }}" class="max-h-8 max-w-full object-contain" data-centre-logo>
                    </span>
                @else
                    <img src="{{ $brand->ttmed('wordmark_dark') }}" alt="TTMed" class="h-8 w-auto" data-ttmed-logo>
                @endif
            </span>
            <span x-show="collapsed" x-cloak class="flex h-9 w-9 items-center justify-center rounded-md bg-white">
                <img src="{{ $centreIcon ?? $brand->ttmed('mark') }}" alt="{{ $centre }}" class="h-7 w-7 object-contain">
            </span>
        </a>
        <button type="button" @click="toggle()"
                class="flex-shrink-0 w-7 h-7 rounded-md flex items-center justify-center text-slate-500 hover:text-white hover:bg-slate-800 transition"
                :title="collapsed ? 'Expand menu' : 'Collapse menu'">
            <svg x-show="!collapsed" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7M18 19l-7-7 7-7"/></svg>
            <svg x-show="collapsed" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M6 5l7 7-7 7"/></svg>
        </button>
    </div>
    <div x-show="!collapsed" class="mt-2 flex items-baseline justify-between gap-2 text-xs">
        <span class="min-w-0 truncate font-medium text-slate-300">{{ $centre }}</span>
        <span class="shrink-0 tabular-nums text-slate-500" x-text="time"></span>
    </div>
</div>
