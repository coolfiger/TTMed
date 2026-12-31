@php
    $in = 'mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none';
    $card = 'bg-white rounded-lg shadow-sm ring-1 ring-slate-200 p-6 space-y-5';
    $lbl = 'block text-sm font-medium text-slate-700';
    $hint = 'mt-1 text-xs text-slate-500';
@endphp
<div class="max-w-4xl space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Platform settings</h1>
        <p class="text-sm text-slate-500 mt-1">Email for the whole system, spam protection on the website forms, and free-trial sign-ups.</p>
    </div>

    @if($saved)<div class="rounded-md bg-green-50 p-4 text-sm text-green-800 ring-1 ring-green-200" data-saved>{{ $saved }}</div>@endif

    {{-- Mail --}}
    <form wire:submit="saveMail" class="{{ $card }}" data-mail-settings>
        <div>
            <h2 class="text-base font-semibold text-slate-900">Outgoing email (SMTP2GO)</h2>
            <p class="{{ $hint }}">Every email TTMed sends goes through this account: sign-up notices, login details, password resets, and every medical centre's appointment reminders and prescriptions. Centres' emails come from the address below with the centre's name as the sender, and replies go to the centre's own email.</p>
        </div>
        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="mailEnabled" class="mt-0.5 rounded border-slate-300">
            <span class="text-sm text-slate-800">Send all email through SMTP2GO
                <span class="block text-xs text-slate-500">While this is off, the mail settings in the server's .env file are used.</span></span>
        </label>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-1"><label class="{{ $lbl }}">SMTP server</label><input wire:model="mailHost" type="text" class="{{ $in }}">@error('mailHost')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lbl }}">Port</label>
                <select wire:model="mailPort" class="{{ $in }} bg-white">
                    @foreach([2525, 587, 8025, 465, 25, 80] as $p)<option value="{{ $p }}">{{ $p }}{{ $p === 2525 ? ' (recommended)' : '' }}</option>@endforeach
                </select>@error('mailPort')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lbl }}">Encryption</label>
                <select wire:model="mailEncryption" class="{{ $in }} bg-white"><option value="tls">TLS</option><option value="ssl">SSL (port 465)</option><option value="none">None</option></select></div>
            <div><label class="{{ $lbl }}">SMTP username</label><input wire:model="mailUsername" type="text" autocomplete="off" class="{{ $in }}">@error('mailUsername')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div class="md:col-span-2"><label class="{{ $lbl }}">SMTP password</label>
                <input wire:model="mailPassword" type="password" autocomplete="new-password" placeholder="{{ $hasMailPassword ? 'Saved. Type a new one to change it.' : '' }}" class="{{ $in }}">
                @error('mailPassword')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="{{ $hint }}">From SMTP2GO → Sending → SMTP Users. Stored encrypted and never shown again.</p></div>
            <div><label class="{{ $lbl }}">From address</label><input wire:model="mailFromAddress" type="email" class="{{ $in }}">@error('mailFromAddress')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lbl }}">From name for TTMed's own mail</label><input wire:model="mailFromName" type="text" class="{{ $in }}"></div>
        </div>
        <p class="{{ $hint }}">The from address's domain (ttmed.app) must be verified in SMTP2GO → Sending → Verified Senders, or SMTP2GO will refuse the mail.</p>
        <div class="flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4">
            <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save mail settings</button>
            <div class="flex items-end gap-2 ml-auto">
                <div><label class="{{ $lbl }}">Send a test to</label><input wire:model="testTo" type="email" class="{{ $in }} w-64"></div>
                <button type="button" wire:click="sendTest" wire:loading.attr="disabled" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    <span wire:loading.remove wire:target="sendTest">Send test</span><span wire:loading wire:target="sendTest">Sending…</span></button>
            </div>
        </div>
        @error('testTo')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
        @if(str_starts_with($mailResult, 'ok:'))<p class="text-sm text-green-700" data-mail-result>{{ substr($mailResult, 3) }}</p>
        @elseif(str_starts_with($mailResult, 'error:'))<p class="text-sm text-red-700" data-mail-result>Not sent: {{ substr($mailResult, 6) }}</p>@endif
    </form>

    {{-- reCAPTCHA --}}
    <form wire:submit="saveRecaptcha" class="{{ $card }}">
        <div>
            <h2 class="text-base font-semibold text-slate-900">Spam protection (Google reCAPTCHA v3)</h2>
            <p class="{{ $hint }}">Protects the free-trial and demo forms on the website. reCAPTCHA v3 is invisible: visitors never see a puzzle. Each submission gets a score from 0 (bot) to 1 (person); anything under the minimum is kept aside as spam. Create the keys at google.com/recaptcha/admin, choose "Score based (v3)" and add the domain ttmed.app.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="md:col-span-2"><label class="{{ $lbl }}">Site key</label><input wire:model="recaptchaSiteKey" type="text" class="{{ $in }} font-mono">@error('recaptchaSiteKey')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lbl }}">Minimum score</label><input wire:model="recaptchaMinScore" type="number" step="0.1" min="0.1" max="0.9" class="{{ $in }}">@error('recaptchaMinScore')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div class="md:col-span-3"><label class="{{ $lbl }}">Secret key</label>
                <input wire:model="recaptchaSecret" type="password" autocomplete="new-password" placeholder="{{ $hasRecaptchaSecret ? 'Saved. Type a new one to change it.' : '' }}" class="{{ $in }} font-mono">
                <p class="{{ $hint }}">Stored encrypted and never shown again.</p></div>
        </div>
        @if(!$recaptchaSiteKey || !$hasRecaptchaSecret)
            <p class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900 ring-1 ring-amber-200">Until both keys are saved, the forms still work and are protected by a hidden trap field and rate limits, but each sign-up is marked "not checked by reCAPTCHA".</p>
        @endif
        <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save reCAPTCHA settings</button>
    </form>

    {{-- Sign-ups --}}
    <form wire:submit="saveApi" class="{{ $card }}" data-api-settings>
        <h2 class="text-base font-semibold text-slate-900">Centre API</h2>
        <p class="mt-1 text-sm text-slate-500">Each centre switches its read-only API on or off, and issues its own credentials. Untick this to stop the API at every centre at once, for example during a security incident. TTMed staff get no access to centres' data through the API.</p>
        <label class="mt-3 flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="apiEnabled" class="rounded border-slate-300"> Allow centres to use the API</label>
        <button type="submit" class="mt-3 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
    </form>

    <form wire:submit="saveSignups" class="{{ $card }}">
        <div>
            <h2 class="text-base font-semibold text-slate-900">Website forms</h2>
            <p class="{{ $hint }}">Where the website's free-trial, book-a-demo and contact forms are sent, and what an approved free trial gets.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="md:col-span-2"><label class="{{ $lbl }}">Send website enquiries to</label>
                <input wire:model="notifyEmails" type="text" placeholder="sales@chakraltd.com, another@example.com" class="{{ $in }}" data-notify-emails>
                @error('notifyEmails')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="{{ $hint }}">Every free-trial sign-up, demo request and contact message is emailed here through SMTP2GO, with the sender as the reply-to address so you can answer directly. Separate several addresses with commas. Left empty, they go to {{ \App\Platform\PlatformMail::DEFAULT_ENQUIRIES }}. Now sending to: {{ implode(', ', $recipients) }}.</p></div>
            <div><label class="{{ $lbl }}">Free trial length (days)</label><input wire:model="trialDays" type="number" min="1" max="365" class="{{ $in }}">@error('trialDays')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lbl }}">Plan for free trials</label>
                <select wire:model="trialPlanId" class="{{ $in }} bg-white"><option value="">Choose when approving</option>@foreach($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
            <div class="md:col-span-2"><label class="{{ $lbl }}">TTMed phone numbers in emails</label><input wire:model="phones" type="text" class="{{ $in }}">
                @error('phones')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="{{ $hint }}">Shown in the thank-you and login-details emails. The website's numbers are set in tools/website/build.py.</p></div>
            <div class="md:col-span-2"><label class="{{ $lbl }}">Website address</label><input wire:model="websiteUrl" type="url" class="{{ $in }}">
                @error('websiteUrl')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <p class="{{ $hint }}">Only forms on this site are accepted, and visitors are sent back here after submitting.</p></div>
        </div>
        <button type="submit" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save sign-up settings</button>
    </form>
</div>
