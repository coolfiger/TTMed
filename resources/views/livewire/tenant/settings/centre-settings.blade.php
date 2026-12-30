<div class="max-w-3xl">
    @if(session('message'))
        <div class="mb-4 rounded-md bg-green-50 p-4 text-sm text-green-800 ring-1 ring-green-200">{{ session('message') }}</div>
    @endif

    {{-- Tab navigation --}}
    <div class="flex border-b border-slate-200 mb-6 gap-1">
        @foreach(['general' => 'General', 'email' => 'Email', 'branding' => 'Branding', 'security' => 'Sign-in security', 'queue_screen' => 'Queue Screen', 'backups' => 'Backups'] as $tab => $label)
        <button wire:click="$set('activeTab', '{{ $tab }}')"
            class="px-4 py-2 text-sm font-medium rounded-t-md -mb-px
                {{ $activeTab === $tab
                    ? 'bg-white border border-b-white border-slate-200 text-blue-700'
                    : 'text-slate-500 hover:text-slate-800' }}">
            {{ $label }}
        </button>
        @endforeach
    </div>

    {{-- General settings --}}
    @if($activeTab === 'general')
    <form wire:submit="saveGeneral" class="space-y-5 bg-white rounded-lg border border-slate-200 p-6">
        <div class="grid grid-cols-2 gap-5">
            <div class="col-span-2">
                <label class="block text-sm font-medium text-slate-700">Medical Centre Name</label>
                <input wire:model="centreName" type="text"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('centreName') border-red-500 @enderror">
                @error('centreName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="col-span-2">
                <label class="block text-sm font-medium text-slate-700">Address</label>
                <textarea wire:model="centreAddress" rows="2"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none"></textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Phone</label>
                <input wire:model="centrePhone" type="text"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Email</label>
                <input wire:model="centreEmail" type="email"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('centreEmail') border-red-500 @enderror">
                @error('centreEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="col-span-2">
                <label class="block text-sm font-medium text-slate-700">Website</label>
                <input wire:model="centreWebsite" type="url"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Timezone</label>
                <select wire:model="timezone"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    @foreach($timezones as $tz)
                    <option value="{{ $tz }}" @selected($timezone === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
                @error('timezone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Currency</label>
                <select wire:model="currency"
                    class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    <option value="TTD">TTD — Trinidad and Tobago Dollar</option>
                    <option value="USD">USD — US Dollar</option>
                    <option value="BBD">BBD — Barbados Dollar</option>
                </select>
            </div>
        </div>

        <div class="border-t border-slate-100 pt-5">
            <h3 class="text-sm font-semibold text-slate-800 mb-4">Tax Settings</h3>
            <div class="grid grid-cols-2 gap-5">
                <div class="flex items-center gap-2 col-span-2">
                    <input wire:model="taxEnabled" id="taxEnabled" type="checkbox" class="rounded border-slate-300 text-blue-600">
                    <label for="taxEnabled" class="text-sm text-slate-700">Enable tax on services</label>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Tax Label</label>
                    <input wire:model="taxLabel" type="text" placeholder="VAT"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">Default Tax Rate (%)</label>
                    <input wire:model="taxRate" type="number" step="0.01" min="0" max="100"
                        class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none @error('taxRate') border-red-500 @enderror">
                    @error('taxRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Clinical: Blood Glucose Unit --}}
        <div class="bg-white rounded-lg border border-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-700 mb-4">Clinical Settings</h3>
            <div class="max-w-sm">
                <label class="block text-sm font-medium text-slate-700 mb-1">Blood Glucose Unit</label>
                <p class="text-xs text-slate-500 mb-2">Select the unit your testing equipment uses. This applies to all vitals entry across the system.</p>
                <select wire:model="bloodGlucoseUnit"
                        class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    <option value="mmol_l">mmol/L — Millimoles per Litre (UK, Caribbean, Canada, Australia)</option>
                    <option value="mg_dl">mg/dL — Milligrams per Decilitre (USA)</option>
                </select>
                @error('bloodGlucoseUnit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <button type="submit"
            class="rounded-md bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">
            Save General Settings
        </button>
    </form>
    @endif

    {{-- Email --}}
    @if($activeTab === 'email')
    <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-5">
        <div>
            <h3 class="text-sm font-semibold text-slate-800">How your emails are sent</h3>
            <p class="text-sm text-slate-600 mt-1">Appointment reminders, prescriptions and other emails to your patients are sent by TTMed from <span class="font-mono">noreply@ttmed.app</span>, with <strong>{{ $centreName ?: 'your centre name' }}</strong> as the sender name. When a patient replies, the reply goes to {!! $centreEmail ? '<strong>' . e($centreEmail) . '</strong>' : 'your centre email' !!}.</p>
            <p class="text-xs text-slate-500 mt-2">Change the sender name and reply address on the General tab (Centre name and Email). There is nothing else to set up: TTMed looks after the mail server.</p>
        </div>
        <div class="border-t border-slate-100 pt-5">
            <label class="block text-sm font-medium text-slate-700">Send a test email</label>
            <div class="mt-1 flex flex-wrap items-center gap-3">
                <input wire:model="testEmailTo" type="email" placeholder="you@example.com" class="w-72 rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none">
                <button type="button" wire:click="sendTestEmail" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Send test</button>
            </div>
            @error('testEmailTo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            @if($testEmailStatus === 'success')<p class="mt-2 text-sm text-emerald-700">Test email sent. Check the inbox (and spam folder).</p>
            @elseif(str_starts_with((string) $testEmailStatus, 'error:'))<p class="mt-2 text-sm text-red-700">{{ substr($testEmailStatus, 6) }}</p>@endif
        </div>
    </div>

    <form wire:submit="saveCheckoutEmail" class="mt-6 bg-white rounded-lg border border-slate-200 p-6 space-y-4" data-checkout-email-settings>
        <div>
            <h3 class="text-sm font-semibold text-slate-800">Thank-you email after checkout</h3>
            <p class="text-xs text-slate-500 mt-1">When a patient with an email on file is checked out, they get a thank-you from your centre with their next appointment (or when the doctor wants to see them again), what they paid, and the doctor's recommendations. Patients without an email get nothing. It is sent once per visit.</p>
        </div>
        @if(session('checkout_email_saved'))<p class="text-sm text-emerald-700">{{ session('checkout_email_saved') }}</p>@endif
        <label class="flex items-start gap-2 text-sm text-slate-800"><input type="checkbox" wire:model.live="checkoutThanks" class="mt-0.5 rounded border-slate-300"> Send the thank-you email</label>
        <div class="pl-6 space-y-2 {{ $checkoutThanks ? '' : 'opacity-50' }}">
            <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="checkoutInvoice" @disabled(!$checkoutThanks) class="mt-0.5 rounded border-slate-300"> Attach the invoice (PDF)</label>
            <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="checkoutPrescription" @disabled(!$checkoutThanks) class="mt-0.5 rounded border-slate-300"> Attach the prescription (PDF) and list the medicines in the email</label>
            <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="checkoutInstructions" @disabled(!$checkoutThanks) class="mt-0.5 rounded border-slate-300"> Include the doctor's care instructions</label>
            <label class="block text-sm text-slate-700 pt-1">Your own message (optional)
                <textarea wire:model="checkoutMessage" rows="2" maxlength="1000" @disabled(!$checkoutThanks) placeholder="e.g. Our pharmacy is open until 8 pm on weekdays." class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"></textarea></label>
        </div>
        <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
    </form>
    @endif

    {{-- Branding --}}
    @if($activeTab === 'branding')
    @php
        $brand = app(\App\Branding\Branding::class);
        $logoUrl = $hasLogo ? route('tenant.branding.logo', ['type' => 'logo']) . '?v=' . (int) app(\App\Services\CentreSettingsService::class)->get('branding.logo_version', 1) : null;
    @endphp
    <div class="space-y-6" data-branding>
        @if(session('branding_saved'))
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2 text-sm text-emerald-700">{{ session('branding_saved') }}</div>
        @endif
        @if($brandingError)<div class="bg-red-50 border border-red-200 rounded-xl px-4 py-2 text-sm text-red-700" data-branding-error>{{ $brandingError }}</div>@endif
        @error('logoFile')<div class="bg-red-50 border border-red-200 rounded-xl px-4 py-2 text-sm text-red-700">{{ $message }}</div>@enderror

        <div class="bg-white rounded-lg border border-slate-200 p-6 space-y-5">
            <div>
                <h3 class="text-sm font-semibold text-slate-800">Your logo (white label)</h3>
                <p class="text-xs text-slate-500 mt-1">Show your centre's logo instead of TTMed's on your sign-in pages, at the top of the menu, on the browser tab and on printed documents. The change is immediate for everyone at your centre. Other centres are not affected.</p>
            </div>

            <label class="flex items-start gap-3 {{ $hasLogo ? 'cursor-pointer' : 'opacity-60' }}">
                <input type="checkbox" wire:model.live="customLogo" @disabled(!$hasLogo) class="mt-0.5 rounded border-slate-300" data-custom-logo>
                <span class="text-sm text-slate-800">Use our own logo
                    <span class="block text-xs text-slate-500">{{ $hasLogo ? 'Untick to go back to the TTMed logo. Your logo is kept.' : 'Upload a logo first.' }}</span></span>
            </label>

            <div class="flex flex-wrap items-center gap-4">
                <label class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                    <input type="file" wire:model="logoFile" accept="image/png,image/jpeg,image/webp" class="sr-only" data-logo-file>
                    <span wire:loading.remove wire:target="logoFile">{{ $hasLogo ? 'Replace logo' : 'Upload logo' }}</span>
                    <span wire:loading wire:target="logoFile">Preparing your logo…</span>
                </label>
                @if($hasLogo)
                    <button type="button" wire:click="removeLogo" wire:confirm="Remove your logo and go back to TTMed's?" class="text-sm text-red-600 hover:text-red-800">Remove logo</button>
                @endif
            </div>
            <p class="text-xs text-slate-500">PNG, JPG or WebP, up to 4 MB. A wide logo on a transparent or white background works best. TTMed trims empty space around it and makes a copy sized for printed documents and a small one for the browser tab; your original file is not changed.</p>

            {{-- Preview --}}
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400 mb-2">How it will look{{ $customLogo ? '' : ' (TTMed logo shown now)' }}</p>
                @php $show = $customLogo && $logoUrl; @endphp
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="rounded-lg border border-slate-200 overflow-hidden">
                        <p class="px-3 py-1.5 text-[11px] font-medium text-slate-500 bg-slate-50 border-b border-slate-200">Top of the menu</p>
                        <div class="bg-slate-900 p-3"><div class="bg-white rounded-md px-3 py-2 flex items-center h-12">
                            <img src="{{ $show ? $logoUrl : $brand->ttmed('wordmark') }}" alt="" class="max-h-8 max-w-full object-contain" data-preview-menu>
                        </div></div>
                    </div>
                    <div class="rounded-lg border border-slate-200 overflow-hidden">
                        <p class="px-3 py-1.5 text-[11px] font-medium text-slate-500 bg-slate-50 border-b border-slate-200">Sign-in page</p>
                        <div class="bg-slate-50 p-4 flex flex-col items-center gap-2 relative h-[104px] justify-center">
                            <img src="{{ $show ? $logoUrl : $brand->ttmed('logo') }}" alt="" class="max-h-14 max-w-[80%] object-contain">
                            @if($show)<span class="absolute bottom-1 right-2 text-[9px] text-slate-400">Powered by TTMed</span>@endif
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 overflow-hidden">
                        <p class="px-3 py-1.5 text-[11px] font-medium text-slate-500 bg-slate-50 border-b border-slate-200">Printed documents</p>
                        <div class="bg-white p-4 h-[104px]">
                            @if($show)
                                <img src="{{ route('tenant.branding.logo', ['type' => 'document']) }}?v={{ (int) app(\App\Services\CentreSettingsService::class)->get('branding.logo_version', 1) }}" alt="" class="max-h-10 max-w-[60%] object-contain">
                            @endif
                            <p class="text-xs font-bold text-blue-800 mt-1">{{ $centreName ?: $brand->centreName() }}</p>
                            <div class="mt-1 border-b-2 border-blue-800"></div>
                            @unless($show)<p class="text-[10px] text-slate-400 mt-1">No logo on documents while TTMed's logo is in use.</p>@endunless
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Sign-in security --}}
    @if($activeTab === 'security')
    <div class="space-y-6" data-security-settings>
        @if(session('security_saved'))<div class="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2 text-sm text-emerald-700">{{ session('security_saved') }}</div>@endif
        <form wire:submit="saveSecurity" class="bg-white rounded-lg border border-slate-200 p-6 space-y-5">
            <div>
                <h3 class="text-sm font-semibold text-slate-800">Failed sign-ins</h3>
                <p class="text-xs text-slate-500 mt-1">After this many wrong passwords (or wrong two-step codes) for a username, that account is locked, from every computer, for the time below. The same happens for usernames that don't exist, so the page never reveals who has an account. Anyone can be unlocked early below.</p>
            </div>
            <div class="flex flex-wrap items-end gap-6">
                <label class="text-sm text-slate-700">Attempts allowed
                    <input type="number" wire:model="maxAttempts" min="3" max="10" class="mt-1 block w-24 rounded-md border border-slate-300 px-3 py-2 text-sm" data-max-attempts></label>
                <label class="text-sm text-slate-700">Lock for (minutes)
                    <input type="number" wire:model="lockMinutes" min="1" max="60" class="mt-1 block w-24 rounded-md border border-slate-300 px-3 py-2 text-sm" data-lock-minutes></label>
            </div>
            @error('maxAttempts')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            @error('lockMinutes')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <label class="flex items-start gap-2 text-sm text-slate-800"><input type="checkbox" wire:model="loginRecaptcha" class="mt-0.5 rounded border-slate-300">
                <span>Protect the sign-in and forgot-password pages with Google reCAPTCHA
                    <span class="block text-xs text-slate-500">Invisible: staff never see a puzzle. Sign-ins that look automated are refused.@unless($recaptchaReady) TTMed hasn't set up reCAPTCHA yet, so this has no effect until it does.@endunless</span></span></label>
            <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
        </form>

        <div class="bg-white rounded-lg border border-slate-200 p-6">
            <h3 class="text-sm font-semibold text-slate-800">Locked accounts</h3>
            @if($lockedUsers->isEmpty())
                <p class="text-sm text-slate-500 mt-2">Nobody is locked out right now.</p>
            @else
                <ul class="mt-3 divide-y divide-slate-100">
                    @foreach($lockedUsers as $u)
                        <li class="py-2 flex items-center justify-between gap-3 text-sm" wire:key="lk-{{ $u->id }}">
                            <span><span class="font-medium text-slate-800">{{ $u->name }}</span> <span class="text-slate-500">({{ $u->username }}) · unlocks at {{ $u->locked_until->format('g:i A') }}</span></span>
                            <button type="button" wire:click="unlockUser({{ $u->id }})" class="rounded-md border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-50">Unlock now</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
    @endif

    {{-- Backups --}}
    @if($activeTab === 'backups')
    <div class="space-y-6">

        {{-- Schedule --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6">
            <h3 class="text-sm font-semibold text-slate-800 mb-4">Automatic Backup Schedule</h3>
            <form wire:submit="saveBackupSchedule" class="space-y-4">
                <div class="grid grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Frequency</label>
                        <select wire:model.live="backupFrequency"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="disabled">Disabled</option>
                        </select>
                    </div>
                    @if($backupFrequency !== 'disabled')
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Hour (server time)</label>
                        <select wire:model="backupHour"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                            @for($h = 0; $h < 24; $h++)
                            <option value="{{ $h }}" @selected($backupHour === $h)>{{ str_pad($h, 2, '0', STR_PAD_LEFT) }}:00</option>
                            @endfor
                        </select>
                    </div>
                    @if($backupFrequency === 'weekly')
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Day of week</label>
                        <select wire:model="backupDay"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                            @foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $i => $day)
                            <option value="{{ $i }}" @selected($backupDay === $i)>{{ $day }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Keep last N backups</label>
                        <input wire:model="backupRetain" type="number" min="1" max="30"
                            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none">
                    </div>
                    @endif
                </div>
                <button type="submit"
                    class="rounded-md bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-500">
                    Save Schedule
                </button>
            </form>
        </div>

        {{-- Manual backup --}}
        <div class="bg-white rounded-lg border border-slate-200 p-6">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-slate-800">Back Up Now</h3>
                    @if($backupLastRun)
                        <p class="text-xs text-slate-500 mt-0.5">Last backup: {{ $backupLastRun->diffForHumans() }}</p>
                    @else
                        <p class="text-xs text-slate-500 mt-0.5">No backup has been run yet.</p>
                    @endif
                </div>
                <button wire:click="triggerBackup"
                    wire:loading.attr="disabled"
                    wire:target="triggerBackup"
                    wire:loading.class="opacity-60 cursor-not-allowed"
                    class="rounded-md bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">
                    <span wire:loading.remove wire:target="triggerBackup">Start Backup</span>
                    <span wire:loading wire:target="triggerBackup">Queuing…</span>
                </button>
            </div>
            @if($backupStatus === 'queued')
                <p class="mt-3 text-sm text-green-700 bg-green-50 rounded-md px-3 py-2">
                    Backup has been queued and will run shortly.
                </p>
            @endif
        </div>

        {{-- Backup file list --}}
        @if(count($backups) > 0)
        <div class="bg-white rounded-lg border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h3 class="text-sm font-semibold text-slate-800">Existing Backups</h3>
            </div>
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">File</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Size</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Created</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($backups as $backup)
                    <tr class="hover:bg-slate-50">
                        <td class="px-6 py-3 font-mono text-xs text-slate-700">{{ $backup['name'] }}</td>
                        <td class="px-6 py-3 text-slate-600">{{ $backup['size'] }}</td>
                        <td class="px-6 py-3 text-slate-600">{{ $backup['created_at'] }}</td>
                        <td class="px-6 py-3 text-right">
                            <a href="{{ route('tenant.settings.backup.download', $backup['name']) }}"
                               class="text-blue-600 hover:underline text-xs font-medium">
                                Download
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="bg-white rounded-lg border border-slate-200 p-6 text-sm text-slate-500">
            No backup files found yet.
        </div>
    @endif

    </div>
    @endif

    {{-- Queue Screen --}}
    @if($activeTab === 'queue_screen')
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200">
            <p class="text-sm font-semibold text-slate-700">Queue Screen</p>
            <p class="text-xs text-slate-500 mt-0.5">Settings for the waiting room display screen.</p>
        </div>
        <div class="p-5 space-y-5">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Clock Timezone</label>
                <select wire:model="queueScreenTimezone" class="max-w-xs">
                    @foreach($timezones as $tz)
                        <option value="{{ $tz }}" @selected($queueScreenTimezone === $tz)>{{ $tz }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-slate-500">The timezone the clock on the waiting room screen will show.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">News Ticker RSS Feed URL</label>
                <input wire:model="queueScreenRssUrl" type="url"
                       placeholder="https://tt.loopnews.com/rss.xml"
                       class="w-full max-w-xl">
                <p class="mt-1.5 text-xs text-slate-500">Paste any valid RSS feed URL. The queue screen scrolls headlines from this feed. Leave blank to use the default (Loop TT) or disable the ticker entirely.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Call Display Duration (seconds)</label>
                <input wire:model="queueScreenCallSeconds" type="number" min="5" max="120" step="1"
                       class="w-32">
                <p class="mt-1.5 text-xs text-slate-500">How long a patient's name stays on the "Now Calling" screen before moving to Last Called. Min 5s, max 120s. Default is 15.</p>
            </div>
            <div class="pt-1">
                <button wire:click="saveQueueScreen"
                        wire:loading.attr="disabled"
                        wire:loading.class="opacity-50 cursor-not-allowed"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition">
                    Save
                </button>
                @if(session('message') && $activeTab === 'queue_screen')
                    <span class="ml-3 text-sm text-green-600">Saved.</span>
                @endif
            </div>
        </div>
    </div>
    @endif

</div>
