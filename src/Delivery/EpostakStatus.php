<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;

/** Delivery status at ePošťák. Uses the sign-in of the SAPI-SK client. */
final class EpostakStatus implements StatusCheck
{
    private const FAILED = [
        'rejected', 'failed', 'send_failed', 'delivery_failed', 'validation_failed', 'recipient_not_found',
    ];

    /**
     * @param string      $baseUrl for example https://dev.epostak.sk/api/v1
     * @param string|null $firmId  the sending company, needed only with an integrator key (sk_int_*)
     */
    public function __construct(
        private readonly SapiClient $sapi,
        private readonly string $baseUrl,
        private readonly ?string $firmId = null,
        private readonly Transport $transport = new StreamTransport(),
    ) {}

    public function check(string $documentId): DeliveryStatus
    {
        $headers = ['Authorization' => 'Bearer ' . $this->sapi->accessToken()];
        if ($this->firmId !== null) {
            $headers['X-Firm-Id'] = $this->firmId;
        }
        $url = rtrim($this->baseUrl, '/') . '/documents/' . rawurlencode($documentId) . '/status';
        $data = JsonReader::get($this->transport, $url, $headers);
        $status = is_string($data['status'] ?? null) ? $data['status'] : '';
        $failure = is_array($data['deliveryFailure'] ?? null) ? $data['deliveryFailure'] : [];

        return new DeliveryStatus(match (true) {
            in_array($status, self::FAILED, true) => DeliveryState::Failed,
            is_string($data['deliveredAt'] ?? null) => DeliveryState::Delivered,
            default => DeliveryState::Pending,
        }, $status, is_string($failure['code'] ?? null) ? $failure['code'] : null);
    }
}
