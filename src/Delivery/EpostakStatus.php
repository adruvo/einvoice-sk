<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\SapiException;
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
        $data = $this->call('GET', '/documents/' . rawurlencode($documentId) . '/status');
        $status = is_string($data['status'] ?? null) ? $data['status'] : '';
        $failure = is_array($data['deliveryFailure'] ?? null) ? $data['deliveryFailure'] : [];

        return new DeliveryStatus(match (true) {
            in_array($status, self::FAILED, true) => DeliveryState::Failed,
            is_string($data['deliveredAt'] ?? null) => DeliveryState::Delivered,
            default => DeliveryState::Pending,
        }, $status, is_string($failure['code'] ?? null) ? $failure['code'] : null);
    }

    /**
     * Tells the supplier what you did with a received invoice. It fails when the supplier cannot receive responses.
     *
     * @param string|null $note the reason, when you do not accept the invoice
     */
    public function respond(string $documentId, InvoiceStatus $status, ?string $note = null): void
    {
        $this->call('POST', '/documents/' . rawurlencode($documentId) . '/respond', JsonReader::filled([
            'status' => $status->value,
            'note' => $note,
        ]));
    }

    /** @return list<InvoiceResponse> what the customer said about an invoice you sent */
    public function responses(string $documentId): array
    {
        $result = [];
        foreach (JsonReader::rows($this->call('GET', '/documents/' . rawurlencode($documentId) . '/responses'), 'responses') as $row) {
            $status = is_string($row['responseCode'] ?? null) ? InvoiceStatus::tryFrom($row['responseCode']) : null;
            if ($status !== null) {
                $result[] = new InvoiceResponse(
                    $status,
                    is_string($row['note'] ?? null) ? $row['note'] : null,
                    is_string($row['createdAt'] ?? null) ? $row['createdAt'] : '',
                );
            }
        }

        return $result;
    }

    /**
     * Asks the provider to call your address and returns the secret for {@see Webhook}. It is shown only once.
     *
     * @param list<string> $events for example document.delivered
     */
    public function registerWebhook(string $url, array $events): string
    {
        $data = $this->call('POST', '/webhooks', ['url' => $url, 'events' => $events]);

        return is_string($data['secret'] ?? null) ? $data['secret'] : throw new SapiException('The provider did not return the secret.');
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $headers = ['Authorization' => 'Bearer ' . $this->sapi->accessToken()];
        if ($this->firmId !== null) {
            $headers['X-Firm-Id'] = $this->firmId;
        }

        return JsonReader::request($this->transport, $method, rtrim($this->baseUrl, '/') . $path, $headers, $body);
    }
}
