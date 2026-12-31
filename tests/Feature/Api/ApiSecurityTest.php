<?php

namespace Tests\Feature\Api;

use App\Api\ApiCredentials;
use App\Models\Platform\Tenant;
use App\Models\Tenant\ApiClient;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The API against two real centres, each with its own database, called the way other software
 * calls it: over https on the centre's own address, with OAuth client credentials.
 */
class ApiSecurityTest extends TestCase
{
    private const IP = '203.0.113.10';
    private array $centres = [];
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true]);
        foreach (['alpha', 'beta'] as $code) $this->centres[$code] = $this->makeCentre($code);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) @unlink($f);
        parent::tearDown();
    }

    private function makeCentre(string $code): array
    {
        $file = tempnam(sys_get_temp_dir(), "api-{$code}-") . '.sqlite';
        touch($file);
        $this->files[] = $file;
        $t = Tenant::forceCreate(['uuid' => (string) Str::uuid(), 'code' => $code, 'name' => ucfirst($code) . ' Clinic', 'status' => 'active', 'database_name' => $file, 'db_host' => 'sqlite']);
        $this->use($t);
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $db = DB::connection('tenant');
        $db->statement('PRAGMA foreign_keys = OFF');
        $main = $db->table('branches')->insertGetId(['name' => 'Main', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);
        $south = $db->table('branches')->insertGetId(['name' => 'South', 'is_main' => false, 'created_at' => now(), 'updated_at' => now()]);
        $admin = User::on('tenant')->forceCreate(['username' => 'admin', 'name' => 'Admin', 'password' => 'x', 'is_active' => true, 'branch_id' => $main]);
        $mk = fn ($first, $last, $branch, $optOut = false) => Patient::on('tenant')->create(['patient_number' => 'PT-' . Str::random(6), 'first_name' => $first, 'last_name' => $last,
            'date_of_birth' => '1984-03-12', 'gender' => 'F', 'phone_primary' => '+18687771234', 'branch_id' => $branch, 'is_active' => true]);
        $p1 = $mk(ucfirst($code) . 'Ann', 'Baptiste', $main);
        $p2 = $mk(ucfirst($code) . 'Raj', 'Singh', $south);
        $p3 = $mk(ucfirst($code) . 'Optout', 'Private', $main);
        $p3->forceFill(['api_opt_out' => true])->save();
        foreach ([[$p1, $main, 'INV-1'], [$p2, $south, 'INV-2'], [$p3, $main, 'INV-3']] as [$p, $b, $n]) {
            $inv = $db->table('invoices')->insertGetId(['invoice_number' => "{$code}-{$n}", 'patient_id' => $p->id, 'branch_id' => $b, 'status' => 'paid',
                'subtotal' => 36500, 'total' => 36500, 'amount_paid' => 36500, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
            $db->table('invoice_items')->insert(['invoice_id' => $inv, 'description' => 'Consultation', 'quantity' => 1, 'unit_price' => 36500, 'line_total' => 36500, 'created_at' => now(), 'updated_at' => now()]);
            $enc = $db->table('encounters')->insertGetId(['patient_id' => $p->id, 'branch_id' => $b, 'status' => 'completed', 'encounter_date' => today(), 'created_at' => now(), 'updated_at' => now()]);
            $db->table('diagnoses')->insert(['encounter_id' => $enc, 'patient_id' => $p->id, 'icd10_code' => 'E11.9', 'diagnosis_text' => 'Type 2 diabetes', 'diagnosis_type' => 'primary', 'created_at' => now(), 'updated_at' => now()]);
        }
        $db->table('invoices')->insert(['invoice_number' => "{$code}-DRAFT", 'patient_id' => $p1->id, 'branch_id' => $main, 'status' => 'draft', 'subtotal' => 100, 'total' => 100, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        app(CentreSettingsService::class)->set('api.enabled', true, 'boolean');
        return ['tenant' => $t, 'admin' => $admin, 'main' => $main, 'south' => $south, 'patients' => [$p1, $p2, $p3]];
    }

    private function use(Tenant $t): void
    {
        app(TenantContext::class)->set($t);
        app(TenantDatabaseManager::class)->connect($t);
    }

    /** @return array{client: ApiClient, secret: string} */
    private function credential(string $code, array $over = []): array
    {
        $this->use($this->centres[$code]['tenant']);
        return app(ApiCredentials::class)->create($this->centres[$code]['admin'], $over + [
            'name' => 'Accounting', 'scopes' => ['billing'], 'identity' => 'none', 'ips' => [self::IP], 'expires_on' => today()->addYear()->toDateString(), 'rate_limit' => 120]);
    }

    private function url(string $code, string $path): string
    {
        return "https://{$code}.ttmed.app/api/v1{$path}";
    }

    private function token(string $code, array $cred, string $ip = self::IP)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['Authorization' => 'Basic ' . base64_encode($cred['client']->client_id . ':' . $cred['secret'])])
            ->post($this->url($code, '/oauth/token'), ['grant_type' => 'client_credentials']);
    }

    private function hit(string $code, string $path, string $token, string $ip = self::IP)
    {
        $this->flushHeaders();
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['Authorization' => "Bearer {$token}"])->get($this->url($code, $path));
    }

    private function bearer(string $code, array $cred): string
    {
        $r = $this->token($code, $cred);
        $r->assertOk();
        $this->flushHeaders();
        return $r->json('access_token');
    }

    public function test_client_credentials_give_a_short_lived_token_and_secrets_are_stored_only_as_hashes(): void
    {
        $cred = $this->credential('alpha');
        $r = $this->token('alpha', $cred);
        $r->assertOk()->assertJson(['token_type' => 'Bearer', 'expires_in' => 900, 'scope' => 'billing'])->assertHeader('Cache-Control', 'no-store, private');
        $tok = $r->json('access_token');
        $this->assertMatchesRegularExpression('/^ttm_at_[A-Za-z0-9]{48}$/', $tok);

        $this->use($this->centres['alpha']['tenant']);
        $row = DB::connection('tenant')->table('api_clients')->where('id', $cred['client']->id)->first();
        $this->assertStringNotContainsString($cred['secret'], json_encode($row));
        $this->assertFalse(DB::connection('tenant')->table('api_tokens')->where('token_hash', $tok)->exists(), 'token stored only as a hash');
        $this->assertTrue(DB::connection('tenant')->table('api_tokens')->where('token_hash', hash('sha256', $tok))->exists());

        $this->hit('alpha', '/invoices', $tok)->assertOk()->assertJsonCount(2, 'data');
        // Expired tokens stop working.
        $this->use($this->centres['alpha']['tenant']);
        DB::connection('tenant')->table('api_tokens')->update(['expires_at' => now()->subSecond()]);
        $this->hit('alpha', '/invoices', $tok)->assertStatus(401)->assertJsonPath('error.code', 'invalid_token');
    }

    public function test_a_credential_or_token_from_one_centre_never_works_at_another(): void
    {
        $a = $this->credential('alpha');
        $tok = $this->bearer('alpha', $a);
        // Same token at the other centre's address: unknown there.
        $this->hit('beta', '/invoices', $tok)->assertStatus(401);
        // Same credentials at the other centre's token endpoint: unknown there.
        $this->token('beta', $a)->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        // The data of each centre is its own.
        $b = $this->credential('beta');
        $bt = $this->bearer('beta', $b);
        $nums = collect($this->hit('beta', '/invoices', $bt)->json('data'))->pluck('invoice_number');
        $this->assertTrue($nums->every(fn ($n) => str_starts_with($n, 'beta-')));
        $this->assertTrue(collect($this->hit('alpha', '/invoices', $tok)->json('data'))->pluck('invoice_number')->every(fn ($n) => str_starts_with($n, 'alpha-')));
        // Platform host and unknown centres have no API.
        $this->flushHeaders();
        $this->get('https://platform.ttmed.app/api/v1/invoices')->assertStatus(404);
        $this->get('https://nosuch.ttmed.app/api/v1/invoices')->assertStatus(404)->assertJsonPath('error.code', 'not_found');
        // A session cookie or tenant hint can't steer the API.
        $this->hit('beta', '/invoices?tenant=alpha', $tok)->assertStatus(401);
    }

    public function test_wrong_secrets_ip_addresses_scopes_and_states_are_refused(): void
    {
        $cred = $this->credential('alpha');
        $bad = ['client' => $cred['client'], 'secret' => 'ttm_sk_' . str_repeat('x', 48)];
        $this->token('alpha', $bad)->assertStatus(401)->assertJsonPath('error', 'invalid_client');
        $this->token('alpha', $cred, '198.51.100.7')->assertStatus(403)->assertJsonPath('error', 'access_denied');
        $this->flushHeaders();
        $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post($this->url('alpha', '/oauth/token'), ['grant_type' => 'password', 'client_id' => $cred['client']->client_id, 'client_secret' => $cred['secret']])
            ->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
        // Body credentials work too.
        $this->flushHeaders();
        $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post($this->url('alpha', '/oauth/token'), ['grant_type' => 'client_credentials', 'client_id' => $cred['client']->client_id, 'client_secret' => $cred['secret']])->assertOk();

        $tok = $this->bearer('alpha', $cred);
        $this->hit('alpha', '/visits', $tok)->assertStatus(403)->assertJsonPath('error.code', 'insufficient_scope');
        $this->hit('alpha', '/patients', $tok)->assertStatus(403);
        $this->hit('alpha', '/invoices', $tok, '198.51.100.7')->assertStatus(403)->assertJsonPath('error.code', 'ip_not_allowed');
        $this->hit('alpha', '/invoices', 'ttm_at_' . str_repeat('A', 48))->assertStatus(401);
        $this->flushHeaders();
        $this->get($this->url('alpha', '/invoices'))->assertStatus(401)->assertHeader('WWW-Authenticate');

        // Pausing, centre switch, platform switch, expiry and revocation each stop it.
        $this->use($this->centres['alpha']['tenant']);
        $svc = app(ApiCredentials::class);
        $admin = $this->centres['alpha']['admin'];
        $svc->setActive($admin, $cred['client']->fresh(), false);
        $this->hit('alpha', '/invoices', $tok)->assertStatus(401);
        $this->token('alpha', $cred)->assertStatus(401);
        $this->use($this->centres['alpha']['tenant']);
        $svc->setActive($admin, $cred['client']->fresh(), true);
        $tok = $this->bearer('alpha', $cred);

        $this->use($this->centres['alpha']['tenant']);
        app(CentreSettingsService::class)->set('api.enabled', false, 'boolean');
        $this->hit('alpha', '/invoices', $tok)->assertStatus(503)->assertJsonPath('error.code', 'api_disabled');
        $this->use($this->centres['alpha']['tenant']);
        app(CentreSettingsService::class)->set('api.enabled', true, 'boolean');
        app(\App\Platform\PlatformSettings::class)->set('api.enabled', '0');
        $this->hit('alpha', '/invoices', $tok)->assertStatus(503);
        app(\App\Platform\PlatformSettings::class)->set('api.enabled', '1');
        $this->hit('alpha', '/invoices', $tok)->assertOk();

        $this->use($this->centres['alpha']['tenant']);
        $cred['client']->fresh()->forceFill(['expires_on' => today()->subDay()])->save();
        $this->hit('alpha', '/invoices', $tok)->assertStatus(401);
        $this->use($this->centres['alpha']['tenant']);
        $cred['client']->fresh()->forceFill(['expires_on' => today()])->save();
        $this->hit('alpha', '/invoices', $tok)->assertOk();
        $this->use($this->centres['alpha']['tenant']);
        $svc->revoke($admin, $cred['client']->fresh());
        $this->hit('alpha', '/invoices', $tok)->assertStatus(401);
        $this->token('alpha', $cred)->assertStatus(401);
    }

    public function test_brute_force_locks_the_credential_and_the_rate_limit_applies(): void
    {
        $cred = $this->credential('alpha', ['rate_limit' => 10]);
        $bad = ['client' => $cred['client'], 'secret' => 'ttm_sk_wrong'];
        for ($i = 0; $i < 10; $i++) $this->token('alpha', $bad)->assertStatus(401);
        $this->token('alpha', $cred)->assertStatus(429);   // locked even with the right secret
        RateLimiter::clear('api-token-fail:alpha:' . hash('sha256', $cred['client']->client_id));

        $tok = $this->bearer('alpha', $cred);
        for ($i = 0; $i < 10; $i++) $this->hit('alpha', '/invoices', $tok)->assertOk();
        $this->hit('alpha', '/invoices', $tok)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_rotation_keeps_the_old_secret_for_a_day_and_changes_cut_off_old_tokens(): void
    {
        $cred = $this->credential('alpha');
        $tok = $this->bearer('alpha', $cred);
        $this->use($this->centres['alpha']['tenant']);
        $svc = app(ApiCredentials::class);
        $new = $svc->rotate($this->centres['alpha']['admin'], $cred['client']->fresh());
        $this->token('alpha', $cred)->assertOk();                                  // old still works
        $this->token('alpha', ['client' => $cred['client'], 'secret' => $new])->assertOk();
        $this->use($this->centres['alpha']['tenant']);
        $svc->endOldSecret($this->centres['alpha']['admin'], $cred['client']->fresh());
        $this->token('alpha', $cred)->assertStatus(401);

        // Changing what it may read ends existing tokens.
        $this->use($this->centres['alpha']['tenant']);
        $svc->update($this->centres['alpha']['admin'], $cred['client']->fresh(), ['name' => 'Accounting', 'scopes' => ['billing', 'reference'], 'identity' => 'none',
            'ips' => [self::IP], 'expires_on' => today()->addMonth()->toDateString(), 'rate_limit' => 120]);
        $this->hit('alpha', '/invoices', $tok)->assertStatus(401);
        // Revoking a token through the API.
        $t2 = $this->bearer('alpha', ['client' => $cred['client'], 'secret' => $new]);
        $this->flushHeaders();
        $this->withServerVariables(['REMOTE_ADDR' => self::IP])->post($this->url('alpha', '/oauth/revoke'), ['token' => $t2])->assertOk();
        $this->hit('alpha', '/branches', $t2)->assertStatus(401);
    }

    public function test_identity_levels_branches_and_opt_outs_control_what_goes_out(): void
    {
        [$p1, $p2, $p3] = $this->centres['alpha']['patients'];
        // Anonymous billing: no names, a code per credential, opted-out patient absent.
        $anon = $this->credential('alpha');
        $anonTok = $this->bearer('alpha', $anon);
        $inv = $this->hit('alpha', '/invoices', $anonTok)->assertOk()->json('data');
        $this->assertCount(2, $inv, 'draft and opted-out invoices are left out');
        $this->assertSame(['id'], array_keys($inv[0]['patient']));
        $this->assertStringStartsWith('anon_', $inv[0]['patient']['id']);
        $this->assertStringNotContainsString('Baptiste', json_encode($inv));
        $this->assertStringNotContainsString('AlphaOptout', json_encode($inv));
        $this->assertSame(36500, $inv[0]['total']);
        $other = $this->credential('alpha', ['name' => 'Second']);
        $otherTok = $this->bearer('alpha', $other);
        $this->assertNotSame($inv[0]['patient']['id'], $this->hit('alpha', '/invoices', $otherTok)->json('data.0.patient.id'), 'codes differ per credential');
        $this->hit('alpha', '/invoices?patient=' . $p1->public_id, $anonTok)->assertOk()->assertJsonCount(0, 'data');

        // The patient list needs identity; basic has no contact details; full has them.
        try {
            $this->credential('alpha', ['scopes' => ['patients'], 'identity' => 'none']);
            $this->fail('patients with anonymous identity');
        } catch (\App\Api\ApiException) {}
        $basic = $this->credential('alpha', ['name' => 'Basic', 'scopes' => ['patients', 'visits'], 'identity' => 'basic']);
        $bt = $this->bearer('alpha', $basic);
        $list = $this->hit('alpha', '/patients', $bt)->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$p1->public_id, $p2->public_id], collect($list)->pluck('id')->all(), 'opted-out patient left out');
        $this->assertArrayNotHasKey('phone', $list[0]);
        $this->hit('alpha', '/patients/' . $p3->public_id, $bt)->assertStatus(404);
        $this->hit('alpha', '/patients/' . $p1->public_id, $bt)->assertOk()->assertJsonPath('data.last_name', 'Baptiste');
        $visits = $this->hit('alpha', '/visits?patient=' . $p1->public_id, $bt)->assertOk()->json('data');
        $this->assertSame(['E11.9'], collect($visits)->pluck('diagnoses.0.icd10_code')->all());

        $full = $this->credential('alpha', ['name' => 'Full', 'scopes' => ['patients'], 'identity' => 'full', 'branch_ids' => [$this->centres['alpha']['south']]]);
        $ft = $this->bearer('alpha', $full);
        $only = $this->hit('alpha', '/patients', $ft)->assertOk()->json('data');
        $this->assertSame([$p2->public_id], collect($only)->pluck('id')->all(), 'only the South branch');
        $this->assertSame('+18687771234', $only[0]['phone']);

        // The log records who asked, what went out and whose records.
        $this->use($this->centres['alpha']['tenant']);
        $log = DB::connection('tenant')->table('api_request_logs')->where('api_client_id', $basic['client']->id)->where('path', '/api/v1/patients')->first();
        $this->assertSame([200, 2, 'ok'], [$log->status, $log->records, $log->outcome]);
        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], json_decode($log->patient_ids, true));
        $this->assertTrue(DB::connection('tenant')->table('api_request_logs')->where('outcome', 'scope_denied')->doesntExist());
        $this->assertTrue(DB::connection('tenant')->table('audit_logs')->where('action', 'api.client_created')->exists());
    }

    public function test_paging_and_sync_with_updated_since(): void
    {
        $cred = $this->credential('alpha', ['scopes' => ['billing'], 'identity' => 'basic']);
        $tok = $this->bearer('alpha', $cred);
        $p1 = $this->hit('alpha', '/invoices?limit=1', $tok)->assertOk();
        $this->assertTrue($p1->json('has_more'));
        $p2 = $this->hit('alpha', '/invoices?limit=1&cursor=' . $p1->json('next_cursor'), $tok)->assertOk();
        $this->assertFalse($p2->json('has_more'));
        $this->assertNotSame($p1->json('data.0.id'), $p2->json('data.0.id'));
        $this->hit('alpha', '/invoices?updated_since=' . urlencode(now()->addDay()->toIso8601String()), $tok)->assertOk()->assertJsonCount(0, 'data');
        $this->hit('alpha', '/invoices?limit=500', $tok)->assertStatus(400)->assertJsonPath('error.code', 'invalid_request');
        $this->hit('alpha', '/invoices?cursor=garbage', $tok)->assertStatus(400);
        $this->hit('alpha', '/invoices?updated_since=not-a-date', $tok)->assertStatus(400);
        $this->hit('alpha', '/me', $tok)->assertOk()->assertJsonPath('data.scopes', ['billing'])->assertJsonPath('data.patient_identity', 'basic');
        $this->hit('alpha', '/nothing-here', $tok)->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    public function test_docs_and_openapi_are_public_and_contain_no_data(): void
    {
        $this->flushHeaders();
        $spec = $this->get($this->url('alpha', '/openapi.json'))->assertOk()->json();
        $this->assertSame('3.1.0', $spec['openapi']);
        $this->assertSame('https://alpha.ttmed.app/api/v1', $spec['servers'][0]['url']);
        $this->assertArrayHasKey('/lab-results', $spec['paths']);
        $html = $this->get($this->url('alpha', '/docs'))->assertOk()->getContent();
        $this->assertStringContainsString('noindex', $this->get($this->url('alpha', '/docs'))->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('client_credentials', $html);
        $this->assertStringNotContainsString('AlphaAnn', $html);
    }

    public function test_the_admin_screen_creates_credentials_and_only_api_managers_can_open_it(): void
    {
        $this->use($this->centres['alpha']['tenant']);
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'Owner', 'slug' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $perm = $db->table('permissions')->where('slug', 'api.manage')->value('id');
        $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm]);
        $admin = $this->centres['alpha']['admin'];
        $db->table('user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role]);

        $c = \Livewire\Livewire::actingAs($admin, 'tenant')->test(\App\Livewire\Tenant\Settings\ApiAccessSettings::class)
            ->call('create')->set('form.name', 'Power BI')->set('form.scopes', ['labs'])->set('form.ips', 'not-an-ip')->call('save')
            ->assertSee("isn't an IP address")
            ->set('form.ips', "203.0.113.10\n198.51.100.0/24")->call('save')->assertSee('Copy the secret now');
        $issued = $c->get('issued');
        $this->assertStringStartsWith('ttm_sk_', $issued['secret']);
        $client = ApiClient::on('tenant')->where('client_id', $issued['client_id'])->sole();
        $this->assertSame(['labs'], $client->scopes);
        $this->assertSame(['203.0.113.10', '198.51.100.0/24'], $client->ip_allowlist);
        $c->set('issued', null)->assertDontSee($issued['secret']);

        $nobody = User::on('tenant')->forceCreate(['username' => 'clerk', 'name' => 'Clerk', 'password' => 'x', 'is_active' => true]);
        \Livewire\Livewire::actingAs($nobody, 'tenant')->test(\App\Livewire\Tenant\Settings\ApiAccessSettings::class)->assertForbidden();
    }
}
