<?php

namespace Tests\Feature\Branding;

use App\Branding\Branding;
use App\Branding\BrandingException;
use App\Http\Controllers\Tenant\BrandingLogoController;
use App\Livewire\Tenant\Settings\CentreSettings;
use App\Models\Platform\Tenant;
use App\Models\Tenant\DocumentTemplate;
use App\Models\Tenant\User;
use App\Services\DocumentTemplateService;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
        Storage::fake('local');
        $this->centre('shiva', 'Shiva Medical Centre');
        $this->admin = $this->user(['settings.view', 'settings.manage']);
    }

    private function centre(string $code, string $name): Tenant
    {
        $t = new Tenant();
        $t->forceFill(['id' => crc32($code) % 1000, 'uuid' => "uuid-{$code}", 'code' => $code, 'name' => $name, 'status' => 'active']);
        app(TenantContext::class)->set($t);
        return $t;
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    /** A wide logo with lots of empty white space around it, like most exported logos. */
    private function logoFile(): UploadedFile
    {
        $img = imagecreatetruecolor(1000, 600);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 200, 250, 799, 349, imagecolorallocate($img, 20, 60, 120));
        ob_start();
        imagepng($img);
        return UploadedFile::fake()->createWithContent('centre-logo.png', ob_get_clean());
    }

    private function guestPage(): string
    {
        return view('layouts.guest', ['slot' => new HtmlString('<form>sign in</form>')])->render();
    }

    private function branding(): Branding
    {
        return app(Branding::class);
    }

    public function test_ttmed_logo_is_the_default_everywhere(): void
    {
        $this->assertFalse($this->branding()->active());
        $page = $this->guestPage();
        $this->assertStringContainsString('images/brand/ttmed-logo.svg', $page);
        $this->assertStringContainsString('favicon.svg', $page);
        $this->assertStringNotContainsString('Powered by TTMed', $page);
        $this->assertSame('', $this->branding()->documentImg());
    }

    public function test_upload_makes_screen_document_and_icon_copies_and_switches_it_on(): void
    {
        Livewire::actingAs($this->admin, 'tenant')->test(CentreSettings::class)
            ->set('activeTab', 'branding')
            ->set('logoFile', $this->logoFile())
            ->assertSet('customLogo', true)->assertSet('hasLogo', true)->assertSet('brandingError', '');

        $b = $this->branding();
        $this->assertTrue($b->active());
        foreach (['logo', 'document', 'icon'] as $v) Storage::disk('local')->assertExists("tenants/shiva/branding/{$v}.png");

        // Empty space is trimmed, the document copy fits a letterhead and the icon is square.
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get('tenants/shiva/branding/logo.png'));
        $this->assertLessThan(700, $w);
        $this->assertLessThan(200, $h);
        [$dw, $dh] = getimagesizefromstring(Storage::disk('local')->get('tenants/shiva/branding/document.png'));
        $this->assertLessThanOrEqual(600, $dw);
        $this->assertLessThanOrEqual(180, $dh);
        $this->assertSame([64, 64], array_slice(getimagesizefromstring(Storage::disk('local')->get('tenants/shiva/branding/icon.png')), 0, 2));

        $page = $this->guestPage();
        $this->assertStringContainsString('/branding/logo/logo?v=', $page);
        $this->assertStringContainsString('/branding/logo/icon?v=', $page, 'browser tab uses the centre icon');
        $this->assertStringContainsString('Powered by TTMed', $page);
        $this->assertStringNotContainsString('ttmed-logo.svg', $page);

        $res = app(BrandingLogoController::class)('logo', $b);
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
    }

    public function test_switching_off_restores_ttmed_and_keeps_the_upload(): void
    {
        $file = $this->logoFile();
        $this->branding()->store($file->getRealPath());
        Livewire::actingAs($this->admin, 'tenant')->test(CentreSettings::class)
            ->set('activeTab', 'branding')->set('customLogo', false)->assertSet('hasLogo', true);

        $b = $this->branding();
        $this->assertFalse($b->active());
        $this->assertTrue($b->hasUpload());
        $this->assertStringContainsString('ttmed-logo.svg', $this->guestPage());
        try {
            app(BrandingLogoController::class)('logo', $b);
            $this->fail('logo should not be served while switched off');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_documents_carry_the_centre_logo_only_when_switched_on(): void
    {
        $tpl = new DocumentTemplate(['type' => 'prescription', 'body_html' => '<div><div class="name">{{branch_name}}</div></div>']);
        $svc = app(DocumentTemplateService::class);
        $this->assertSame('<div><div class="name">Shiva Main</div></div>', $svc->fillTokens($tpl, ['branch_name' => 'Shiva Main']));

        $file = $this->logoFile();
        $this->branding()->store($file->getRealPath());
        $out = $svc->fillTokens($tpl, ['branch_name' => 'Shiva Main']);
        $this->assertStringContainsString('<img src="data:image/png;base64,', $out, 'logo added above the centre name');
        $this->assertLessThan(strpos($out, 'Shiva Main'), strpos($out, '<img'));

        // A template that places the logo itself gets it there, once.
        $placed = new DocumentTemplate(['type' => 'prescription', 'body_html' => '<header>{{centre_logo}}</header><p>{{branch_name}}</p>']);
        $out = $svc->fillTokens($placed, ['branch_name' => 'Shiva Main']);
        $this->assertSame(1, substr_count($out, '<img'));
        $this->assertStringStartsWith('<header><div class="centre-logo"', $out);
    }

    public function test_only_real_images_are_accepted_and_only_by_settings_managers(): void
    {
        $fake = tempnam(sys_get_temp_dir(), 'x') . '.png';
        file_put_contents($fake, '<svg onload="alert(1)"></svg>');
        try {
            $this->branding()->store($fake);
            $this->fail('should refuse');
        } catch (BrandingException $e) {
            $this->assertStringContainsString('PNG, JPG or WebP', $e->getMessage());
        }
        @unlink($fake);

        $viewer = $this->user(['settings.view']);
        Livewire::actingAs($viewer, 'tenant')->test(CentreSettings::class)
            ->set('activeTab', 'branding')->set('logoFile', $this->logoFile())->assertForbidden();
        $this->assertFalse($this->branding()->hasUpload());
    }

    public function test_one_centres_logo_never_shows_for_another(): void
    {
        $file = $this->logoFile();
        $this->branding()->store($file->getRealPath());
        $this->assertTrue($this->branding()->active());

        $this->centre('chakra', 'Chakra Clinic');
        $other = $this->branding();
        $this->assertSame('tenants/chakra/branding/logo.png', $other->path('logo'));
        $this->assertFalse($other->hasUpload(), 'files are kept per centre');
    }

    public function test_error_pages_show_the_ttmed_logo_without_needing_the_app(): void
    {
        foreach (['401', '403', '404', '419', '429', '500', '503', 'tenant-not-found', 'tenant-inactive'] as $page) {
            $html = view("errors.{$page}")->render();
            $this->assertStringContainsString('aria-label="TTMed"', $html, $page);
            $this->assertStringNotContainsString('build/assets', $html, "{$page} must not depend on compiled assets");
        }
        $static = file_get_contents(public_path('ttmed-error.html'));
        $this->assertStringContainsString('aria-label="TTMed"', $static);
    }
}
