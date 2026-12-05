<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Accounts;

/** A company managed by your account at the provider. */
final class Company
{
    /**
     * @param string      $id            identifier at the provider
     * @param string|null $participantId Peppol address, when the provider returns it
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $ico = null,
        public readonly ?string $participantId = null,
    ) {}

    /**
     * @internal
     *
     * @param array<mixed> $data
     */
    public static function from(array $data): self
    {
        $text = static fn(string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : null;

        return new self((string) $text('id'), (string) $text('name'), $text('ico'), $text('peppolId'));
    }
}
