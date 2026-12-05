<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Bundle;

use Adruvo\EInvoice\Sapi\TokenStore;
use Psr\Cache\CacheItemPoolInterface;

final class CacheTokenStore implements TokenStore
{
    public function __construct(private readonly CacheItemPoolInterface $cache) {}

    public function get(string $key): ?string
    {
        $value = $this->cache->getItem($key)->get();

        return is_string($value) ? $value : null;
    }

    public function set(string $key, #[\SensitiveParameter] string $token, int $seconds): void
    {
        $this->cache->save($this->cache->getItem($key)->set($token)->expiresAfter($seconds));
    }

    public function forget(string $key): void
    {
        $this->cache->deleteItem($key);
    }
}
