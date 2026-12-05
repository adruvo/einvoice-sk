<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Delivery status at eFaktúra.sk. Test and production differ only in the API key. */
final class EfakturaStatus implements StatusCheck
{
    private const URL = 'https://api.efaktura.sk/v1/agent/peppol/';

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

    /** @return array<mixed> */
    private function get(string $path): array
    {
        $headers = ['X-API-Key' => $this->apiKey, 'X-Organization-Id' => $this->organizationId];
        $data = JsonReader::get($this->transport, self::URL . $path, $headers)['data'] ?? null;

        return is_array($data) ? $data : [];
    }
}
