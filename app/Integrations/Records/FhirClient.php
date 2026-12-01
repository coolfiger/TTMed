<?php

namespace App\Integrations\Records;

use App\Models\Tenant\ExternalRecordSource;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Minimal FHIR R4 REST client: authenticated search with paging, and Bulk Data $export.
 * Only talks to the host configured for the source; "next" links and export file URLs on any
 * other host are refused, as are private/loopback addresses outside local development.
 */
class FhirClient
{
    private ?string $token = null;
    private string $base;
    private string $host;

    public function __construct(private ExternalRecordSource $source)
    {
        $this->base = rtrim((string) $source->base_url, '/');
        self::assertSafeUrl($this->base);
        $this->host = strtolower(parse_url($this->base, PHP_URL_HOST));
    }

    public static function assertSafeUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (!$host || !in_array($scheme, ['https', 'http'], true)) throw new RecordFormatException('The FHIR base URL is not a valid web address.');
        if (app()->environment('local', 'testing')) return;
        if ($scheme !== 'https') throw new RecordFormatException('The FHIR server must use HTTPS.');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) throw new RecordFormatException("Could not resolve {$host}.");
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RecordFormatException('The FHIR server address points to a private network, which is not allowed.');
            }
        }
    }

    private function http(): PendingRequest
    {
        $req = Http::withHeaders(['Accept' => 'application/fhir+json'])->timeout(120)->retry(2, 2000, throw: false);
        return match ($this->source->auth_type) {
            'bearer'        => $req->withToken((string) $this->source->secret('token')),
            'basic'         => $req->withBasicAuth((string) $this->source->setting('username'), (string) $this->source->secret('password')),
            'oauth2_client' => $req->withToken($this->accessToken()),
            default         => $req,
        };
    }

    private function accessToken(): string
    {
        if ($this->token) return $this->token;
        $url = (string) $this->source->setting('token_url');
        self::assertSafeUrl($url);
        $res = Http::asForm()->timeout(30)->post($url, array_filter([
            'grant_type'    => 'client_credentials',
            'client_id'     => $this->source->setting('client_id'),
            'client_secret' => $this->source->secret('client_secret'),
            'scope'         => $this->source->setting('scope'),
        ]));
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RecordFormatException('Could not get an access token (HTTP ' . $res->status() . ').');
        }
        return $this->token = $res->json('access_token');
    }

    private function sameHost(string $url): string
    {
        if (strtolower((string) parse_url($url, PHP_URL_HOST)) !== $this->host) {
            throw new RecordFormatException('The FHIR server returned a link to a different host; refusing to follow it.');
        }
        return $url;
    }

    /** Search one resource type, following paging. Yields resources. */
    public function search(string $type, array $query, int $maxPages = 200): \Generator
    {
        $url = $this->base . '/' . $type . '?' . http_build_query($query + ['_count' => 100]);
        for ($page = 0; $url && $page < $maxPages; $page++) {
            $res = $this->http()->get($url);
            if (!$res->successful()) {
                throw new RecordFormatException("{$type} search failed (HTTP {$res->status()}).");
            }
            foreach ($res->json('entry') ?? [] as $e) {
                if (($e['search']['mode'] ?? 'match') === 'match' && isset($e['resource'])) yield $e['resource'];
            }
            $url = null;
            foreach ($res->json('link') ?? [] as $l) {
                if (($l['relation'] ?? '') === 'next' && !empty($l['url'])) $url = $this->sameHost($l['url']);
            }
        }
    }

    public function metadata(): array
    {
        $res = $this->http()->timeout(20)->get($this->base . '/metadata');
        if (!$res->successful()) throw new RecordFormatException('The server did not return a capability statement (HTTP ' . $res->status() . ').');
        if ($res->json('resourceType') !== 'CapabilityStatement') throw new RecordFormatException('That URL does not look like a FHIR server.');
        return ['fhirVersion' => $res->json('fhirVersion'), 'software' => $res->json('software.name')];
    }

    /**
     * Bulk Data $export (Group or system level). Waits for the export to finish and yields
     * resources from each NDJSON file.
     */
    public function bulkExport(array $types, ?string $since, int $maxWaitSeconds = 3600): \Generator
    {
        $group = trim((string) $this->source->setting('group_id'));
        $kick = $this->base . ($group ? '/Group/' . rawurlencode($group) : '') . '/$export?' . http_build_query(array_filter([
            '_type' => implode(',', $types), '_since' => $since,
        ]));
        $res = $this->http()->withHeaders(['Prefer' => 'respond-async'])->get($kick);
        if ($res->status() !== 202 || !$res->header('Content-Location')) {
            throw new RecordFormatException('The server did not accept the bulk export request (HTTP ' . $res->status() . ').');
        }
        $status = $this->sameHost($res->header('Content-Location'));

        $waited = 0;
        while (true) {
            $poll = $this->http()->get($status);
            if ($poll->status() === 200) break;
            if ($poll->status() !== 202) throw new RecordFormatException('Bulk export failed (HTTP ' . $poll->status() . ').');
            if ($waited >= $maxWaitSeconds) throw new RecordFormatException('Bulk export did not finish within an hour.');
            $delay = max(5, min(120, (int) ($poll->header('Retry-After') ?: 15)));
            sleep($delay);
            $waited += $delay;
        }

        foreach ($poll->json('output') ?? [] as $file) {
            $url = $this->sameHost($file['url'] ?? '');
            $data = $this->http()->withHeaders(['Accept' => 'application/fhir+ndjson'])->timeout(600)->get($url);
            if (!$data->successful()) throw new RecordFormatException('Could not download ' . ($file['type'] ?? 'export file') . '.');
            foreach (preg_split('/\r?\n/', $data->body()) as $line) {
                if (trim($line) !== '' && is_array($r = json_decode($line, true))) yield $r;
            }
        }
        try { $this->http()->delete($status); } catch (\Throwable) {}
    }
}
