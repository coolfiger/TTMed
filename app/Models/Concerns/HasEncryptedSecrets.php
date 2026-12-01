<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Crypt;

/**
 * Secrets (API keys, client secrets, passwords) live in one Crypt-encrypted JSON column.
 * They are never cast, serialised or sent to the browser; the UI only learns whether one is set.
 */
trait HasEncryptedSecrets
{
    public function secrets(): array
    {
        if (!$this->secrets_encrypted) return [];
        try {
            return json_decode(Crypt::decryptString($this->secrets_encrypted), true) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function secret(string $key): ?string
    {
        $v = $this->secrets()[$key] ?? null;
        return $v === '' ? null : $v;
    }

    public function hasSecret(string $key): bool
    {
        return $this->secret($key) !== null;
    }

    /** Blank values leave the stored secret unchanged; null removes it. */
    public function putSecrets(array $values): void
    {
        $current = $this->secrets();
        foreach ($values as $k => $v) {
            if ($v === null) unset($current[$k]);
            elseif (trim((string) $v) !== '') $current[$k] = trim((string) $v);
        }
        $this->secrets_encrypted = $current ? Crypt::encryptString(json_encode($current)) : null;
    }
}
