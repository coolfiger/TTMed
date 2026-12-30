<?php

namespace App\Platform;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-wide settings, set by platform admins in Platform → Settings.
 * Secrets (SMTP password, reCAPTCHA secret) are stored encrypted and never shown again.
 */
class PlatformSettings
{
    private const CACHE = 'platform_settings.all';

    /** @var array<string, array{value:?string, type:string}>|null */
    private ?array $rows = null;

    private function rows(): array
    {
        if ($this->rows !== null) return $this->rows;
        return $this->rows = Cache::remember(self::CACHE, 300, function () {
            try {
                if (!Schema::connection('platform')->hasTable('platform_settings')) return [];
                return DB::connection('platform')->table('platform_settings')->get(['key', 'value', 'type'])
                    ->mapWithKeys(fn ($r) => [$r->key => ['value' => $r->value, 'type' => $r->type]])->all();
            } catch (\Throwable) {
                return []; // no platform database yet (fresh install): fall back to .env
            }
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->rows()[$key] ?? null;
        if (!$row || $row['value'] === null || $row['value'] === '') return $default;
        return match ($row['type']) {
            'boolean' => in_array($row['value'], ['1', 'true', 'on'], true),
            'integer' => (int) $row['value'],
            'encrypted' => rescue(fn () => decrypt($row['value']), $default, false),
            default => $row['value'],
        };
    }

    /** TTMed's phone numbers, as shown in emails to new centres. */
    public const DEFAULT_PHONES = '(868) 289-0096 or (868) 610-1347';

    public function phones(): string
    {
        return (string) $this->get('contact.phones', self::DEFAULT_PHONES);
    }

    public function has(string $key): bool
    {
        $row = $this->rows()[$key] ?? null;
        return $row && $row['value'] !== null && $row['value'] !== '';
    }

    public function set(string $key, mixed $value, string $type = 'string'): void
    {
        $stored = match (true) {
            $value === null => null,
            $type === 'encrypted' => encrypt((string) $value),
            $type === 'boolean' => $value ? '1' : '0',
            default => (string) $value,
        };
        DB::connection('platform')->table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $stored, 'type' => $type, 'updated_at' => now(), 'created_at' => now()],
        );
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE);
        $this->rows = null;
    }
}
