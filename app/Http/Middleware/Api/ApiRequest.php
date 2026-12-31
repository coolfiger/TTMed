<?php

namespace App\Http\Middleware\Api;

use App\Api\ApiContext;
use App\Api\ApiResponse;
use App\Models\Platform\Tenant;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * First for every API request: give it an id, find the centre from the address it was sent to
 * (never from a session, cookie or anything the caller says), and log the request afterwards.
 */
class ApiRequest
{
    public function __construct(private TenantContext $tenants, private TenantDatabaseManager $db) {}

    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $ctx = new ApiContext();
        $ctx->requestId = (string) Str::ulid();
        app()->instance(ApiContext::class, $ctx);
        $request->headers->set('Accept', 'application/json');

        if (app()->environment('production') && !$request->secure()) {
            return ApiResponse::error('https_required', 'Use https.', 403);
        }
        $tenant = $this->tenant($request->getHost());
        if (!$tenant) return ApiResponse::error('not_found', 'There is no medical centre at this address.', 404);
        $this->tenants->set($tenant);
        $this->db->connect($tenant);
        // Times go out in the centre's own time zone (with its offset), as on its screens.
        $tz = (string) app(\App\Services\CentreSettingsService::class)->get('timezone', 'America/Port_of_Spain');
        if (in_array($tz, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $tz]);
            date_default_timezone_set($tz);
        }

        $response = $next($request);

        try {
            $this->log($request, $response, $ctx, $start);
        } catch (\Throwable $e) {
            report($e);
        }
        return $response;
    }

    private function tenant(string $host): ?Tenant
    {
        $domain = config('tenancy.domain');
        $host = strtolower($host);
        $q = Tenant::query()->whereIn('status', ['active', 'trial']);
        if (str_ends_with($host, '.' . $domain)) {
            $code = substr($host, 0, -strlen('.' . $domain));
            if ($code === '' || str_contains($code, '.') || $code === config('tenancy.platform_subdomain')) return null;
            return $q->where('code', $code)->first();
        }
        return $host !== $domain ? $q->where('custom_domain', $host)->first() : null;
    }

    private function log(Request $request, Response $response, ApiContext $ctx, float $start): void
    {
        $query = collect($request->query())->except(['client_secret'])->map(fn ($v) => is_array($v) ? json_encode($v) : (string) $v)
            ->map(fn ($v, $k) => "{$k}={$v}")->implode('&');
        DB::connection('tenant')->table('api_request_logs')->insert([
            'api_client_id' => $ctx->client?->id,
            'client_ref' => $ctx->client?->client_id ?? mb_substr((string) $request->attributes->get('api_client_ref', ''), 0, 40) ?: null,
            'method' => $request->method(), 'path' => mb_substr('/' . ltrim($request->path(), '/'), 0, 255),
            'query' => $query !== '' ? mb_substr($query, 0, 500) : null,
            'status' => $response->getStatusCode(), 'outcome' => mb_substr((string) $request->attributes->get('api_outcome', $response->getStatusCode() < 400 ? 'ok' : 'error'), 0, 30),
            'ip' => $request->ip(), 'records' => $ctx->records,
            'patient_ids' => $ctx->patients ? json_encode(array_slice(array_keys($ctx->patients), 0, 1000)) : null,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000), 'request_id' => $ctx->requestId, 'created_at' => now(),
        ]);
    }
}
