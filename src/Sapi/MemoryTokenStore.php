<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

final class MemoryTokenStore implements TokenStore
{
    /** @var array<string, array{string, int}> */
    private array $tokens = [];

    public function get(string $key): ?string
    {
        [$token, $expires] = $this->tokens[$key] ?? ['', 0];

        return time() < $expires ? $token : null;
    }

    public function set(string $key, #[\SensitiveParameter] string $token, int $seconds): void
    {
        $this->tokens[$key] = [$token, time() + $seconds];
    }

    public function forget(string $key): void
    {
        unset($this->tokens[$key]);
    }
}
