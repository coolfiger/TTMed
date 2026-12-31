<?php

namespace App\Http\Controllers\Api\V1;

use App\Api\ApiContext;
use App\Api\ApiCredentials;
use App\Api\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\Tenant\ApiClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * OAuth 2.0 client credentials (RFC 6749 section 4.4).
 * POST /api/v1/oauth/token with grant_type=client_credentials and the client id and secret,
 * either as HTTP Basic authentication or as client_id / client_secret in the body.
 */
class TokenController extends Controller
{
    private const FAILS = 10;          // wrong secrets per credential …
    private const FAIL_WINDOW = 900;   // … within 15 minutes locks it for 15 minutes
    private const DUMMY_HASH = '$2y$12$SPY2hQc/.f6SmLVCAF8ZvuduIOQ1WecbbFnQOkmg3KLOy.m1pOx26'; // bcrypt of nothing in use

    public function token(Request $request, ApiCredentials $credentials)
    {
        $deny = function (string $outcome, string $code, string $message, int $status, array $headers = []) use ($request) {
            $request->attributes->set('api_outcome', $outcome);
            // OAuth error format, plus our request id.
            return response()->json(['error' => $code, 'error_description' => $message, 'request_id' => app(ApiContext::class)->requestId], $status,
                $headers + ApiResponse::HEADERS);
        };
        if (!$credentials->enabled()) return $deny('api_off', 'temporarily_unavailable', "This medical centre's API is switched off.", 503);

        $centre = app(\App\Tenancy\TenantContext::class)->get()->code;
        $ipKey = "api-token-ip:{$centre}:" . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) return $deny('rate_limited', 'slow_down', 'Too many token requests from this address. Wait a minute.', 429, ['Retry-After' => '60']);
        RateLimiter::hit($ipKey, 60);

        if ($request->input('grant_type') !== 'client_credentials') {
            return $deny('bad_grant', 'unsupported_grant_type', 'Only grant_type=client_credentials is supported.', 400);
        }
        [$id, $secret] = $this->credentialsFrom($request);
        $request->attributes->set('api_client_ref', $id);
        if ($id === '' || $secret === '') return $deny('no_credentials', 'invalid_client', 'Send the client id and secret.', 401, ['WWW-Authenticate' => 'Basic realm="TTMed API"']);

        $failKey = "api-token-fail:{$centre}:" . hash('sha256', $id);
        if (RateLimiter::tooManyAttempts($failKey, self::FAILS)) {
            return $deny('locked', 'invalid_client', 'Too many wrong secrets for this client. Try again in ' . ceil(RateLimiter::availableIn($failKey) / 60) . ' minutes.', 429);
        }
        $client = ApiClient::on('tenant')->where('client_id', $id)->first();
        // Check the secret even for an unknown client, so the response time doesn't reveal which ids exist.
        $ok = $client ? $credentials->secretMatches($client, $secret) : (password_verify($secret, self::DUMMY_HASH) && false);
        if (!$client || !$ok) {
            RateLimiter::hit($failKey, self::FAIL_WINDOW);
            return $deny('bad_secret', 'invalid_client', 'The client id or secret is wrong.', 401, ['WWW-Authenticate' => 'Basic realm="TTMed API"']);
        }
        app(ApiContext::class)->client = $client;
        if (!$client->usable()) return $deny('client_' . $client->status(), 'invalid_client', 'This credential is ' . $client->status() . '.', 401);
        if (!ApiCredentials::ipAllowed($client, $request->ip())) return $deny('ip_blocked', 'access_denied', 'Requests from this IP address are not allowed for this credential.', 403);

        RateLimiter::clear($failKey);
        $t = $credentials->issueToken($client, $request->ip());
        $request->attributes->set('api_outcome', 'token_issued');
        return response()->json(['access_token' => $t['token'], 'token_type' => 'Bearer', 'expires_in' => $t['expires_in'],
            'scope' => implode(' ', $client->scopes)], 200, ApiResponse::HEADERS + ['X-Request-Id' => app(ApiContext::class)->requestId]);
    }

    /** POST /api/v1/oauth/revoke (RFC 7009): the token in the Authorization header or the body stops working. */
    public function revoke(Request $request, ApiCredentials $credentials)
    {
        $token = (string) $request->input('token', '');
        if ($token === '' && preg_match('/^Bearer\s+(\S+)$/i', (string) $request->header('Authorization'), $m)) $token = $m[1];
        if ($token !== '') {
            app(ApiContext::class)->client = $credentials->clientForToken($token);
            $credentials->revokeToken($token);
        }
        $request->attributes->set('api_outcome', 'token_revoked');
        return response()->json(['revoked' => true], 200, ApiResponse::HEADERS);
    }

    private function credentialsFrom(Request $request): array
    {
        $h = (string) $request->header('Authorization', '');
        if (preg_match('/^Basic\s+(\S+)$/i', $h, $m)) {
            $pair = base64_decode($m[1], true);
            if ($pair !== false && str_contains($pair, ':')) {
                [$id, $secret] = explode(':', $pair, 2);
                return [urldecode($id), urldecode($secret)];
            }
        }
        return [(string) $request->input('client_id', ''), (string) $request->input('client_secret', '')];
    }
}
