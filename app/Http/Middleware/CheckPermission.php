<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = Auth::guard('tenant')->user();

        if (! $user) {
            // Throw AuthenticationException so the global handler redirects to login.
            throw new AuthenticationException('Unauthenticated.', ['tenant']);
        }

        if (! $user->hasPermission($permission)) {
            abort(403, 'You do not have permission to view this page.');
        }

        return $next($request);
    }
}
