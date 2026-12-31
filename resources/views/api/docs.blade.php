@php
    $areas = \App\Api\ApiScopes::AREAS;
    $ident = \App\Api\ApiScopes::IDENTITY;
    $schemas = $spec['components']['schemas'];
    $typeOf = function ($p) { if (isset($p['$ref'])) return basename($p['$ref']); $t = $p['type'] ?? (isset($p['const']) ? 'string' : (isset($p['enum']) ? 'string' : 'object')); $t = is_array($t) ? implode(' | ', $t) : $t; if (($p['format'] ?? '') !== '') $t .= ' (' . $p['format'] . ')'; if (isset($p['enum'])) $t .= ': ' . implode(', ', array_filter($p['enum'])); if (isset($p['const'])) $t .= ': ' . $p['const']; return $t; };
    $toc = ['start' => 'Quick start', 'auth' => 'Authentication', 'areas' => 'What a credential can read', 'identity' => 'How patients are identified', 'endpoints' => 'Endpoints', 'paging' => 'Paging and syncing', 'formats' => 'Dates, money and phone numbers', 'errors' => 'Errors', 'limits' => 'Limits and lockouts', 'security' => 'Security rules for your software', 'examples' => 'Code examples', 'versions' => 'Versions and changes'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>TTMed API · developer guide</title>
    @vite(['resources/css/app.css'])
    <style>
        .doc h2 { font-size: 1.25rem; font-weight: 700; color: #0f172a; margin: 2.5rem 0 .75rem; padding-top: .5rem; border-top: 1px solid #e2e8f0; }
        .doc h3 { font-size: 1rem; font-weight: 700; color: #0f172a; margin: 1.5rem 0 .5rem; }
        .doc p, .doc li { font-size: .9rem; line-height: 1.6; color: #334155; }
        .doc ul { list-style: disc; padding-left: 1.25rem; margin: .5rem 0; }
        .doc ol { list-style: decimal; padding-left: 1.25rem; margin: .5rem 0; }
        .doc code { font-size: .8rem; background: #f1f5f9; padding: .05rem .3rem; border-radius: .25rem; color: #0f172a; }
        .doc pre { background: #0f172a; color: #e2e8f0; padding: 1rem; border-radius: .5rem; overflow-x: auto; font-size: .78rem; line-height: 1.5; margin: .75rem 0; }
        .doc pre code { background: none; color: inherit; padding: 0; }
        .doc table { width: 100%; border-collapse: collapse; margin: .75rem 0; font-size: .82rem; }
        .doc th { text-align: left; background: #f8fafc; color: #475569; font-weight: 600; padding: .4rem .6rem; border-bottom: 1px solid #e2e8f0; }
        .doc td { padding: .4rem .6rem; border-bottom: 1px solid #f1f5f9; vertical-align: top; color: #334155; }
        .tag { display: inline-block; font-size: .7rem; font-weight: 700; padding: .05rem .4rem; border-radius: .25rem; }
    </style>
</head>
<body class="bg-white">
<div class="max-w-6xl mx-auto px-6 py-8 flex gap-10">
    <nav class="hidden lg:block w-56 shrink-0 sticky top-6 self-start text-sm">
        <img src="{{ app(\App\Branding\Branding::class)->ttmed('logo') }}" alt="TTMed" class="h-8">
        <p class="mt-3 font-bold text-slate-900">TTMed API</p>
        <p class="text-xs text-slate-500">Version 1 · read only</p>
        <ul class="mt-4 space-y-1.5">
            @foreach($toc as $id => $label)<li><a href="#{{ $id }}" class="text-slate-600 hover:text-blue-700">{{ $label }}</a></li>@endforeach
        </ul>
        <a href="{{ $base }}/openapi.json" class="mt-5 inline-block rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white">OpenAPI file</a>
    </nav>

    <main class="doc flex-1 min-w-0">
        <h1 class="text-2xl font-bold text-slate-900">TTMed API developer guide</h1>
        <p class="mt-2">This API gives your software read-only access to the records of <strong>{{ $centre }}</strong>. Nothing can be changed through it. The centre decides what your credential may read, how patients are identified, which addresses you may call from, and for how long. They can pause or revoke it at any time.</p>
        <p>Base address: <code>{{ $base }}</code>. Every centre has its own address, and a credential only works at the centre that issued it.</p>
        <p>The machine-readable description is at <a href="{{ $base }}/openapi.json" class="text-blue-700 underline">{{ $base }}/openapi.json</a> (OpenAPI 3.1). Import it into Postman or Insomnia, or generate a client with OpenAPI Generator for almost any language.</p>

        <h2 id="start">Quick start</h2>
        <ol>
            <li>Ask the centre's administrator for a credential. They create it under Settings → API Access and give you a <strong>client id</strong> (<code>ttm_cl_…</code>) and a <strong>client secret</strong> (<code>ttm_sk_…</code>). Give them the IP address your server calls from.</li>
            <li>Exchange them for an access token:
<pre><code>curl -s -u "ttm_cl_yourclientid:ttm_sk_yoursecret" \
  -d grant_type=client_credentials \
  {{ $base }}/oauth/token</code></pre>
<pre><code>{ "access_token": "ttm_at_…", "token_type": "Bearer", "expires_in": 900, "scope": "appointments billing" }</code></pre></li>
            <li>Call the API with the token:
<pre><code>curl -s -H "Authorization: Bearer ttm_at_…" "{{ $base }}/appointments?from=2026-12-01&limit=50"</code></pre></li>
            <li>Check what your credential can do at any time with <code>GET /me</code>.</li>
        </ol>

        <h2 id="auth">Authentication</h2>
        <p>The API uses <strong>OAuth 2.0 client credentials</strong> (RFC 6749, section 4.4), which every major language and integration tool supports.</p>
        <ul>
            <li><code>POST /oauth/token</code> with <code>grant_type=client_credentials</code>. Send the client id and secret with HTTP Basic authentication (recommended), or as <code>client_id</code> and <code>client_secret</code> in a form-encoded body. Never put them in the address.</li>
            <li>The token lasts <strong>15 minutes</strong> (<code>expires_in</code> is in seconds). Reuse it until it expires, then request another. Don't request a token for every call.</li>
            <li>Send it on every request: <code>Authorization: Bearer ttm_at_…</code>.</li>
            <li><code>POST /oauth/revoke</code> with the token ends it early, for example when your software shuts down.</li>
            <li>When the centre gives you a new secret, the old one keeps working for 24 hours so you can switch over without stopping.</li>
            <li>If the centre changes what your credential may read, or pauses it, existing tokens stop working at once. Request a new token.</li>
            <li>Everything must be over https. Plain http is refused.</li>
        </ul>

        <h2 id="areas">What a credential can read</h2>
        <p>The centre ticks the areas your credential may read. Calling an endpoint outside them returns <code>403 insufficient_scope</code>. The <code>scope</code> in the token response, and <code>GET /me</code>, list them.</p>
        <table><thead><tr><th>Scope</th><th>Area</th><th>Includes</th><th>Endpoints</th></tr></thead><tbody>
            @php $byScope = []; foreach ($spec['paths'] as $path => $ops) foreach ($ops as $op) foreach ($op['security'] ?? [] as $s) foreach (($s['bearer'] ?? []) as $sc) $byScope[$sc][] = $path; @endphp
            @foreach($areas as $k => [$label, $desc])<tr><td><code>{{ $k }}</code></td><td>{{ $label }}</td><td>{{ $desc }}</td><td>@foreach(array_unique($byScope[$k] ?? []) as $p)<code>{{ $p }}</code> @endforeach</td></tr>@endforeach
        </tbody></table>
        <p>The centre can also limit a credential to some of its branches. Records from other branches are left out as if they didn't exist.</p>
        <p>Patients who have asked not to be shared with other software are left out of every endpoint, including their appointments, visits, results, invoices and payments.</p>

        <h2 id="identity">How patients are identified</h2>
        <p>Wherever a record belongs to a patient it has a <code>patient</code> object. What it contains is set by the centre for your credential:</p>
        <table><thead><tr><th>Level</th><th>What you get</th></tr></thead><tbody>
            @foreach($ident as $k => [$label, $desc])<tr><td><code>{{ $k }}</code> · {{ $label }}</td><td>{{ $desc }}</td></tr>@endforeach
        </tbody></table>
        <pre><code>// none (anonymous)
"patient": { "id": "anon_3f9c1a7b2e…" }

// basic
"patient": { "id": "pat_01jh…", "patient_number": "PT-000123", "first_name": "Andrea", "last_name": "Baptiste",
             "date_of_birth": "1984-03-12", "sex": "F" }</code></pre>
        <ul>
            <li>A <code>pat_…</code> id is permanent and unique to the patient at this centre. Use it to link records and with the <code>patient=</code> filter.</li>
            <li>An <code>anon_…</code> code is the same for the same patient every time <em>your</em> credential sees them, so you can count and link records, but it is different for every other credential and can't be turned back into a patient. The <code>patient=</code> filter isn't available at this level.</li>
            <li>The patient list (<code>/patients</code>) needs a level of basic or full.</li>
        </ul>

        <h2 id="endpoints">Endpoints</h2>
        <p>All are <code>GET</code> and return JSON. Lists return <code>{"data": [...], "has_more": true|false, "next_cursor": "…"|null}</code>.</p>
        @foreach($spec['paths'] as $path => $ops)
            @foreach($ops as $method => $op)
                @continue(str_starts_with($path, '/oauth'))
                <h3 id="ep-{{ trim(str_replace(['/', '{', '}'], '-', $path), '-') }}"><span class="tag bg-blue-100 text-blue-800">{{ strtoupper($method) }}</span> <code>{{ $path }}</code> · {{ $op['summary'] }}</h3>
                @php $sc = $op['security'][0]['bearer'] ?? []; @endphp
                <p>Needs scope: @if($sc)<code>{{ implode(', ', $sc) }}</code>@else any credential @endif @if(!empty($op['description'])) · {{ $op['description'] }}@endif</p>
                @if(!empty($op['parameters']))
                    <table><thead><tr><th>Parameter</th><th>Type</th><th>Meaning</th></tr></thead><tbody>
                        @foreach($op['parameters'] as $prm)<tr><td><code>{{ $prm['name'] }}</code>@if($prm['in'] === 'path') (in the path)@endif</td><td>{{ $typeOf($prm['schema']) }}</td><td>{{ $prm['description'] ?? '' }}</td></tr>@endforeach
                    </tbody></table>
                @endif
                @php
                    $schemaRef = $op['responses']['200']['content']['application/json']['schema'] ?? null;
                    $name = $schemaRef ? basename($schemaRef['properties']['data']['items']['$ref'] ?? ($schemaRef['properties']['data']['$ref'] ?? '')) : null;
                @endphp
                @if($name && isset($schemas[$name]))
                    <details class="my-2"><summary class="cursor-pointer text-sm font-medium text-blue-700">Fields of each {{ $name }}</summary>
                        <table><thead><tr><th>Field</th><th>Type</th><th>Notes</th></tr></thead><tbody>
                            @foreach($schemas[$name]['properties'] as $f => $p)<tr><td><code>{{ $f }}</code></td><td>{{ $typeOf($p) }}</td><td>{{ $p['description'] ?? '' }}@if(isset($p['items']['properties'])) Each item: @foreach($p['items']['properties'] as $sf => $sp)<code>{{ $sf }}</code>@if(!$loop->last), @endif @endforeach @endif @if(isset($p['properties'])) Fields: @foreach($p['properties'] as $sf => $sp)<code>{{ $sf }}</code>@if(!$loop->last), @endif @endforeach @endif</td></tr>@endforeach
                        </tbody></table></details>
                @endif
            @endforeach
        @endforeach

        <h2 id="paging">Paging and syncing</h2>
        <ul>
            <li>Lists are ordered by when each record was last changed, oldest first. <code>limit</code> sets the page size (1 to 100, default 50).</li>
            <li>When <code>has_more</code> is true, call again with <code>cursor=</code> set to <code>next_cursor</code>. Keep every other parameter the same.</li>
            <li>To keep a copy up to date, remember the latest <code>updated_at</code> you received and next time ask for <code>updated_since=</code> that time. A record that changes comes again with its new values, so update your copy by its <code>id</code>.</li>
            <li>Records are not deleted. Cancelled appointments, prescriptions and invoices keep coming with their status and <code>cancelled_at</code>; a voided payment has <code>voided: true</code>.</li>
            <li>A patient who opts out disappears from the API. If your copy needs to know, compare the patient ids you hold with a fresh full list from time to time.</li>
        </ul>
<pre><code>GET /invoices?updated_since=2026-12-01T00:00:00-04:00&limit=100
GET /invoices?updated_since=2026-12-01T00:00:00-04:00&limit=100&cursor=WyIyMDI2LTEy…</code></pre>

        <h2 id="formats">Dates, money and phone numbers</h2>
        <ul>
            <li>Times are ISO 8601 with the centre's time offset, for example <code>2026-12-31T09:30:00-04:00</code>. Dates are <code>YYYY-MM-DD</code>. Parameters accept either.</li>
            <li>Money is an integer number of <strong>cents</strong> in Trinidad and Tobago dollars (<code>"currency": "TTD"</code>): <code>36500</code> is TT$365.00. This avoids rounding errors.</li>
            <li>Phone numbers are in E.164, ready for SMS and WhatsApp: <code>+18687771234</code>.</li>
            <li>Lab result values are text, as the lab reported them (<code>"6.4"</code>, <code>"Non-reactive"</code>). Use <code>flag</code> and <code>critical</code> rather than parsing them.</li>
            <li>Fields that aren't recorded are <code>null</code>; fields are never left out at a given identity level.</li>
        </ul>

        <h2 id="errors">Errors</h2>
        <p>Errors have the same shape, with a <code>request_id</code> to quote to the centre if you need help (it is in their log):</p>
<pre><code>{ "error": { "code": "insufficient_scope", "message": "This credential may not read Lab results." }, "request_id": "01JH…" }</code></pre>
        <p>The token endpoint uses the standard OAuth shape: <code>{"error": "invalid_client", "error_description": "…"}</code>.</p>
        <table><thead><tr><th>Status</th><th>Code</th><th>Meaning and what to do</th></tr></thead><tbody>
            <tr><td>400</td><td><code>invalid_request</code>, <code>unsupported_grant_type</code></td><td>A parameter is wrong. The message says which.</td></tr>
            <tr><td>401</td><td><code>invalid_token</code></td><td>No token, or it has expired or was revoked. Request a new token and retry once.</td></tr>
            <tr><td>401</td><td><code>invalid_client</code></td><td>Wrong client id or secret, or the credential is paused, expired or revoked. Don't retry in a loop: after 10 wrong secrets in 15 minutes the credential is locked for 15 minutes.</td></tr>
            <tr><td>403</td><td><code>ip_not_allowed</code>, <code>access_denied</code></td><td>Your IP address isn't on the credential's list. Ask the centre to add it.</td></tr>
            <tr><td>403</td><td><code>insufficient_scope</code></td><td>This credential may not read that area.</td></tr>
            <tr><td>404</td><td><code>not_found</code></td><td>No such record or endpoint, or the patient asked not to be shared.</td></tr>
            <tr><td>429</td><td><code>rate_limited</code>, <code>slow_down</code></td><td>Too many requests. Wait the number of seconds in <code>Retry-After</code>.</td></tr>
            <tr><td>503</td><td><code>api_disabled</code></td><td>The centre has switched the API off.</td></tr>
        </tbody></table>

        <h2 id="limits">Limits and lockouts</h2>
        <ul>
            <li>Each credential has a limit of requests per minute set by the centre (120 unless they change it). Responses carry <code>X-RateLimit-Limit</code> and <code>X-RateLimit-Remaining</code>.</li>
            <li>Token requests: at most 30 a minute from one address, and 10 wrong secrets in 15 minutes locks the credential for 15 minutes.</li>
            <li>Every request is logged by the centre: which credential, what was asked, the result and which patients' records went out.</li>
        </ul>

        <h2 id="security">Security rules for your software</h2>
        <ul>
            <li>Call the API only from your server. Never put the secret in a website, mobile app, spreadsheet or anything a user can open.</li>
            <li>Keep the secret in a secrets store or an environment variable, not in source code or version control.</li>
            <li>Keep tokens in memory only, and never write tokens or secrets to logs.</li>
            <li>Verify the https certificate (don't turn certificate checks off).</li>
            <li>Store only what you need, protect it as medical information, and delete it when you no longer need it. You are responsible for the data once it reaches your system.</li>
            <li>If a secret may have leaked, tell the centre at once. They can give you a new one and stop the old one immediately.</li>
        </ul>

        <h2 id="examples">Code examples</h2>
        <h3>Python (requests)</h3>
<pre><code>import os, time, requests

BASE = "{{ $base }}"
CLIENT_ID, SECRET = os.environ["TTMED_CLIENT_ID"], os.environ["TTMED_CLIENT_SECRET"]
_token, _expires = None, 0

def token():
    global _token, _expires
    if not _token or time.time() > _expires - 60:
        r = requests.post(f"{BASE}/oauth/token", data={"grant_type": "client_credentials"}, auth=(CLIENT_ID, SECRET), timeout=30)
        r.raise_for_status()
        j = r.json()
        _token, _expires = j["access_token"], time.time() + j["expires_in"]
    return _token

def get_all(path, **params):
    params.setdefault("limit", 100)
    while True:
        r = requests.get(f"{BASE}{path}", params=params, headers={"Authorization": f"Bearer {token()}"}, timeout=30)
        if r.status_code == 429:
            time.sleep(int(r.headers.get("Retry-After", "5"))); continue
        r.raise_for_status()
        page = r.json()
        yield from page["data"]
        if not page["has_more"]:
            break
        params["cursor"] = page["next_cursor"]

for inv in get_all("/invoices", updated_since="2026-12-01T00:00:00-04:00"):
    print(inv["invoice_number"], inv["total"] / 100)</code></pre>

        <h3>JavaScript (Node.js 18 or later)</h3>
<pre><code>const BASE = "{{ $base }}";
let token = null, expires = 0;

async function getToken() {
  if (token && Date.now() &lt; expires - 60_000) return token;
  const auth = Buffer.from(`${process.env.TTMED_CLIENT_ID}:${process.env.TTMED_CLIENT_SECRET}`).toString("base64");
  const r = await fetch(`${BASE}/oauth/token`, { method: "POST", headers: { Authorization: `Basic ${auth}`,
    "Content-Type": "application/x-www-form-urlencoded" }, body: "grant_type=client_credentials" });
  if (!r.ok) throw new Error(`token: ${r.status} ${await r.text()}`);
  const j = await r.json();
  token = j.access_token; expires = Date.now() + j.expires_in * 1000;
  return token;
}

async function* getAll(path, params = {}) {
  const q = new URLSearchParams({ limit: "100", ...params });
  for (;;) {
    const r = await fetch(`${BASE}${path}?${q}`, { headers: { Authorization: `Bearer ${await getToken()}` } });
    if (r.status === 429) { await new Promise(s => setTimeout(s, (+r.headers.get("Retry-After") || 5) * 1000)); continue; }
    if (!r.ok) throw new Error(`${path}: ${r.status} ${await r.text()}`);
    const page = await r.json();
    yield* page.data;
    if (!page.has_more) break;
    q.set("cursor", page.next_cursor);
  }
}

for await (const r of getAll("/lab-results", { updated_since: "2026-12-01" })) console.log(r.order_number, r.status);</code></pre>

        <h3>C# (.NET 6 or later)</h3>
<pre><code>using System.Net.Http.Headers;
using System.Net.Http.Json;
using System.Text;
using System.Text.Json;

var baseUrl = "{{ $base }}";
var http = new HttpClient();
var basic = Convert.ToBase64String(Encoding.UTF8.GetBytes(
    $"{Environment.GetEnvironmentVariable("TTMED_CLIENT_ID")}:{Environment.GetEnvironmentVariable("TTMED_CLIENT_SECRET")}"));

var req = new HttpRequestMessage(HttpMethod.Post, $"{baseUrl}/oauth/token")
{ Content = new FormUrlEncodedContent(new Dictionary&lt;string, string&gt; { ["grant_type"] = "client_credentials" }) };
req.Headers.Authorization = new AuthenticationHeaderValue("Basic", basic);
var tok = await (await http.SendAsync(req)).EnsureSuccessStatusCode().Content.ReadFromJsonAsync&lt;JsonElement&gt;();
http.DefaultRequestHeaders.Authorization = new AuthenticationHeaderValue("Bearer", tok.GetProperty("access_token").GetString());

string? cursor = null;
do {
    var url = $"{baseUrl}/appointments?from=2026-12-01&limit=100" + (cursor is null ? "" : $"&cursor={cursor}");
    var page = await http.GetFromJsonAsync&lt;JsonElement&gt;(url);
    foreach (var a in page.GetProperty("data").EnumerateArray())
        Console.WriteLine($"{a.GetProperty("date")} {a.GetProperty("time")} {a.GetProperty("status")}");
    cursor = page.GetProperty("has_more").GetBoolean() ? page.GetProperty("next_cursor").GetString() : null;
} while (cursor is not null);</code></pre>

        <h3>PHP</h3>
<pre><code>$base = '{{ $base }}';
$ch = curl_init("$base/oauth/token");
curl_setopt_array($ch, [CURLOPT_POST =&gt; true, CURLOPT_RETURNTRANSFER =&gt; true,
    CURLOPT_USERPWD =&gt; getenv('TTMED_CLIENT_ID') . ':' . getenv('TTMED_CLIENT_SECRET'),
    CURLOPT_POSTFIELDS =&gt; 'grant_type=client_credentials']);
$token = json_decode(curl_exec($ch), true)['access_token'];

$ch = curl_init("$base/payments?updated_since=2026-12-01&limit=100");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER =&gt; true, CURLOPT_HTTPHEADER =&gt; ["Authorization: Bearer $token"]]);
$page = json_decode(curl_exec($ch), true);
foreach ($page['data'] as $p) echo $p['reference'], ' ', $p['amount'] / 100, PHP_EOL;</code></pre>

        <h3>Excel, Power BI and no-code tools</h3>
        <p>Tools that support OAuth 2.0 client credentials (Power BI, Power Automate, Zapier, Make, n8n) can call the API directly; use the token address <code>{{ $base }}/oauth/token</code>. Run them from a fixed server address that the centre has allowed, not from a laptop on changing Wi-Fi.</p>

        <h2 id="versions">Versions and changes</h2>
        <ul>
            <li>This is version 1, at <code>/api/v1</code>. Within a version we only add things: new endpoints, new fields, new values. Write your code to ignore fields it doesn't know.</li>
            <li>Anything that would break existing software goes in a new version, and version 1 keeps working alongside it.</li>
            <li>The API is read only. Writing (for example booking appointments) may come later, as a separate permission the centre must grant.</li>
        </ul>
        <p class="mt-10 text-xs text-slate-400">TTMed · {{ $centre }}</p>
    </main>
</div>
</body>
</html>
