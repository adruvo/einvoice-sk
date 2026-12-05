<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

/** Default transport without dependencies. Needs allow_url_fopen and ext-openssl. */
final class StreamTransport implements Transport
{
    public function __construct(private readonly float $timeout = 30.0) {}

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $lines,
            'content' => $body ?? '',
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'follow_location' => 0, // Never forward credentials to another host.
        ]]);
        $stream = @fopen($url, 'rb', false, $context);
        $response = $stream === false ? false : stream_get_contents($stream);
        if ($stream === false || $response === false || stream_get_meta_data($stream)['timed_out']) {
            throw new SapiException('No response from ' . parse_url($url, PHP_URL_HOST) . '.', retryable: true);
        }
        $headers = stream_get_meta_data($stream)['wrapper_data'] ?? null;
        $status = is_array($headers) && is_string($headers[0] ?? null) ? $headers[0] : '';

        return [(int) (explode(' ', $status)[1] ?? 0), $response];
    }
}
