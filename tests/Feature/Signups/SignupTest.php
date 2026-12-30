<?php

namespace Tests\Feature\Signups;

use App\Livewire\Platform\Settings\PlatformSettingsPage;
use App\Livewire\Platform\Signups\SignupShow;
use App\Mail\SignupReceived;
use App\Mail\SignupThanks;
use App\Mail\TrialApproved;
use App\Models\Platform\PlatformUser;
use App\Models\Platform\SignupRequest;
use App\Models\Platform\Subscription;
use App\Models\Platform\SubscriptionPlan;
use App\Models\Platform\Tenant;
use App\Platform\PlatformMail;
use App\Platform\PlatformSettings;
use App\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SignupTest extends TestCase
{
    private const URL = 'http://platform.ttmed.app/signup';
    private const SITE = 'https://ttmed.app';

    private PlatformUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'platform', '--path' => 'database/migrations/platform', '--force' => true]);
        app(PlatformSettings::class)->flush();
        $this->super = PlatformUser::forceCreate(['uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => 'owner@ttmed.app', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        SubscriptionPlan::forceCreate(['uuid' => (string) Str::uuid(), 'name' => 'Starter', 'slug' => 'starter', 'features' => '[]', 'monthly_price' => 500, 'is_active' => true]);
    }

    private function form(array $over = []): array
    {
        return $over + [
            'type' => 'trial', 'contact_name' => 'Andrea Baptiste', 'email' => 'Andrea@Example.com', 'phone' => '868-555-1234',
            'job_title' => 'Practice manager', 'centre_name' => 'Sunrise Family Clinic', 'centre_type' => 'general_practice',
            'doctors' => '3', 'branches' => '1', 'city' => 'San Fernando', 'subdomain' => 'sunrise', 'agree' => '1',
            'started' => (string) (now()->getTimestampMs() - 30000), 'company_website' => '', 'captcha_token' => '',
        ];
    }

    private function send(array $data, array $headers = [])
    {
        return $this->withHeaders($headers + ['Accept' => 'application/json', 'Origin' => self::SITE])->post(self::URL, $data);
    }

    public function test_a_trial_sign_up_is_saved_and_both_emails_go_out(): void
    {
        Mail::fake();
        $res = $this->send($this->form());
        $res->assertOk()->assertJson(['ok' => true])->assertHeader('Access-Control-Allow-Origin', self::SITE);
        $this->assertStringContainsString('Thank you for your interest', $res->json('message'));

        $s = SignupRequest::sole();
        $this->assertSame(['new', 'trial', 'andrea@example.com', 'sunrise'], [$s->status, $s->type, $s->email, $s->subdomain]);
        $this->assertNull($s->captcha_score, 'reCAPTCHA not set up yet: saved, marked unchecked');
        Mail::assertSent(SignupReceived::class, fn ($m) => $m->hasTo('sales@chakraltd.com') && $m->hasReplyTo('andrea@example.com'));
        Mail::assertSent(SignupThanks::class, fn ($m) => $m->hasTo('andrea@example.com'));

        // Pressing submit twice makes one record.
        $this->send($this->form())->assertOk();
        $this->assertSame(1, SignupRequest::count());
    }

    public function test_an_email_address_is_required_and_errors_are_returned_per_field(): void
    {
        Mail::fake();
        $this->send($this->form(['email' => '', 'agree' => '']))->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Please enter your email address. We send your login details there.')
            ->assertJsonStructure(['errors' => ['agree']]);
        $this->send($this->form(['subdomain' => 'platform']))->assertStatus(422)->assertJsonStructure(['errors' => ['subdomain']]);
        $this->assertSame(0, SignupRequest::count());
        Mail::assertNothingSent();
    }

    public function test_bots_get_a_thank_you_but_are_held_as_spam_and_nobody_is_emailed(): void
    {
        Mail::fake();
        $this->send($this->form(['company_website' => 'http://spam.example']))->assertOk()->assertJson(['ok' => true]);
        $this->send($this->form(['email' => 'fast@example.com', 'started' => (string) now()->getTimestampMs()]))->assertOk();
        $this->assertSame(['spam', 'spam'], SignupRequest::orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('trap field', SignupRequest::first()->admin_notes);
        Mail::assertNothingSent();
    }

    public function test_recaptcha_scores_decide_between_people_and_bots(): void
    {
        Mail::fake();
        $settings = app(PlatformSettings::class);
        $settings->set('recaptcha.site_key', 'site-key-123');
        $settings->set('recaptcha.secret', 'secret-xyz', 'encrypted');
        $this->assertStringNotContainsString('secret-xyz', DB::connection('platform')->table('platform_settings')->where('key', 'recaptcha.secret')->value('value'));

        Http::fake(['www.google.com/*' => Http::sequence()
            ->push(['success' => true, 'score' => 0.9, 'action' => 'signup'])
            ->push(['success' => true, 'score' => 0.1, 'action' => 'signup'])]);
        $this->send($this->form(['captcha_token' => 'tok-person']))->assertOk();
        $this->send($this->form(['email' => 'bot@example.com', 'captcha_token' => 'tok-bot']))->assertOk();
        $this->send($this->form(['email' => 'notoken@example.com']))->assertOk();

        $rows = SignupRequest::orderBy('id')->get();
        $this->assertSame(['new', 'spam', 'spam'], $rows->pluck('status')->all());
        $this->assertSame(0.9, $rows[0]->captcha_score);
        Http::assertSent(fn ($r) => $r['secret'] === 'secret-xyz' && $r['response'] === 'tok-person');

        // The website gets the site key, never the secret.
        $this->getJson('http://platform.ttmed.app/signup/config', ['Origin' => self::SITE])
            ->assertExactJson(['recaptcha_site_key' => 'site-key-123']);
    }

    public function test_only_the_ttmed_website_may_post_and_plain_form_posts_redirect_back(): void
    {
        Mail::fake();
        $this->withHeaders(['Accept' => 'application/json', 'Origin' => 'https://evil.example'])->post(self::URL, $this->form())->assertForbidden();
        $this->flushHeaders()->withHeaders(['Origin' => self::SITE])->post(self::URL, $this->form(['type' => 'demo', 'preferred_time' => 'Mornings']))
            ->assertRedirect(self::SITE . '/thank-you.html?type=demo');
        $this->assertSame('demo', SignupRequest::sole()->type);
    }

    public function test_approving_a_trial_creates_the_centre_and_emails_the_login_details(): void
    {
        Mail::fake();
        $this->send($this->form());
        $s = SignupRequest::sole();
        $this->mock(TenantProvisioningService::class)->shouldReceive('provision')->once()
            ->withArgs(fn ($t, $admin) => $t->code === 'sunrise' && $admin['username'] === 'abaptiste' && $admin['email'] === 'andrea@example.com' && strlen($admin['password']) >= 12);

        Livewire::actingAs($this->super, 'platform')->test(SignupShow::class, ['uuid' => $s->uuid])
            ->assertSet('code', 'sunrise')->assertSet('username', 'abaptiste')->assertSet('days', 30)
            ->set('days', 14)->call('approve')->assertHasNoErrors()->assertSee('Login details were emailed');

        $t = Tenant::where('code', 'sunrise')->sole();
        $this->assertSame(['trial', 'Sunrise Family Clinic', 'andrea@example.com'], [$t->status, $t->name, $t->contact_email]);
        $this->assertSame(today()->addDays(14)->toDateString(), Subscription::where('tenant_id', $t->id)->sole()->expires_at->toDateString());
        $this->assertSame(['approved', $t->id], [$s->fresh()->status, $s->fresh()->tenant_id]);
        Mail::assertSent(TrialApproved::class, fn ($m) => $m->hasTo('andrea@example.com') && $m->username === 'abaptiste'
            && str_contains($m->render(), 'https://sunrise.ttmed.app/login') && str_contains($m->render(), $m->password));
    }

    public function test_support_staff_can_view_but_not_approve(): void
    {
        Mail::fake();
        $this->send($this->form());
        $support = PlatformUser::forceCreate(['uuid' => (string) Str::uuid(), 'name' => 'Help', 'email' => 'help@ttmed.app', 'password' => bcrypt('x'), 'role' => 'support', 'is_active' => true]);
        Livewire::actingAs($support, 'platform')->test(SignupShow::class, ['uuid' => SignupRequest::sole()->uuid])
            ->assertDontSee('Approve and create centre')->call('approve')->assertForbidden();
        $this->assertSame(0, Tenant::count());
    }

    public function test_platform_mail_settings_are_super_admin_only_and_send_everything_through_smtp2go(): void
    {
        $admin = PlatformUser::forceCreate(['uuid' => (string) Str::uuid(), 'name' => 'Admin', 'email' => 'a@ttmed.app', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true]);
        Livewire::actingAs($admin, 'platform')->test(PlatformSettingsPage::class)->assertForbidden();

        Livewire::actingAs($this->super, 'platform')->test(PlatformSettingsPage::class)
            ->set('mailEnabled', true)->set('mailUsername', 'ttmed-smtp')->call('saveMail')->assertHasErrors('mailPassword')
            ->set('mailPassword', 'pa55word-smtp2go')->call('saveMail')->assertHasNoErrors()->assertSet('mailPassword', '')
            ->assertSee('All TTMed email now goes through SMTP2GO');
        $stored = DB::connection('platform')->table('platform_settings')->where('key', 'mail.password')->value('value');
        $this->assertStringNotContainsString('pa55word', $stored);

        app(PlatformMail::class)->apply();
        $this->assertSame(['smtp', 'mail.smtp2go.com', 2525, 'ttmed-smtp', 'pa55word-smtp2go', 'noreply@ttmed.app'], [
            config('mail.default'), config('mail.mailers.smtp.host'), config('mail.mailers.smtp.port'),
            config('mail.mailers.smtp.username'), config('mail.mailers.smtp.password'), config('mail.from.address'),
        ]);
    }

    public function test_a_centres_email_comes_from_noreply_in_the_centres_name_with_replies_to_the_centre(): void
    {
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        $t = new Tenant();
        $t->forceFill(['id' => 9, 'uuid' => 'u-9', 'code' => 'shiva', 'name' => 'Shiva Medical Centre', 'status' => 'active']);
        app(\App\Tenancy\TenantContext::class)->set($t);
        app(\App\Services\CentreSettingsService::class)->set('centre_email', 'frontdesk@shiva.tt');

        config(['mail.default' => 'array']);
        Mail::raw('Hello', fn ($m) => app(PlatformMail::class)->asCentre($m)->to('patient@example.com')->subject('Reminder'));
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('noreply@ttmed.app', $sent->getFrom()[0]->getAddress());
        $this->assertSame('Shiva Medical Centre', $sent->getFrom()[0]->getName());
        $this->assertSame('frontdesk@shiva.tt', $sent->getReplyTo()[0]->getAddress());
    }

    public function test_contact_and_demo_messages_go_to_the_addresses_set_in_platform_settings(): void
    {
        Mail::fake();
        Livewire::actingAs($this->super, 'platform')->test(PlatformSettingsPage::class)
            ->assertSet('notifyEmails', 'sales@chakraltd.com')
            ->set('notifyEmails', 'sales@chakraltd.com, not-an-email')->call('saveSignups')->assertHasErrors('notifyEmails')
            ->set('notifyEmails', 'sales@chakraltd.com, owner@ttmed.app')->call('saveSignups')->assertHasNoErrors();

        $this->send(['type' => 'contact', 'contact_name' => 'Ravi Singh', 'email' => 'ravi@example.com', 'message' => 'How much for two branches?',
            'started' => (string) (now()->getTimestampMs() - 30000)])->assertOk()->assertJson(['ok' => true]);
        $c = SignupRequest::sole();
        $this->assertSame(['contact', 'new', null], [$c->type, $c->status, $c->centre_name]);
        Mail::assertSent(SignupReceived::class, fn ($m) => $m->hasTo('sales@chakraltd.com') && $m->hasTo('owner@ttmed.app')
            && $m->envelope()->subject === 'Website message from Ravi Singh' && str_contains($m->render(), 'How much for two branches?'));
        Mail::assertSent(SignupThanks::class, fn ($m) => $m->hasTo('ravi@example.com') && $m->envelope()->subject === 'Thanks for contacting TTMed');

        // A contact message needs the message itself; no centre or phone needed.
        $this->send(['type' => 'contact', 'contact_name' => 'Ravi Singh', 'email' => 'other@example.com', 'message' => ''])
            ->assertStatus(422)->assertJsonPath('errors.message.0', 'Please write your message.');

        $this->send($this->form(['type' => 'demo', 'email' => 'demo@example.com', 'preferred_time' => 'Mornings']))->assertOk();
        Mail::assertSent(SignupReceived::class, fn ($m) => $m->envelope()->subject === 'Demo request: Sunrise Family Clinic' && $m->hasTo('owner@ttmed.app'));

        // Contact messages can't be "approved" into a centre.
        Livewire::actingAs($this->super, 'platform')->test(SignupShow::class, ['uuid' => $c->uuid])->assertDontSee('Approve and create centre');
    }
}
