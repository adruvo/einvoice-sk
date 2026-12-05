<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Peppol;

use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;
use Adruvo\EInvoice\Ubl\Ns;

/** Asks the Peppol network itself (SML and SMP) what a company can receive. No account is needed. */
final class ParticipantLookup
{
    public const PRODUCTION = 'participant.sml.prod.tech.peppol.org';
    public const TEST = 'participant.sml.test.tech.peppol.org';

    /** @param (\Closure(string): (list<array<mixed>>|false))|null $dns returns NAPTR records of a host */
    public function __construct(
        private readonly Transport $transport = new StreamTransport(),
        private readonly string $network = self::PRODUCTION,
        private readonly ?\Closure $dns = null,
    ) {}

    /** @param Party|string $participant for example 0245:2020123456 */
    public function canReceive(Party|string $participant, DocumentType $type = DocumentType::Invoice): bool
    {
        return in_array(Ns::documentTypeId($type), $this->documentTypes($participant), true);
    }

    /**
     * @return list<string> document types the participant accepts; empty when it is not registered
     *
     * @throws SapiException when the network does not answer
     */
    public function documentTypes(Party|string $participant): array
    {
        $id = strtolower($participant instanceof Party ? (string) $participant->participantId() : $participant);
        if (preg_match('/^\d{4}:[\w.\-]+$/D', $id) !== 1) {
            throw new \InvalidArgumentException('A participant looks like 0245:2020123456.');
        }
        $url = $this->registry($id);
        if ($url === null) {
            return [];
        }
        [$status, $xml] = $this->transport->request(
            'GET',
            rtrim($url, '/') . '/' . rawurlencode('iso6523-actorid-upis::' . $id),
            ['Accept' => 'application/xml'],
            null,
        );
        if ($status === 404) {
            return [];
        }
        if ($status !== 200) {
            throw new SapiException(sprintf('The Peppol registry answered with HTTP %d.', $status), $status, retryable: $status >= 500);
        }
        preg_match_all('/\shref\s*=\s*["\'][^"\']*\/services\/([^"\'\/]+)["\']/', $xml, $matches);
        $types = [];
        foreach ($matches[1] as $encoded) {
            $types[] = (string) preg_replace('/^[\w-]+::/', '', rawurldecode($encoded), 1);
        }

        return $types;
    }

    private function registry(string $id): ?string
    {
        $host = $this->base32(hash('sha256', $id, true)) . '.iso6523-actorid-upis.' . $this->network;
        $records = $this->dns === null ? @dns_get_record($host, DNS_NAPTR) : ($this->dns)($host);
        if ($records === false) {
            throw new SapiException('The Peppol directory (DNS) did not answer.', retryable: true);
        }
        foreach ($records as $record) {
            $rule = $record['regex'] ?? null;
            if (is_string($record['services'] ?? null) && strcasecmp($record['services'], 'Meta:SMP') === 0 && is_string($rule)
                && preg_match('~^!.*!(https://[^!?#@]+)!$~Di', $rule, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    private function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }
        $result = '';
        foreach (str_split($bits, 5) as $chunk) {
            $result .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $result;
    }
}
