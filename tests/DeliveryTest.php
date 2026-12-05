<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\Delivery\DeliveryState;
use Adruvo\EInvoice\Delivery\EfakturaStatus;
use Adruvo\EInvoice\Delivery\EpostakStatus;
use Adruvo\EInvoice\Delivery\Webhook;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\Transport;
use PHPUnit\Framework\TestCase;

final class DeliveryTest extends TestCase implements Transport
{
    /** @var list<string> */
    private array $responses = [];

    /** @var list<string> */
    private array $urls = [];

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $this->urls[] = $url;

        return [200, (string) array_shift($this->responses)];
    }

    public function testEfaktura(): void
    {
        $this->responses = ['{"data":{"invoice_id":"inv"}}', '{"data":{"state":"ERROR","error_message":"Zlá adresa"}}'];
        $status = (new EfakturaStatus('key', 'org', $this))->check('doc');

        self::assertSame([DeliveryState::Failed, 'ERROR', 'Zlá adresa'], [$status->state, $status->original, $status->error]);
        self::assertSame('https://api.efaktura.sk/v1/agent/peppol/status/inv', $this->urls[1]);
    }

    public function testWebhookSignature(): void
    {
        $time = (string) time();
        $hash = hash_hmac('sha256', $time . '.{"a":1}', 'secret');
        $old = str_repeat('0', 64);

        self::assertTrue(Webhook::isValid('{"a":1}', "t=$time,v1=$old,v1=$hash", $time, 'secret'), 'eFaktúra.sk');
        self::assertTrue(Webhook::isValid('{"a":1}', "sha256=$hash", $time, 'secret'), 'ePošťák');
        self::assertFalse(Webhook::isValid('{"a":2}', "sha256=$hash", $time, 'secret'));
        self::assertFalse(Webhook::isValid('{"a":1}', "sha256=$hash", $time, 'other'));
        $past = (string) (time() - 301);
        self::assertFalse(Webhook::isValid('', 'sha256=' . hash_hmac('sha256', $past . '.', 'secret'), $past, 'secret'));
    }

    public function testEpostak(): void
    {
        $sapi = new SapiClient('https://dev.epostak.sk/sapi/v1', 'id', 'secret', $this);
        $check = new EpostakStatus($sapi, 'https://dev.epostak.sk/api/v1', null, $this);
        $this->responses = [
            '{"access_token":"t","expires_in":900}',
            '{"status":"delivered","deliveredAt":"2026-12-05T00:45:13Z"}',
            '{"status":"recipient_not_found","deliveredAt":null,"deliveryFailure":{"code":"participant_not_found"}}',
            '{"status":"sent","deliveredAt":null}',
        ];

        self::assertSame(DeliveryState::Delivered, $check->check('doc')->state);
        self::assertSame('participant_not_found', $check->check('doc')->error);
        self::assertSame(DeliveryState::Pending, $check->check('doc')->state);
        self::assertSame('https://dev.epostak.sk/api/v1/documents/doc/status', $this->urls[1]);
    }
}
