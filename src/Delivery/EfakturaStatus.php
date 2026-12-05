<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Delivery status at eFaktúra.sk. Test and production differ only in the API key. */
final class EfakturaStatus implements StatusCheck
{
    private const URL = 'https://api.efaktura.sk/v1/agent/';

    /** @param string $organizationId the sending company */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly string $organizationId,
        private readonly Transport $transport = new StreamTransport(),
    ) {}

    public function check(string $documentId): DeliveryStatus
    {
        $invoiceId = $this->get('submissions/' . rawurlencode($documentId))['invoice_id'] ?? null;
        if (!is_string($invoiceId)) {
            return new DeliveryStatus(DeliveryState::Pending, 'not_sent');
        }
        $data = $this->get('status/' . rawurlencode($invoiceId));
        $state = is_string($data['state'] ?? null) ? $data['state'] : '';
        $error = is_string($data['error_message'] ?? null) ? $data['error_message'] : null;

        return new DeliveryStatus(match ($state) {
            'SENT' => DeliveryState::Delivered,
            'ERROR' => DeliveryState::Failed,
            default => DeliveryState::Pending,
        }, $state, $error);
    }

    /**
     * Asks the provider to call your address and returns the secret for {@see Webhook}. It is shown only once.
     * Partners set the address in the portal of the provider instead.
     *
     * @param list<string> $events for example peppol.document.delivered
     */
    public function registerWebhook(string $url, array $events): string
    {
        $data = $this->call('POST', 'webhooks', ['url' => $url, 'events' => $events]);

        return is_string($data['secret'] ?? null) ? $data['secret'] : throw new SapiException('The provider did not return the secret.');
    }

    /** @return array<mixed> */
    private function get(string $path): array
    {
        return $this->call('GET', 'peppol/' . $path);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $headers = ['X-API-Key' => $this->apiKey, 'X-Organization-Id' => $this->organizationId];
        $data = JsonReader::request($this->transport, $method, self::URL . $path, $headers, $body)['data'] ?? null;

        return is_array($data) ? $data : [];
    }
}
