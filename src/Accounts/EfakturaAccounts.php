<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Accounts;

use Adruvo\EInvoice\Delivery\JsonReader;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Companies at eFaktúra.sk. Needs a partner key (efk_pk_*). */
final class EfakturaAccounts
{
    private const URL = 'https://api.efaktura.sk/v1/agent/';

    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        // Registration waits for the state register, the provider asks for at least 120 seconds.
        private readonly Transport $transport = new StreamTransport(150.0),
    ) {}

    /** @return list<Company> */
    public function all(): array
    {
        return array_map(Company::from(...), JsonReader::rows($this->call('GET', 'organizations'), 'data'));
    }

    /**
     * Adds a company and returns its identifier. The same IČO again returns the existing company.
     *
     * @param bool $madeUp invented test company, only with a test key
     */
    public function add(Party $company, bool $madeUp = false): string
    {
        $data = $this->call('POST', 'organizations', JsonReader::filled([
            'name' => $company->name,
            'ico' => $company->ico,
            'dic' => $company->dic,
            'ic_dph' => $company->icDph,
            'address' => JsonReader::filled([
                'street' => $company->address->street,
                'city' => $company->address->city,
                'postalCode' => $company->address->postalCode,
                'country' => $company->address->country,
            ]),
            'made_up_details' => $madeUp,
        ]))['data'] ?? null;

        return is_array($data) && is_string($data['org_id'] ?? null)
            ? $data['org_id']
            : throw new SapiException('The provider did not return the identifier of the company.');
    }

    /**
     * Registers the company in Peppol and returns "enrolled", "skipped" or "send_only" (another provider receives for it).
     *
     * @param string      $verificationToken code from the Financial Administration; any hexadecimal text with a test key
     * @param string|null $migrationCode     moves receiving here from another provider
     */
    public function register(string $companyId, string $verificationToken, ?string $migrationCode = null): string
    {
        $data = $this->call('POST', 'peppol/enroll', JsonReader::filled([
            'verificationTokenHex' => $verificationToken,
            'migrationCode' => $migrationCode,
        ]), ['X-Organization-Id' => $companyId])['data'] ?? null;

        return is_array($data) && is_string($data['status'] ?? null) ? $data['status'] : '';
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        return JsonReader::request($this->transport, $method, self::URL . $path, $headers + ['X-API-Key' => $this->apiKey], $body);
    }
}
