<article class="bg-white rounded-xl border border-slate-200 px-6 py-5 text-sm leading-relaxed text-slate-700 space-y-4 max-w-4xl" data-manual>
    <h2 class="text-base font-bold text-slate-900">API access: manual for administrators</h2>
    <p>The API lets other software, such as an accounting package, an insurer's system, a reporting tool or a patient app, read information from this centre automatically. It is read only: nothing can be added, changed or deleted through it. You decide, for each piece of software, exactly what it may read, and you can stop it at any time.</p>

    <h3 class="font-semibold text-slate-900">1. Before you start</h3>
    <p>Only share what the software truly needs, and only with a company you have an agreement with about how they protect patient information. Once data leaves TTMed, it is in their care. Under Trinidad and Tobago's data protection law you remain responsible for having a good reason to share it.</p>
    <p>Ask the software's developer for three things: what information they need, the fixed IP address of the server that will call TTMed, and the person to contact about a security problem.</p>

    <h3 class="font-semibold text-slate-900">2. Switch the API on</h3>
    <p>Tick "API switched on" at the top of this page and save. While it's off, every request is refused, whatever credentials exist. Switching it off is the quickest way to stop all sharing at once.</p>

    <h3 class="font-semibold text-slate-900">3. Create a credential</h3>
    <p>Create one credential for each piece of software, never one shared between several, so you can see and stop each separately. Click <strong>New credential</strong> and choose:</p>
    <ul class="list-disc pl-5 space-y-1">
        <li><strong>What it may read.</strong> Tick only the areas needed. An accounting package needs Billing and perhaps Centre reference lists; a booking app needs Appointments; a lab reporting tool needs Lab results. Areas marked "health information" are the most sensitive. Note that invoice lines name the services given, which can reveal a condition.</li>
        <li><strong>How patients are identified.</strong> <em>Anonymous</em> shows each patient only as a meaningless code, which is enough for statistics and most accounting. <em>Name and number</em> adds name, patient number, date of birth and sex. <em>Full details</em> adds phone, email, address, ID number and insurance. Choose the lowest level that works.</li>
        <li><strong>Branches.</strong> Limit it to some branches if it only serves them.</li>
        <li><strong>IP addresses.</strong> Enter the developer's server address. Requests from anywhere else are refused, even with the right secret. Avoid "Any address".</li>
        <li><strong>Expiry.</strong> At most two years. Pick the end of your agreement with the company. You'll see a warning here 30 days before.</li>
        <li><strong>Requests per minute.</strong> 120 is plenty for most software.</li>
    </ul>
    <p>When you save, the <strong>client id</strong> and <strong>secret</strong> are shown once. Send them to the developer separately: for example the id by email and the secret by phone or through a password manager. Never send both in one email. TTMed can't show the secret again; if it's lost, make a new one.</p>

    <h3 class="font-semibold text-slate-900">4. Give the developer the guide</h3>
    <p>The developer guide at <a href="{{ $base }}/docs" target="_blank" class="text-blue-600 underline">{{ $base }}/docs</a> explains everything they need, with examples in several programming languages. It contains no patient information or secrets, so it can be shared freely.</p>

    <h3 class="font-semibold text-slate-900">5. Change, rotate, pause or revoke</h3>
    <ul class="list-disc pl-5 space-y-1">
        <li><strong>Change</strong>: edit what it may read, the identity level, branches, addresses, expiry or limit. The change applies immediately.</li>
        <li><strong>New secret</strong>: do this once a year, when someone with the secret leaves the developer's company, or if it may have leaked. The old secret keeps working for {{ \App\Api\ApiCredentials::ROTATION_HOURS }} hours so the software can switch without stopping; if it leaked, click "stop it now" to end the old one at once.</li>
        <li><strong>Pause</strong>: stops it immediately but keeps it, for example while you check something. Resume when ready.</li>
        <li><strong>Revoke</strong>: stops it for good. Do this when you stop working with the company. It can't be undone; create a new credential if needed later.</li>
    </ul>

    <h3 class="font-semibold text-slate-900">6. Patients who don't want to be shared</h3>
    <p>On a patient's page, untick <strong>Share with other software</strong>. That patient, and every appointment, visit, result, invoice and payment of theirs, is then left out of the API for every credential. The count at the top of this page shows how many patients have opted out.</p>

    <h3 class="font-semibold text-slate-900">7. Check the request log</h3>
    <p>The <strong>Request log</strong> lists every request: when, which credential, what it asked for, whether it was allowed, how many records went out, which patients' records went out (click the number), and the address it came from. Look at it regularly. Refused requests from unknown addresses, wrong secrets or areas a credential may not read can mean someone is trying to get in: if you see them, give the credential a new secret and contact the developer. Entries are kept for the number of days you set at the top.</p>

    <h3 class="font-semibold text-slate-900">8. How it is protected</h3>
    <ul class="list-disc pl-5 space-y-1">
        <li>Credentials belong to this centre only and can't reach any other centre's information.</li>
        <li>Secrets are stored scrambled, so not even TTMed staff can read them. Software exchanges the secret for a pass that lasts 15 minutes.</li>
        <li>Ten wrong secrets in 15 minutes lock the credential for 15 minutes.</li>
        <li>Everything travels encrypted over https.</li>
        <li>TTMed's own staff get no access to your patients' information through the API.</li>
        <li>Every change to a credential is recorded in the centre's audit log.</li>
    </ul>
</article>
