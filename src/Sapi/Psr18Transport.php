<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends requests through any PSR-18 HTTP client, for example Guzzle or Symfony HttpClient.
 * Turn off redirects in the client, so that credentials never go to another host.
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {}

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $request = $this->requests->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streams->createStream($body));
        }
        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            // A request the client could not even build must not be repeated.
            throw new SapiException('No response from ' . parse_url($url, PHP_URL_HOST) . '.', retryable: !$e instanceof RequestExceptionInterface);
        }

        return [$response->getStatusCode(), (string) $response->getBody()];
    }
}
