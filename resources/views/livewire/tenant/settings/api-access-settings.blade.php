@php
    $areas = \App\Api\ApiScopes::AREAS; $ident = \App\Api\ApiScopes::IDENTITY;
    $in = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm';
    $badge = ['active' => 'bg-emerald-50 text-emerald-700', 'paused' => 'bg-amber-50 text-amber-800', 'expired' => 'bg-slate-100 text-slate-600', 'revoked' => 'bg-red-50 text-red-700'];
@endphp
<div class="flex flex-col h-full min-h-0 bg-slate-100">
    <div class="page-topbar">
        <div>
            <h1 class="text-lg font-bold">API access</h1>
            <p class="text-xs mt-0.5 opacity-50">Let other software read chosen information from this centre. Read only: nothing can be changed through the API.</p>
        </div>
        <a href="{{ $base }}/docs" target="_blank" class="text-sm font-medium opacity-80 hover:opacity-100">Developer guide →</a>
    </div>

    <div class="flex-1 overflow-y-auto px-6 py-5 space-y-4 max-w-6xl">
        @if($message)<div class="rounded-lg bg-emerald-50 border border-emerald-200 px-4 py-2.5 text-sm text-emerald-800" data-message>{{ $message }}</div>@endif
        @if($error)<div class="rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-800" data-error>{{ $error }}</div>@endif
        @if($platformOff)<div class="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-900">TTMed has switched the API off for all centres for now. Your settings are kept.</div>@endif

        <form wire:submit="saveSwitch" class="bg-white rounded-xl border border-slate-200 px-5 py-4 flex flex-wrap items-center gap-x-6 gap-y-3" data-switch>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-900"><input type="checkbox" wire:model="enabled" class="rounded border-slate-300" data-api-enabled> API switched on</label>
            <label class="flex items-center gap-2 text-sm text-slate-600">Keep the request log for <input type="number" wire:model="logDays" min="30" max="3650" class="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm"> days</label>
            <button type="submit" class="btn btn-secondary btn-sm">Save</button>
            @error('logDays')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            <span class="text-xs text-slate-500">{{ $optedOut }} {{ $optedOut === 1 ? 'patient has' : 'patients have' }} asked not to be shared; they're left out of everything.</span>
        </form>

        <div class="flex gap-2">
            @foreach(['credentials' => 'Credentials', 'activity' => 'Request log', 'manual' => 'Manual'] as $k => $l)
                <button type="button" wire:click="$set('tab', '{{ $k }}')" class="rounded-full px-3 py-1.5 text-sm {{ $tab === $k ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' }}">{{ $l }}</button>
            @endforeach
        </div>

        @if($issued)
            <div class="rounded-xl border-2 border-amber-400 bg-amber-50 px-5 py-4 text-sm text-amber-950" data-issued>
                <p class="font-bold">{{ !empty($issued['rotated']) ? 'New secret for' : 'Credential created:' }} {{ $issued['name'] }}. Copy the secret now: it won't be shown again.</p>
                <table class="mt-2 text-sm"><tr><td class="pr-4 py-0.5 text-amber-800">Client id</td><td class="font-mono" data-client-id>{{ $issued['client_id'] }}</td></tr>
                    <tr><td class="pr-4 py-0.5 text-amber-800">Client secret</td><td class="font-mono break-all" data-secret>{{ $issued['secret'] }}</td></tr>
                    <tr><td class="pr-4 py-0.5 text-amber-800">Token address</td><td class="font-mono">{{ $base }}/oauth/token</td></tr>
                    <tr><td class="pr-4 py-0.5 text-amber-800">Developer guide</td><td class="font-mono">{{ $base }}/docs</td></tr></table>
                <p class="mt-2 text-xs">Send the secret to the software's developer by a different route from the client id (for example the id by email and the secret by phone or a password manager). @if(!empty($issued['rotated']))The old secret keeps working for {{ \App\Api\ApiCredentials::ROTATION_HOURS }} hours.@endif</p>
                <button type="button" wire:click="$set('issued', null)" class="mt-2 text-xs font-semibold underline">I've copied it</button>
            </div>
        @endif

        @if($tab === 'credentials')
            @if($editing !== null)
                <form wire:submit="save" class="bg-white rounded-xl border border-slate-200 px-5 py-4 space-y-4" data-client-form>
                    <h2 class="text-sm font-bold text-slate-900">{{ $editing ? 'Change credential' : 'New credential' }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-sm text-slate-700">Name<input wire:model="form.name" class="{{ $in }}" placeholder="e.g. QuickBooks sync, Ministry of Health reporting" data-name></label>
                        <label class="text-sm text-slate-700">What it's for (optional)<input wire:model="form.purpose" class="{{ $in }}"></label>
                    </div>
                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-900">What it may read</legend>
                        <p class="text-xs text-slate-500">Tick only what the software needs.</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach($areas as $k => [$label, $desc, $sensitive])
                                <label class="flex gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50">
                                    <input type="checkbox" wire:model.live="form.scopes" value="{{ $k }}" class="mt-0.5 rounded border-slate-300" data-scope="{{ $k }}">
                                    <span><span class="font-medium text-slate-900">{{ $label }}</span>@if($sensitive)<span class="ml-1 rounded bg-red-50 px-1 text-[10px] font-semibold text-red-700">health information</span>@endif
                                        <span class="block text-xs text-slate-500">{{ $desc }}</span></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-semibold text-slate-900">How patients are identified</legend>
                        <p class="text-xs text-slate-500">Applies to every record that belongs to a patient: appointments, visits, results, invoices and payments.</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            @foreach($ident as $k => [$label, $desc])
                                <label class="flex gap-2 rounded-lg border px-3 py-2 text-sm {{ ($form['identity'] ?? '') === $k ? 'border-blue-400 bg-blue-50/50' : 'border-slate-200' }}">
                                    <input type="radio" wire:model.live="form.identity" value="{{ $k }}" class="mt-0.5" data-identity="{{ $k }}">
                                    <span><span class="font-medium text-slate-900">{{ $label }}</span><span class="block text-xs text-slate-500">{{ $desc }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @if(in_array('patients', $form['scopes'] ?? [], true) && ($form['identity'] ?? '') === 'none')<p class="mt-1 text-xs text-amber-700">Sharing the patient list needs "Name and number" or "Full details".</p>@endif
                    </fieldset>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <fieldset>
                            <legend class="text-sm font-semibold text-slate-900">Branches</legend>
                            <p class="text-xs text-slate-500">Leave all unticked for every branch.</p>
                            <div class="mt-1 space-y-1">@foreach($branches as $b)<label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="form.branch_ids" value="{{ $b->id }}" class="rounded border-slate-300"> {{ $b->name }}</label>@endforeach</div>
                        </fieldset>
                        <div>
                            <label class="text-sm font-semibold text-slate-900">IP addresses it may call from
                                <textarea wire:model="form.ips" rows="3" class="{{ $in }} font-mono" placeholder="203.0.113.10&#10;198.51.100.0/24" @disabled($form['any_ip'] ?? false) data-ips></textarea></label>
                            <p class="text-xs text-slate-500">One per line. Ask the developer for their server's fixed address. A range like 198.51.100.0/24 is allowed.</p>
                            <label class="mt-1 flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" wire:model.live="form.any_ip" class="rounded border-slate-300" data-any-ip> Any address (not recommended: anyone who gets the secret could use it)</label>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="text-sm text-slate-700">Expires on<input type="date" wire:model="form.expires_on" min="{{ today()->toDateString() }}" max="{{ today()->addDays(\App\Api\ApiCredentials::MAX_DAYS)->toDateString() }}" class="{{ $in }}"></label>
                        <label class="text-sm text-slate-700">Requests per minute<input type="number" wire:model="form.rate_limit" min="10" max="1200" class="{{ $in }}"></label>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="submit" class="btn btn-primary btn-sm" data-save-client>{{ $editing ? 'Save changes' : 'Create credential' }}</button>
                        <button type="button" wire:click="$set('editing', null)" class="text-sm text-slate-500 hover:underline">Cancel</button>
                    </div>
                </form>
            @else
                <button type="button" wire:click="create" class="btn btn-primary btn-sm" data-new-client>New credential</button>
            @endif

            <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                @if($clients->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-500">No credentials yet. Create one for each piece of software that needs to read from this centre.</p>
                @else
                <ul class="divide-y divide-slate-100" data-clients>
                    @foreach($clients as $c)
                        @php $st = $c->status(); @endphp
                        <li class="px-5 py-3 {{ $st === 'revoked' ? 'opacity-60' : '' }}" wire:key="c-{{ $c->id }}" data-client="{{ $c->client_id }}">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="text-sm">
                                    <p><span class="font-semibold text-slate-900">{{ $c->name }}</span> <span class="ml-1 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $badge[$st] }}">{{ ucfirst($st) }}</span>
                                        @if($st === 'active' && $c->expires_on->lte(today()->addDays(30)))<span class="ml-1 text-xs font-medium text-amber-700">expires {{ $c->expires_on->diffForHumans() }}</span>@endif</p>
                                    @if($c->purpose)<p class="text-xs text-slate-500">{{ $c->purpose }}</p>@endif
                                    <p class="mt-1 text-xs text-slate-600">Reads: {{ collect($c->scopes)->map(fn ($s) => $areas[$s][0] ?? $s)->implode(', ') }} · Patients: {{ $ident[$c->identity][0] ?? $c->identity }}
                                        · {{ $c->branch_ids ? $branches->whereIn('id', $c->branch_ids)->pluck('name')->implode(', ') : 'all branches' }}</p>
                                    <p class="text-xs text-slate-500"><span class="font-mono">{{ $c->client_id }}</span> · secret …{{ $c->secret_hint }} · from {{ in_array('0.0.0.0/0', $c->ip_allowlist ?? [], true) ? 'any address' : implode(', ', $c->ip_allowlist ?? []) }}
                                        · {{ $c->rate_limit }}/min · expires {{ $c->expires_on->format('j M Y') }}</p>
                                    <p class="text-xs text-slate-400">Last used {{ $c->last_used_at ? $c->last_used_at->diffForHumans() . ' from ' . $c->last_used_ip : 'never' }} · created by {{ $c->createdBy?->name }} {{ $c->created_at->format('j M Y') }}
                                        @if($c->previous_secret_until?->isFuture()) · <span class="text-amber-700">old secret works until {{ $c->previous_secret_until->format('j M H:i') }}</span> <button type="button" wire:click="endOld({{ $c->id }})" class="underline">stop it now</button>@endif</p>
                                </div>
                                @if($st !== 'revoked')
                                    <div class="flex flex-wrap gap-3 text-xs">
                                        <button type="button" wire:click="edit({{ $c->id }})" class="text-blue-600 hover:underline">Change</button>
                                        @if($st === 'active')<button type="button" wire:click="rotate({{ $c->id }})" wire:confirm="Make a new secret? The old one keeps working for {{ \App\Api\ApiCredentials::ROTATION_HOURS }} hours." class="text-blue-600 hover:underline" data-rotate>New secret</button>@endif
                                        @if($st !== 'expired')<button type="button" wire:click="toggle({{ $c->id }})" class="text-slate-600 hover:underline">{{ $c->is_active ? 'Pause' : 'Resume' }}</button>@endif
                                        <a href="?tab=activity&logClient={{ $c->id }}" class="text-slate-600 hover:underline">Log</a>
                                        <button type="button" wire:click="revoke({{ $c->id }})" wire:confirm="Revoke {{ $c->name }}? It stops working now and can't be turned back on." class="text-red-600 hover:underline" data-revoke>Revoke</button>
                                    </div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @endif
            </section>
        @endif

        @if($tab === 'activity')
            <div class="flex flex-wrap items-center gap-3">
                <select wire:model.live="logClient" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm"><option value="">All credentials</option>@foreach($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                <select wire:model.live="logOutcome" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm"><option value="">Everything</option><option value="problems">Refused and errors only</option></select>
            </div>
            <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
                <table class="w-full text-sm" data-log>
                    <thead class="bg-slate-50 text-left text-xs text-slate-500"><tr><th class="px-3 py-2 font-medium">When</th><th class="px-3 py-2 font-medium">Credential</th><th class="px-3 py-2 font-medium">Request</th>
                        <th class="px-3 py-2 font-medium">Result</th><th class="px-3 py-2 font-medium">Records</th><th class="px-3 py-2 font-medium">Patients</th><th class="px-3 py-2 font-medium">From</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    @forelse($logs as $l)
                        @php $pc = $l->patient_ids ? count(json_decode($l->patient_ids, true)) : 0; @endphp
                        <tr wire:key="l-{{ $l->id }}">
                            <td class="px-3 py-1.5 whitespace-nowrap text-slate-600">{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('d M H:i:s') }}</td>
                            <td class="px-3 py-1.5">{{ $clients->firstWhere('id', $l->api_client_id)?->name ?? ($l->client_ref ? 'Unknown: ' . $l->client_ref : '—') }}</td>
                            <td class="px-3 py-1.5 font-mono text-xs">{{ $l->method }} {{ $l->path }}@if($l->query)?{{ $l->query }}@endif</td>
                            <td class="px-3 py-1.5"><span class="{{ $l->status >= 400 ? 'text-red-700 font-semibold' : 'text-emerald-700' }}">{{ $l->status }}</span> <span class="text-xs text-slate-500">{{ str_replace('_', ' ', (string) $l->outcome) }}</span></td>
                            <td class="px-3 py-1.5 text-slate-600">{{ $l->records }}</td>
                            <td class="px-3 py-1.5">@if($pc)<button type="button" wire:click="$set('openLog', {{ $openLog === $l->id ? 'null' : $l->id }})" class="text-blue-600 hover:underline">{{ $pc }}</button>@else 0 @endif</td>
                            <td class="px-3 py-1.5 font-mono text-xs text-slate-500">{{ $l->ip }}</td>
                        </tr>
                        @if($openLog === $l->id)
                            <tr><td colspan="7" class="bg-slate-50 px-4 py-2 text-xs text-slate-700">Records of these patients went out: {{ $openPatients->map(fn ($p) => $p->first_name . ' ' . $p->last_name . ' (' . $p->patient_number . ')')->implode(', ') }}</td></tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="px-5 py-8 text-center text-sm text-slate-500">No requests yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if($logs && $logs->hasPages())<div class="px-4 py-2 border-t border-slate-100">{{ $logs->links() }}</div>@endif
            </section>
        @endif

        @if($tab === 'manual')
            @include('livewire.tenant.settings.partials.api-manual')
        @endif
    </div>
</div>
