<?php

namespace Tests\Feature\Authentication;

use App\Http\GuestRedirect;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Regression: a logged-out visitor on a protected page must be redirected to the
 * right login page, never a 500. Laravel's default guest redirect looks for a route
 * named "login", which this app does not define.
 */
class GuestRedirectTest extends TestCase
{
    public function test_guest_on_protected_platform_page_is_redirected_not_500(): void
    {
        $host = config('tenancy.platform_subdomain') . '.' . config('tenancy.domain');
        $response = $this->get("https://{$host}/dashboard");

        $response->assertRedirect(route('platform.login'));
        $response->assertSessionHas('error', 'Please log in to continue.');
    }

    public function test_livewire_request_gets_401_json_not_redirect(): void
    {
        $host = config('tenancy.platform_subdomain') . '.' . config('tenancy.domain');
        $this->get("https://{$host}/dashboard", ['X-Livewire' => 'true', 'Accept' => 'application/json'])
            ->assertStatus(401);
    }

    public function test_login_target_depends_on_host(): void
    {
        $platform = Request::create('https://' . config('tenancy.platform_subdomain') . '.' . config('tenancy.domain') . '/x');
        $centre = Request::create('https://shiva.' . config('tenancy.domain') . '/patients');

        $this->assertSame(route('platform.login'), GuestRedirect::loginUrl($platform));
        $this->assertSame(route('tenant.login'), GuestRedirect::loginUrl($centre));
        $this->assertSame('Please log in to access the medical centre.', GuestRedirect::message($centre));
    }
}
