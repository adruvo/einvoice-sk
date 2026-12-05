<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\Transport;

/** @internal */
final class JsonReader
{
    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     */
    public static function get(Transport $transport, string $url, array $headers): array
    {
        [$status, $body] = $transport->request('GET', $url, $headers + ['Accept' => 'application/json'], null);
        $data = json_decode($body, true);
        if ($status !== 200 || !is_array($data)) {
            throw new SapiException(sprintf('Unexpected response from the provider (HTTP %d).', $status), $status);
        }

        return $data;
    }
}
