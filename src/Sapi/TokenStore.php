<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

/** Keeps the access token between requests, so that the provider is not asked for a new one every time. */
interface TokenStore
{
    public function get(string $key): ?string;

    public function set(string $key, #[\SensitiveParameter] string $token, int $seconds): void;

    public function forget(string $key): void;
}
