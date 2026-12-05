<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

/** Implement this to use your own HTTP client. */
interface Transport
{
    /**
     * @param array<string, string> $headers
     *
     * @return array{int, string} status code and body
     *
     * @throws SapiException when there is no response
     */
    public function request(string $method, string $url, array $headers, ?string $body): array;
}
