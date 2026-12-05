<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Delivery status at eFakturuj. Uses the sign-in of the SAPI-SK client. */
final class EfakturujStatus implements StatusCheck
{
    /** @param string $participantId the sending company, for example 0245:2020123456 */
    public function __construct(
        private readonly SapiClient $sapi,
        private readonly string $participantId,
        private readonly Transport $transport = new StreamTransport(),
        private readonly string $baseUrl = 'https://api.efakturuj.sk/sapi',
    ) {}

    public function check(string $documentId): DeliveryStatus
    {
        $data = JsonReader::get($this->transport, $this->baseUrl . '/document/status/' . rawurlencode($documentId), [
            'Authorization' => 'Bearer ' . $this->sapi->accessToken(),
            'X-Peppol-Participant-Id' => $this->participantId,
        ]);
        $status = is_string($data['status'] ?? null) ? $data['status'] : '';

        return new DeliveryStatus(match ($status) {
            'SENT' => DeliveryState::Delivered,
            'FAILED' => DeliveryState::Failed,
            default => DeliveryState::Pending,
        }, $status, is_string($data['errorMessage'] ?? null) ? $data['errorMessage'] : null);
    }
}
