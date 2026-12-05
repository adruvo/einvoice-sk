<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

/**
 * During a longer outage does not ask the provider, so that your application does not wait for every request.
 * Use a store shared by all processes, for example the cache of your framework.
 */
final class OutageGuard implements Transport
{
    /**
     * @param int $failures failed requests in a row that start the pause
     * @param int $seconds  length of the pause
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly TokenStore $store,
        private readonly int $failures = 5,
        private readonly int $seconds = 60,
    ) {}

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $key = 'einvoice_outage_' . hash('sha256', (string) parse_url($url, PHP_URL_HOST));
        $failed = (int) $this->store->get($key);
        if ($failed >= $this->failures) {
            throw new SapiException('The provider is not available, try again later.', retryable: true);
        }
        try {
            $response = $this->transport->request($method, $url, $headers, $body);
        } catch (SapiException $e) {
            $this->store->set($key, (string) ($failed + 1), $this->seconds);

            throw $e;
        }
        if ($response[0] >= 500) {
            $this->store->set($key, (string) ($failed + 1), $this->seconds);
        } elseif ($failed > 0) {
            $this->store->set($key, '0', $this->seconds);
        }

        return $response;
    }
}
