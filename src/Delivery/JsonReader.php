<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\Transport;

/** @internal Interfaces of the providers outside SAPI-SK. */
final class JsonReader
{
    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     */
    public static function get(Transport $transport, string $url, array $headers): array
    {
        return self::request($transport, 'GET', $url, $headers, null);
    }

    /**
     * @param array<string, string>     $headers
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    public static function request(Transport $transport, string $method, string $url, array $headers, ?array $body): array
    {
        $headers += ['Accept' => 'application/json'] + ($body === null ? [] : ['Content-Type' => 'application/json']);
        $json = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        [$status, $response] = $transport->request($method, $url, $headers, $json);
        $data = json_decode($response, true);
        if ($status < 200 || $status > 299 || !is_array($data)) {
            $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];
            $message = is_string($error['message'] ?? null) ? ' ' . $error['message'] : '';
            $code = is_string($error['code'] ?? null) ? $error['code'] : null;

            throw new SapiException(sprintf('Unexpected response from the provider (HTTP %d).%s', $status, $message), $status, $code);
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<array<mixed>>
     */
    public static function rows(array $data, string $key): array
    {
        return array_values(array_filter(is_array($data[$key] ?? null) ? $data[$key] : [], 'is_array'));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed> without the values that are not set
     */
    public static function filled(array $data): array
    {
        return array_filter($data, static fn(mixed $value): bool => !in_array($value, [null, false, '', []], true));
    }
}
