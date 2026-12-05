<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

/**
 * SAPI-SK provider in memory for the tests of your application. Nothing leaves the computer:
 * $client = new SapiClient('https://fake.test', 'id', 'secret', $provider = new FakeProvider());
 */
final class FakeProvider implements Transport
{
    /** @var list<string> XML of the sent documents */
    public array $sent = [];
    /** @var array<string, string> identifier => XML of documents waiting in the inbox */
    public array $inbox = [];
    /** @var array<string, true> identifiers of the acknowledged documents */
    public array $acknowledged = [];
    /** @var list<array{int, string}> */
    private array $failures = [];

    /** The next request ends with this error. */
    public function failNext(int $status, string $code = 'ERROR', bool $retryable = false): void
    {
        $this->failures[] = [$status, $this->error($code, $retryable)];
    }

    /** Puts a document into the inbox and returns its identifier. */
    public function deliver(string $xml): string
    {
        $id = 'received-' . (count($this->inbox) + 1);
        $this->inbox[$id] = $xml;

        return $id;
    }

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (str_ends_with($path, '/auth/token')) {
            return $this->ok(['access_token' => 'fake', 'token_type' => 'Bearer', 'expires_in' => 900]);
        }
        if ($this->failures !== []) {
            return array_shift($this->failures);
        }
        if (str_ends_with($path, '/document/send')) {
            $data = json_decode((string) $body, true);
            $this->sent[] = is_array($data) && is_string($data['payload'] ?? null) ? $data['payload'] : '';

            return $this->ok(['providerDocumentId' => 'sent-' . count($this->sent), 'status' => 'ACCEPTED'], 202);
        }
        if (str_ends_with($path, '/document/receive')) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $documents = isset($query['status']) ? array_diff_key($this->inbox, $this->acknowledged) : $this->inbox;

            return $this->ok(['documents' => array_map(static fn(string $id): array => [
                'documentId' => $id,
                'senderParticipantId' => '0245:0000000000',
                'documentTypeId' => 'Invoice',
                'creationDateTime' => '2027-01-01T00:00:00Z',
            ], array_keys($documents))]);
        }
        $matched = preg_match('~/document/receive/([^/]+)(/acknowledge)?$~D', $path, $match) === 1;
        $id = $matched ? rawurldecode($match[1]) : '';
        if (!isset($this->inbox[$id])) {
            return [404, $this->error('NOT_FOUND', false)];
        }
        if (isset($match[2])) {
            $this->acknowledged[$id] = true;
        }

        return $this->ok(['documentId' => $id, 'payload' => $this->inbox[$id]]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{int, string}
     */
    private function ok(array $data, int $status = 200): array
    {
        return [$status, json_encode($data, JSON_THROW_ON_ERROR)];
    }

    private function error(string $code, bool $retryable): string
    {
        return json_encode(['error' => ['code' => $code, 'message' => $code, 'retryable' => $retryable]], JSON_THROW_ON_ERROR);
    }
}
