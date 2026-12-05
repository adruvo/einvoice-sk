<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Accounts;

use Adruvo\EInvoice\Delivery\JsonReader;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Companies at ePošťák. Needs a SAPI-SK client with an integrator key (sk_int_*). */
final class EpostakAccounts
{
    /** @param string $baseUrl for example https://dev.epostak.sk/api/v1 */
    public function __construct(
        private readonly SapiClient $sapi,
        private readonly string $baseUrl,
        private readonly Transport $transport = new StreamTransport(),
    ) {}

    /** @return list<Company> */
    public function all(): array
    {
        return array_map(Company::from(...), JsonReader::rows($this->call('GET', '/firms'), 'firms'));
    }

    /**
     * Returns a link for the owner of the company, who confirms there that you may send and receive for it.
     *
     * @param bool        $youPay    true when you pay for the company, false when it pays for itself
     * @param string|null $returnUrl where the owner goes after the confirmation; it must be registered at the provider
     */
    public function invite(string $dic, bool $youPay, ?string $returnUrl = null): string
    {
        $url = $this->call('POST', '/consent-offers', JsonReader::filled([
            'targetIdentifierType' => 'dic',
            'targetIdentifier' => $dic,
            'requestedInterfaces' => ['sapi'],
            'relationshipMode' => $youPay ? 'managed_service' : 'technical_delegation',
            'scopes' => ['firms:manage', 'documents:read', 'documents:send'],
            'returnUrl' => $returnUrl,
        ]))['consentUrl'] ?? null;

        return is_string($url) ? $url : throw new SapiException('The provider did not return the link.');
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->sapi->accessToken()];

        return JsonReader::request($this->transport, $method, rtrim($this->baseUrl, '/') . $path, $headers, $body);
    }
}
