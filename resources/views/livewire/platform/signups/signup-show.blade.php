@php
    $badge = ['new' => 'bg-blue-50 text-blue-700', 'contacted' => 'bg-amber-50 text-amber-800', 'approved' => 'bg-green-50 text-green-700', 'rejected' => 'bg-slate-100 text-slate-600', 'spam' => 'bg-red-50 text-red-700'];
    $in = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none';
    $rows = [
        'Name' => $req->contact_name, 'Medical centre' => $req->centre_name, 'Role' => $req->job_title, 'Email' => $req->email, 'Phone' => $req->phone,
        'Type of practice' => \App\Models\Platform\SignupRequest::CENTRE_TYPES[$req->centre_type] ?? $req->centre_type,
        'Web address wanted' => $req->subdomain ? $req->subdomain . '.' . $domain : null,
        'Doctors' => $req->doctors, 'Branches' => $req->branches, 'Area' => $req->city, 'Current system' => $req->current_system,
        'Best time to call' => $req->preferred_time, 'Heard about us' => $req->heard_from, 'Message' => $req->message,
    ];
@endphp
<div class="max-w-5xl space-y-5">
    <a href="{{ route('platform.signups.index') }}" class="text-sm text-slate-500 hover:text-slate-800">← All sign-ups</a>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">{{ $req->displayName() }}</h1>
            <p class="text-sm text-slate-500 mt-1">{{ $req->typeLabel() }} · received {{ $req->created_at->format('d M Y \a\t H:i') }}
                · @if($req->captcha_score !== null) reCAPTCHA score {{ number_format($req->captcha_score, 1) }} @else not checked by reCAPTCHA @endif</p>
        </div>
        <span class="rounded-full px-3 py-1 text-sm font-semibold {{ $badge[$req->status] ?? '' }}" data-status>{{ \App\Models\Platform\SignupRequest::STATUSES[$req->status] }}</span>
    </div>

    @if($message)<div class="rounded-md bg-green-50 p-4 text-sm text-green-800 ring-1 ring-green-200" data-message>{{ $message }}</div>@endif
    @if($error)<div class="rounded-md bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200">{{ $error }}</div>@endif
    @if($fallbackPassword)
        <div class="rounded-md bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">Temporary password for <strong>{{ $username }}</strong>: <span class="font-mono">{{ $fallbackPassword }}</span>. It is shown only once and must be changed at first sign-in.</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[1fr_22rem] gap-5">
        <section class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5">
            <dl class="divide-y divide-slate-100 text-sm">
                @foreach($rows as $label => $value)
                    @if($value !== null && $value !== '')
                        <div class="py-2 grid grid-cols-3 gap-3"><dt class="text-slate-500">{{ $label }}</dt><dd class="col-span-2 text-slate-900 whitespace-pre-line">{{ $value }}</dd></div>
                    @endif
                @endforeach
            </dl>
            <div class="mt-4 flex flex-wrap gap-2 text-sm">
                <a href="mailto:{{ $req->email }}" class="rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50">Email</a>
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $req->phone) }}" class="rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50">Call</a>
            </div>
            <form wire:submit="saveNotes" class="mt-5 border-t border-slate-100 pt-4">
                <label class="block text-sm font-medium text-slate-700">Notes for the team</label>
                <textarea wire:model="notes" rows="3" class="{{ $in }}"></textarea>
                <button type="submit" class="mt-2 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">Save notes</button>
            </form>
            @if($req->handler)<p class="mt-3 text-xs text-slate-500">Last handled by {{ $req->handler->name }} on {{ $req->handled_at?->format('d M Y H:i') }}.</p>@endif
        </section>

        <aside class="space-y-4">
            @if($req->status === 'approved' && $req->tenant)
                <div class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 text-sm">
                    <p class="font-semibold text-slate-900">Centre created</p>
                    <p class="mt-1 text-slate-600">{{ $req->tenant->code }}.{{ $domain }}</p>
                    <a href="{{ route('platform.tenants.show', $req->tenant->uuid) }}" class="mt-3 inline-block font-medium text-blue-600 hover:underline">Open the medical centre →</a>
                </div>
            @else
                @if($canApprove && $req->centre_name)
                <form wire:submit="approve" class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 space-y-3" data-approve>
                    <p class="font-semibold text-slate-900">Approve free trial</p>
                    <p class="text-xs text-slate-500">Creates the medical centre, a login for {{ $req->contact_name }} as centre administrator, and a trial subscription, then emails the login details to {{ $req->email }}.</p>
                    <div><label class="block text-xs font-medium text-slate-600">Web address</label>
                        <div class="mt-1 flex items-center"><input wire:model="code" type="text" maxlength="20" class="w-full rounded-l-md border border-slate-300 px-3 py-2 text-sm"><span class="rounded-r-md border border-l-0 border-slate-300 bg-slate-50 px-2 py-2 text-xs text-slate-500">.{{ $domain }}</span></div>
                        @error('code')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    <div><label class="block text-xs font-medium text-slate-600">Admin username</label><input wire:model="username" type="text" class="{{ $in }}">@error('username')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="block text-xs font-medium text-slate-600">Plan</label><select wire:model="planId" class="{{ $in }} bg-white">@foreach($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>@error('planId')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label class="block text-xs font-medium text-slate-600">Trial days</label><input wire:model="days" type="number" min="1" max="365" class="{{ $in }}">@error('days')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    </div>
                    <button type="submit" wire:loading.attr="disabled" wire:confirm="Create {{ $req->centre_name }} and email the login details to {{ $req->email }}?" class="w-full rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        <span wire:loading.remove wire:target="approve">Approve and create centre</span><span wire:loading wire:target="approve">Creating the centre… (up to a minute)</span></button>
                </form>
                @endif
                <div class="bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-5 space-y-2 text-sm">
                    <p class="font-semibold text-slate-900">Other actions</p>
                    @if($req->status === 'spam')
                        <button type="button" wire:click="setStatus('new')" class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50">Not spam: move to waiting</button>
                    @else
                        @if($req->status !== 'contacted')<button type="button" wire:click="setStatus('contacted')" class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50">Mark as contacted</button>@endif
                        @if($req->status !== 'rejected')<button type="button" wire:click="setStatus('rejected')" wire:confirm="Decline this request? No email is sent." class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-slate-700 hover:bg-slate-50">Decline</button>@endif
                        <button type="button" wire:click="setStatus('spam')" class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-red-700 hover:bg-red-50">Mark as spam</button>
                    @endif
                </div>
            @endif
        </aside>
    </div>
</div>
