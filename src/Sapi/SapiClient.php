<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Ubl\Ns;
use Adruvo\EInvoice\Ubl\UblWriter;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Validator;

/**
 * SAPI-SK 1.0 client: sends and receives invoices through any certified provider (digitálny poštár)
 * that supports the standard. See https://www.sapi-sk.sk
 */
final class SapiClient
{
    private readonly string $baseUrl;

    /**
     * @param string $baseUrl SAPI root of the provider, the part before /document/send
     * @param int    $retries repeated attempts when there was no response or the provider marked the error as
     *                        retryable; a repeated document keeps its idempotency key
     * @param int    $delayMs wait before the first retry, doubled each time
     */
    public function __construct(
        string $baseUrl,
        private readonly string $clientId,
        #[\SensitiveParameter]
        private readonly string $clientSecret,
        private readonly Transport $transport = new StreamTransport(),
        private readonly Validator $validator = new SlovakValidator(),
        private readonly TokenStore $tokens = new MemoryTokenStore(),
        private readonly int $retries = 2,
        private readonly int $delayMs = 500,
    ) {
        if (preg_match('~^(https://|http://(localhost|127\.0\.0\.1)([:/]|$))~', $baseUrl) !== 1) {
            throw new \InvalidArgumentException('The SAPI address must use https.');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** The same client for another company, for applications that send invoices of more companies. */
    public function withAccount(string $clientId, #[\SensitiveParameter] string $clientSecret, ?string $baseUrl = null): self
    {
        return new self(
            $baseUrl ?? $this->baseUrl,
            $clientId,
            $clientSecret,
            $this->transport,
            $this->validator,
            $this->tokens,
            $this->retries,
            $this->delayMs,
        );
    }

    /**
     * Sends the invoice and returns the document identifier of the provider.
     *
     * It is safe to call this again for the same invoice, for example after a crash: the provider returns the
     * original identifier and does not deliver it twice. Providers remember this for 24 hours. To deliver the same
     * invoice again after a failed delivery, pass a new idempotency key.
     *
     * @throws InvalidInvoice
     * @throws SapiException
     */
    public function send(Invoice $invoice, ?string $idempotencyKey = null): string
    {
        $result = $this->validator->validate($invoice);
        if (!$result->isValid()) {
            throw new InvalidInvoice($result);
        }
        $xml = (new UblWriter())->write($invoice);
        $parties = [(string) $invoice->supplier->participantId(), (string) $invoice->customer->participantId()];
        [$sender, $receiver] = $invoice->type->isSelfBilled() ? array_reverse($parties) : $parties;

        $response = $this->call('POST', '/document/send', $sender, [
            'metadata' => [
                'documentId' => $invoice->number,
                'documentTypeId' => Ns::documentTypeId($invoice->type),
                'processId' => Ns::profile($invoice->type),
                'senderParticipantId' => $sender,
                'receiverParticipantId' => $receiver,
                // Not the current time: a repeated request must have the same body.
                'creationDateTime' => $invoice->issueDate->format('Y-m-d') . 'T00:00:00Z',
            ],
            'payload' => $xml,
            'payloadFormat' => 'XML',
            'payloadEncoding' => 'UTF-8',
            'checksum' => hash('sha256', $xml),
        ], ['Idempotency-Key' => $idempotencyKey ?? $this->uuid($sender . $xml)]);

        if (($response['status'] ?? null) === 'REJECTED') {
            throw new SapiException('The provider rejected the document.', 202);
        }

        return $this->string($response, 'providerDocumentId');
    }

    /**
     * Received documents, oldest first. All pages are loaded as you iterate.
     *
     * @param string $participantId your own address, for example 0245:2020123456
     *
     * @return \Generator<int, ReceivedDocument>
     */
    public function inbox(string $participantId, bool $onlyNew = true): \Generator
    {
        $page = null;
        do {
            $query = http_build_query(($onlyNew ? ['status' => 'RECEIVED'] : []) + ($page === null ? [] : ['pageToken' => $page]));
            $response = $this->call('GET', '/document/receive' . ($query === '' ? '' : '?' . $query), $participantId);
            $documents = $response['documents'] ?? [];
            foreach (is_array($documents) ? $documents : [] as $document) {
                if (is_array($document)) {
                    yield new ReceivedDocument(
                        $this->string($document, 'documentId'),
                        // Some providers add the Peppol scheme in front of the address.
                        str_replace('iso6523-actorid-upis::', '', $this->string($document, 'senderParticipantId')),
                        $this->string($document, 'documentTypeId'),
                        $this->string($document, 'creationDateTime'),
                    );
                }
            }
            $previous = $page;
            $page = $response['nextPageToken'] ?? null;
        } while (is_string($page) && $page !== '' && $page !== $previous);
    }

    /** XML of a received document. Read it with EInvoice::fromXml(). */
    public function download(string $participantId, string $documentId): string
    {
        $path = '/document/receive/' . rawurlencode($documentId);

        return $this->string($this->call('GET', $path, $participantId), 'payload');
    }

    /** Confirms that you have stored the document. */
    public function acknowledge(string $participantId, string $documentId): void
    {
        $this->call('POST', '/document/receive/' . rawurlencode($documentId) . '/acknowledge', $participantId);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, string $participant, ?array $body = null, array $headers = []): array
    {
        $headers['X-Peppol-Participant-Id'] = $participant;
        $token = $this->accessToken();
        try {
            return $this->request($method, $path, $body, $headers + ['Authorization' => 'Bearer ' . $token]);
        } catch (SapiException $e) {
            if ($e->status !== 401) {
                throw $e;
            }
            $this->tokens->forget($this->tokenKey()); // Revoked early: sign in again, once.

            return $this->request($method, $path, $body, $headers + ['Authorization' => 'Bearer ' . $this->accessToken()]);
        }
    }

    /** Token for other interfaces of the same provider. */
    public function accessToken(): string
    {
        $token = $this->tokens->get($this->tokenKey());
        if ($token === null) {
            $response = $this->request('POST', '/auth/token', [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'grant_type' => 'client_credentials',
            ], []);
            $token = $this->string($response, 'access_token');
            $seconds = $response['expires_in'] ?? 0;
            if (is_int($seconds) && $seconds > 60) {
                $this->tokens->set($this->tokenKey(), $token, $seconds - 60);
            }
        }

        return $token;
    }

    private function tokenKey(): string
    {
        return 'einvoice_sapi_' . hash('sha256', $this->baseUrl . '|' . $this->clientId . '|' . $this->clientSecret);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     *
     * @return array<mixed>
     */
    private function request(string $method, string $path, ?array $body, array $headers): array
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->attempt($method, $path, $body, $headers);
            } catch (SapiException $e) {
                if (!$e->retryable || $attempt >= $this->retries) {
                    throw $e;
                }
                usleep($this->delayMs * 1000 * 2 ** $attempt);
            }
        }
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $headers
     *
     * @return array<mixed>
     */
    private function attempt(string $method, string $path, ?array $body, array $headers): array
    {
        $json = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers += ['Accept' => 'application/json'] + ($json === null ? [] : ['Content-Type' => 'application/json']);
        [$status, $text] = $this->transport->request($method, $this->baseUrl . $path, $headers, $json);
        $data = json_decode($text, true);

        if ($status >= 200 && $status < 300 && is_array($data)) {
            return $data;
        }
        $error = is_array($data) && is_array($data['error'] ?? null) ? $data['error'] : [];
        $text = static fn(string $key): ?string => is_string($error[$key] ?? null) ? $error[$key] : null;
        $details = is_array($error['details'] ?? null) ? array_values(array_filter($error['details'], 'is_array')) : [];

        throw new SapiException(
            $text('message') ?? sprintf('Unexpected response from the provider (HTTP %d).', $status),
            $status,
            $text('code'),
            ($error['retryable'] ?? null) === true,
            $details,
            $text('correlation_id'),
        );
    }

    /** @param array<mixed> $data */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : throw new SapiException(sprintf('The provider did not return "%s".', $key));
    }

    private function uuid(string $content): string
    {
        $hash = hash('sha256', $content);
        $variant = dechex(hexdec($hash[16]) & 3 | 8);

        return sprintf(
            '%s-%s-5%s-%s%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            $variant,
            substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }
}
