<?php

namespace App\Http;

use Illuminate\Http\Request;

/**
 * Decides where an unauthenticated visitor is sent: the platform admin login
 * on platform.<domain>, otherwise the medical centre's own login page.
 */
final class GuestRedirect
{
    public static function isPlatform(Request $request): bool
    {
        return $request->getHost() === config('tenancy.platform_subdomain') . '.' . config('tenancy.domain');
    }

    public static function loginUrl(Request $request): string
    {
        return self::isPlatform($request) ? route('platform.login') : route('tenant.login');
    }

    public static function message(Request $request): string
    {
        return self::isPlatform($request)
            ? 'Please log in to continue.'
            : 'Please log in to access the medical centre.';
    }
}
