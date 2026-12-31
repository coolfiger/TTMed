<?php

namespace App\Api;

use App\Models\Tenant\ApiClient;
use App\Models\Tenant\User;
use App\Platform\PlatformSettings;
use App\Services\AuditService;
use App\Services\CentreSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Credentials for other software, and the short-lived tokens they are exchanged for.
 *
 * A secret is shown once and stored only as a hash. Tokens last TOKEN_MINUTES and are stored
 * only as sha256 hashes. Every credential belongs to this centre's database alone, so a token
 * can't be used at any other centre: the other centre's database simply doesn't contain it.
 */
class ApiCredentials
{
    public const TOKEN_MINUTES = 15;
    public const ROTATION_HOURS = 24;
    public const MAX_DAYS = 730;

    public function __construct(private AuditService $audit, private CentreSettingsService $settings, private PlatformSettings $platform) {}

    /** Whether the API is switched on for this centre (by the centre) and for everyone (by TTMed). */
    public function enabled(): bool
    {
        return (bool) $this->settings->get('api.enabled', false) && (string) $this->platform->get('api.enabled', '1') !== '0';
    }

    /** @return array{client: ApiClient, secret: string} */
    public function create(User $by, array $d): array
    {
        $data = $this->clean($d);
        $secret = self::secret();
        $client = ApiClient::on('tenant')->create($data + [
            'client_id' => 'ttm_cl_' . strtolower(Str::random(24)),
            'secret_hash' => Hash::make($secret), 'secret_hint' => substr($secret, -4),
            'is_active' => true, 'created_by' => $by->id,
        ]);
        $this->audit->logTenant('api.client_created', 'ApiClient', $client->id, null, $this->summary($client), "API credential created: {$client->name}");
        return ['client' => $client, 'secret' => $secret];
    }

    public function update(User $by, ApiClient $client, array $d): ApiClient
    {
        if ($client->revoked_at) throw new ApiException('A revoked credential can\'t be changed. Create a new one.');
        $old = $this->summary($client);
        $client->update($this->clean($d));
        // What it may read changed: tokens issued under the old rules stop working now.
        DB::connection('tenant')->table('api_tokens')->where('api_client_id', $client->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->audit->logTenant('api.client_updated', 'ApiClient', $client->id, $old, $this->summary($client), "API credential changed: {$client->name}");
        return $client;
    }

    private function clean(array $d): array
    {
        $name = trim((string) ($d['name'] ?? ''));
        if (mb_strlen($name) < 2) throw new ApiException('Give the credential a name, such as the software it is for.');
        $scopes = ApiScopes::valid((array) ($d['scopes'] ?? []));
        if (!$scopes) throw new ApiException('Choose at least one kind of information it may read.');
        $identity = array_key_exists($d['identity'] ?? '', ApiScopes::IDENTITY) ? $d['identity'] : 'none';
        if (in_array('patients', $scopes, true) && $identity === 'none') {
            throw new ApiException('Sharing the patient list needs patients to be identified. Choose "Name and number" or "Full details", or untick Patients.');
        }
        $ips = $this->ips((array) ($d['ips'] ?? []), !empty($d['any_ip']));
        try {
            $expires = Carbon::parse((string) ($d['expires_on'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            throw new ApiException('Choose when the credential expires.');
        }
        if ($expires->lt(today()) || $expires->gt(today()->addDays(self::MAX_DAYS))) throw new ApiException('The expiry date must be between today and two years from now.');
        $rate = (int) ($d['rate_limit'] ?? 120);
        if ($rate < 10 || $rate > 1200) throw new ApiException('The limit must be between 10 and 1,200 requests a minute.');
        $branches = array_values(array_unique(array_map('intval', array_filter((array) ($d['branch_ids'] ?? [])))));
        if ($branches && DB::connection('tenant')->table('branches')->whereIn('id', $branches)->count() !== count($branches)) throw new ApiException('Choose branches from the list.');
        return ['name' => mb_substr($name, 0, 120), 'purpose' => mb_substr(trim((string) ($d['purpose'] ?? '')), 0, 500) ?: null,
            'scopes' => $scopes, 'identity' => $identity, 'ip_allowlist' => $ips, 'expires_on' => $expires->toDateString(),
            'rate_limit' => $rate, 'branch_ids' => $branches ?: null];
    }

    /** IP addresses and ranges (CIDR) the software may call from. */
    private function ips(array $lines, bool $any): array
    {
        if ($any) return ['0.0.0.0/0', '::/0'];
        $out = [];
        foreach ($lines as $line) {
            foreach (preg_split('/[\s,;]+/', (string) $line) as $ip) {
                if ($ip === '') continue;
                [$addr, $bits] = array_pad(explode('/', $ip, 2), 2, null);
                $v4 = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
                $v6 = filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
                if ((!$v4 && !$v6) || ($bits !== null && (!ctype_digit($bits) || (int) $bits > ($v4 ? 32 : 128)))) {
                    throw new ApiException("\"{$ip}\" isn't an IP address or range (for example 203.0.113.10 or 203.0.113.0/24).");
                }
                if ($bits !== null && (int) $bits === 0) throw new ApiException('To allow any address, tick "Any address" instead of entering /0.');
                $out[] = $ip;
            }
        }
        if (!$out) throw new ApiException('Enter the IP address the software calls from, or tick "Any address".');
        return array_values(array_unique($out));
    }

    /** A new secret. The old one keeps working for ROTATION_HOURS so the software can switch over. */
    public function rotate(User $by, ApiClient $client): string
    {
        if (!$client->usable()) throw new ApiException('Only an active credential can be given a new secret.');
        $secret = self::secret();
        $client->update(['previous_secret_hash' => $client->secret_hash, 'previous_secret_until' => now()->addHours(self::ROTATION_HOURS),
            'secret_hash' => Hash::make($secret), 'secret_hint' => substr($secret, -4)]);
        $this->audit->logTenant('api.secret_rotated', 'ApiClient', $client->id, null, null, "New secret for API credential {$client->name}; the old one works for " . self::ROTATION_HOURS . ' more hours');
        return $secret;
    }

    /** End the old secret's grace period now (for example if it leaked). */
    public function endOldSecret(User $by, ApiClient $client): void
    {
        $client->update(['previous_secret_hash' => null, 'previous_secret_until' => null]);
        $this->audit->logTenant('api.old_secret_ended', 'ApiClient', $client->id, null, null, "Old secret stopped for API credential {$client->name}");
    }

    public function setActive(User $by, ApiClient $client, bool $active): void
    {
        if ($client->revoked_at) throw new ApiException('This credential was revoked.');
        $client->update(['is_active' => $active]);
        if (!$active) $this->revokeTokens($client);
        $this->audit->logTenant('api.client_' . ($active ? 'resumed' : 'paused'), 'ApiClient', $client->id, null, null, 'API credential ' . ($active ? 'resumed' : 'paused') . ": {$client->name}");
    }

    /** Permanently. Its tokens stop working immediately. */
    public function revoke(User $by, ApiClient $client): void
    {
        $client->update(['is_active' => false, 'revoked_at' => now(), 'revoked_by' => $by->id, 'previous_secret_hash' => null, 'previous_secret_until' => null]);
        $this->revokeTokens($client);
        $this->audit->logTenant('api.client_revoked', 'ApiClient', $client->id, null, null, "API credential revoked: {$client->name}");
    }

    private function revokeTokens(ApiClient $client): void
    {
        DB::connection('tenant')->table('api_tokens')->where('api_client_id', $client->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function secretMatches(ApiClient $client, string $secret): bool
    {
        if ($secret === '') return false;
        if (Hash::check($secret, $client->secret_hash)) return true;
        return $client->previous_secret_hash && $client->previous_secret_until?->isFuture() && Hash::check($secret, $client->previous_secret_hash);
    }

    public static function ipAllowed(ApiClient $client, ?string $ip): bool
    {
        return $ip !== null && IpUtils::checkIp($ip, $client->ip_allowlist ?? []);
    }

    /** @return array{token: string, expires_in: int} */
    public function issueToken(ApiClient $client, ?string $ip): array
    {
        $token = 'ttm_at_' . Str::random(48);
        DB::connection('tenant')->table('api_tokens')->insert([
            'api_client_id' => $client->id, 'token_hash' => hash('sha256', $token), 'ip' => $ip,
            'expires_at' => now()->addMinutes(self::TOKEN_MINUTES), 'created_at' => now(),
        ]);
        return ['token' => $token, 'expires_in' => self::TOKEN_MINUTES * 60];
    }

    /** The credential behind a token, if the token is current. */
    public function clientForToken(string $token): ?ApiClient
    {
        if (!str_starts_with($token, 'ttm_at_') || strlen($token) !== 55) return null;
        $row = DB::connection('tenant')->table('api_tokens')->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        return $row ? ApiClient::on('tenant')->find($row->api_client_id) : null;
    }

    public function revokeToken(string $token): void
    {
        DB::connection('tenant')->table('api_tokens')->where('token_hash', hash('sha256', $token))->update(['revoked_at' => now()]);
    }

    private static function secret(): string
    {
        return 'ttm_sk_' . Str::random(48);
    }

    private function summary(ApiClient $c): array
    {
        return ['name' => $c->name, 'scopes' => $c->scopes, 'identity' => $c->identity, 'branches' => $c->branch_ids, 'ips' => $c->ip_allowlist,
            'expires_on' => $c->expires_on?->toDateString(), 'rate_limit' => $c->rate_limit];
    }
}
