<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiContext;
use App\Api\ApiCredentials;
use App\Api\ApiResponse;
use App\Api\ApiScopes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every data request: a current token, from a permitted address, for a credential that may read
 * this kind of information, within its rate limit. Usage: api.auth:billing
 */
class ApiAuth
{
    public function __construct(private ApiCredentials $credentials) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $deny = function (string $outcome, string $code, string $message, int $status, array $headers = []) use ($request) {
            $request->attributes->set('api_outcome', $outcome);
            return ApiResponse::error($code, $message, $status, $headers);
        };
        if (!$this->credentials->enabled()) return $deny('api_off', 'api_disabled', "This medical centre's API is switched off.", 503);

        $header = (string) $request->header('Authorization', '');
        if (!preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
            return $deny('no_token', 'invalid_token', 'Send an access token: Authorization: Bearer <token>.', 401, ['WWW-Authenticate' => 'Bearer']);
        }
        $client = $this->credentials->clientForToken($m[1]);
        if (!$client || !$client->usable()) {
            return $deny('bad_token', 'invalid_token', 'The access token is invalid or has expired. Request a new one.', 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }
        $ctx = app(ApiContext::class);
        $ctx->client = $client;
        if (!ApiCredentials::ipAllowed($client, $request->ip())) {
            return $deny('ip_blocked', 'ip_not_allowed', 'Requests from this IP address are not allowed for this credential.', 403);
        }
        if ($scope !== null && !$client->can($scope)) {
            $label = ApiScopes::AREAS[$scope][0] ?? $scope;
            return $deny('scope_denied', 'insufficient_scope', "This credential may not read {$label}.", 403, ['WWW-Authenticate' => 'Bearer error="insufficient_scope", scope="' . $scope . '"']);
        }
        $key = 'api:' . app(\App\Tenancy\TenantContext::class)->get()->code . ':' . $client->id;
        if (RateLimiter::tooManyAttempts($key, $client->rate_limit)) {
            $wait = RateLimiter::availableIn($key);
            return $deny('rate_limited', 'rate_limited', "Too many requests. Try again in {$wait} seconds.", 429, ['Retry-After' => (string) $wait]);
        }
        RateLimiter::hit($key, 60);

        if (!$client->last_used_at || $client->last_used_at->lt(now()->subMinute()) || $client->last_used_ip !== $request->ip()) {
            $client->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }
        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $client->rate_limit);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, RateLimiter::remaining($key, $client->rate_limit)));
        return $response;
    }
}
