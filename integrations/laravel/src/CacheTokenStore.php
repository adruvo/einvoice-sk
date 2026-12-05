<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Laravel;

use Adruvo\EInvoice\Sapi\TokenStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;

final class CacheTokenStore implements TokenStore
{
    public function __construct(private readonly Repository $cache, private readonly StringEncrypter $encrypter) {}

    public function get(string $key): ?string
    {
        $value = $this->cache->get($key);
        try {
            return is_string($value) ? $this->encrypter->decryptString($value) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    public function set(string $key, #[\SensitiveParameter] string $token, int $seconds): void
    {
        $this->cache->put($key, $this->encrypter->encryptString($token), $seconds);
    }

    public function forget(string $key): void
    {
        $this->cache->forget($key);
    }
}
