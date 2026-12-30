<?php

namespace Tests\Feature\Auth;

use App\Livewire\Tenant\Auth\Login;
use App\Livewire\Tenant\Settings\CentreSettings;
use App\Models\Platform\Tenant;
use App\Models\Tenant\User;
use App\Platform\PlatformSettings;
use App\Services\CentreSettingsService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    private User $nurse;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true]);
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        app(PlatformSettings::class)->flush();
        $this->centre('shiva');
        $this->nurse = User::on('tenant')->forceCreate(['username' => 'nurse1', 'name' => 'Nurse One', 'password' => Hash::make('Right-Pass-1'), 'is_active' => true]);
    }

    private function centre(string $code): void
    {
        $t = new Tenant();
        $t->forceFill(['id' => crc32($code) % 1000, 'uuid' => "uuid-{$code}", 'code' => $code, 'name' => ucfirst($code), 'status' => 'active']);
        app(TenantContext::class)->set($t);
    }

    private function attempt(string $username, string $password)
    {
        return Livewire::test(Login::class)->set('username', $username)->set('password', $password)->call('authenticate');
    }

    public function test_five_wrong_passwords_lock_the_account_for_five_minutes_even_with_the_right_one(): void
    {
        for ($i = 1; $i <= 3; $i++) $this->attempt('nurse1', 'wrong')->assertHasErrors('username');
        $this->attempt('nurse1', 'wrong')->assertSee('1 attempt left before the account is locked for 5 minutes.');
        $this->attempt('nurse1', 'wrong')->assertSee('This account is locked for 5 more minutes');
        $this->assertTrue($this->nurse->fresh()->isLocked());
        $this->assertEqualsWithDelta(now()->addMinutes(5)->timestamp, $this->nurse->fresh()->locked_until->timestamp, 5);

        $this->attempt('nurse1', 'Right-Pass-1')->assertSee('locked for 5 more minutes');
        $this->assertFalse(auth()->guard('tenant')->check());

        // Six minutes later the right password works, and one wrong one doesn't relock straight away.
        $this->travel(6)->minutes();
        \Illuminate\Support\Facades\Cache::flush(); // the array cache store doesn't follow travel()
        $this->attempt('nurse1', 'wrong')->assertSee('These credentials do not match')->assertDontSee('locked');
        $this->attempt('nurse1', 'Right-Pass-1')->assertHasNoErrors();
        $this->assertTrue(auth()->guard('tenant')->check());
        $this->assertSame(0, $this->nurse->fresh()->login_attempts);
    }

    public function test_unknown_usernames_get_the_same_treatment_and_centres_do_not_share_counts(): void
    {
        for ($i = 0; $i < 5; $i++) $last = $this->attempt('nobody', 'x');
        $last->assertSee('This account is locked for 5 more minutes');

        $this->centre('chakra');
        $this->attempt('nobody', 'x')->assertSee('These credentials do not match')->assertDontSee('locked');
    }

    public function test_the_centre_sets_the_attempts_and_lock_time_and_can_unlock_someone(): void
    {
        $admin = User::on('tenant')->forceCreate(['username' => 'boss', 'name' => 'Boss', 'password' => 'x', 'is_active' => true]);
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'Admin', 'slug' => 'r.admin', 'created_at' => now(), 'updated_at' => now()]);
        foreach (['settings.view', 'settings.manage'] as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $db->table('user_roles')->insert(['user_id' => $admin->id, 'role_id' => $role]);

        Livewire::actingAs($admin, 'tenant')->test(CentreSettings::class)->set('activeTab', 'security')
            ->assertSet('maxAttempts', 5)->assertSet('lockMinutes', 5)
            ->set('maxAttempts', 2)->call('saveSecurity')->assertHasErrors('maxAttempts')
            ->set('maxAttempts', 3)->set('lockMinutes', 10)->call('saveSecurity')->assertHasNoErrors();

        auth()->guard('tenant')->logout();
        for ($i = 0; $i < 3; $i++) $last = $this->attempt('nurse1', 'wrong');
        $last->assertSee('locked for 10 more minutes');

        Livewire::actingAs($admin, 'tenant')->test(CentreSettings::class)->set('activeTab', 'security')
            ->assertSee('Nurse One')->call('unlockUser', $this->nurse->id)->assertSee('Nurse One can sign in again.');
        auth()->guard('tenant')->logout();
        $this->attempt('nurse1', 'Right-Pass-1')->assertHasNoErrors();
    }

    public function test_recaptcha_is_required_on_the_sign_in_page_once_set_up(): void
    {
        $s = app(PlatformSettings::class);
        $s->set('recaptcha.site_key', 'site-key-123');
        $s->set('recaptcha.secret', 'secret-xyz', 'encrypted');
        Livewire::test(Login::class)->assertSee('recaptcha/api.js?render=site-key-123', false)->assertSee('Protected by reCAPTCHA');

        Http::fake(['www.google.com/*' => Http::sequence()
            ->push(['success' => true, 'score' => 0.1, 'action' => 'login'])
            ->push(['success' => true, 'score' => 0.9, 'action' => 'login'])]);
        $this->attempt('nurse1', 'Right-Pass-1')->assertSee('couldn&#039;t confirm', false); // no token at all
        Livewire::test(Login::class)->set('username', 'nurse1')->set('password', 'Right-Pass-1')->set('captchaToken', 'bot')
            ->call('authenticate')->assertSee('couldn&#039;t confirm', false);
        Livewire::test(Login::class)->set('username', 'nurse1')->set('password', 'Right-Pass-1')->set('captchaToken', 'person')
            ->call('authenticate')->assertHasNoErrors();
        $this->assertSame(0, $this->nurse->fresh()->login_attempts, 'a refused reCAPTCHA does not count against the account');

        // A centre can switch it off for its own pages.
        auth()->guard('tenant')->logout();
        app(CentreSettingsService::class)->set('auth.recaptcha', '0', 'boolean');
        Livewire::test(Login::class)->assertDontSee('recaptcha/api.js', false);
    }
}
