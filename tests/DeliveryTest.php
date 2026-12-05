<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\Accounts\Company;
use Adruvo\EInvoice\Accounts\EfakturaAccounts;
use Adruvo\EInvoice\Accounts\EpostakAccounts;
use Adruvo\EInvoice\Delivery\DeliveryState;
use Adruvo\EInvoice\Delivery\EfakturaStatus;
use Adruvo\EInvoice\Delivery\EfakturujStatus;
use Adruvo\EInvoice\Delivery\EpostakStatus;
use Adruvo\EInvoice\Delivery\InvoiceResponse;
use Adruvo\EInvoice\Delivery\InvoiceStatus;
use Adruvo\EInvoice\Delivery\Webhook;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\Transport;
use PHPUnit\Framework\TestCase;

final class DeliveryTest extends TestCase implements Transport
{
    /** @var list<string> */
    private array $responses = [];

    /** @var list<string> */
    private array $urls = [];

    private ?string $body = null;

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $this->urls[] = $url;
        $this->body = $body;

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

    public function testAccountsAtEfaktura(): void
    {
        $accounts = new EfakturaAccounts('key', $this);
        $this->responses = [
            '{"data":[{"id":"a","name":"Firma","ico":"12345678"}]}',
            '{"data":{"org_id":"b","reused":false}}',
            '{"data":{"status":"enrolled"}}',
            '{"data":{}}',
        ];
        self::assertEquals([new Company('a', 'Firma', '12345678')], $accounts->all());
        self::assertSame('b', $accounts->add(new Party('Nová', new Address('Hlavná 1', 'Košice', '04001'), '2020000004')));
        self::assertSame([
            'name' => 'Nová',
            'dic' => '2020000004',
            'address' => ['street' => 'Hlavná 1', 'city' => 'Košice', 'postalCode' => '04001', 'country' => 'SK'],
        ], json_decode((string) $this->body, true));
        self::assertSame('enrolled', $accounts->register('b', 'a1b2'));
        self::assertSame('{"verificationTokenHex":"a1b2"}', $this->body);
        $this->expectException(SapiException::class);
        $accounts->add(new Party('Nová'));
    }

    public function testAccountsAtEpostak(): void
    {
        $sapi = new SapiClient('https://dev.epostak.sk/sapi/v1', 'id', 'secret', $this);
        $accounts = new EpostakAccounts($sapi, 'https://dev.epostak.sk/api/v1/', $this);
        $this->responses = [
            '{"access_token":"t","expires_in":900}',
            '{"firms":[{"id":"a","name":"Firma","ico":"12345678","peppolId":"0245:2020000004"}]}',
            '{"consentUrl":"https://epostak.sk/x"}',
            '{}',
        ];
        self::assertSame('0245:2020000004', $accounts->all()[0]->participantId);
        self::assertSame('https://epostak.sk/x', $accounts->invite('2020000004', true));
        self::assertStringContainsString('"relationshipMode":"managed_service"', (string) $this->body);
        self::assertSame('https://dev.epostak.sk/api/v1/consent-offers', $this->urls[2]);
        $this->expectException(SapiException::class);
        $accounts->invite('2020000004', false);
    }

    public function testEfakturuj(): void
    {
        $sapi = new SapiClient('https://api.efakturuj.sk/sapi', 'id', 'secret', $this);
        $check = new EfakturujStatus($sapi, '0245:2020000004', $this);
        $this->responses = [
            '{"access_token":"t","expires_in":900}',
            '{"status":"SENT"}',
            '{"status":"FAILED","errorMessage":"queue_unavailable"}',
            '{"status":"PROCESSING"}',
        ];
        self::assertSame(DeliveryState::Delivered, $check->check('doc')->state);
        self::assertSame('queue_unavailable', $check->check('doc')->error);
        self::assertSame(DeliveryState::Pending, $check->check('doc')->state);
        self::assertSame('https://api.efakturuj.sk/sapi/document/status/doc', $this->urls[1]);
    }

    public function testInvoiceResponse(): void
    {
        $sapi = new SapiClient('https://dev.epostak.sk/sapi/v1', 'id', 'secret', $this);
        $epostak = new EpostakStatus($sapi, 'https://dev.epostak.sk/api/v1', null, $this);
        $this->responses = [
            '{"access_token":"t","expires_in":900}',
            '{"dispatchStatus":"sent"}',
            '{"responses":[{"responseCode":"RE","note":"Zlá cena","createdAt":"2027-01-20T10:00:00Z"},{"responseCode":"??"}]}',
        ];
        $epostak->respond('doc', InvoiceStatus::Rejected, 'Zlá cena');
        self::assertSame(['status' => 'RE', 'note' => 'Zlá cena'], json_decode((string) $this->body, true));
        self::assertEquals([new InvoiceResponse(InvoiceStatus::Rejected, 'Zlá cena', '2027-01-20T10:00:00Z')], $epostak->responses('doc'));
    }

    public function testRegisterWebhook(): void
    {
        $sapi = new SapiClient('https://dev.epostak.sk/sapi/v1', 'id', 'secret', $this);
        $this->responses = ['{"data":{"secret":"a"}}', '{"access_token":"t","expires_in":900}', '{"secret":"b"}', '{}'];
        $epostak = new EpostakStatus($sapi, 'https://dev.epostak.sk/api/v1', 'firm', $this);

        self::assertSame('a', (new EfakturaStatus('key', 'org', $this))->registerWebhook('https://a.example', ['peppol.document.delivered']));
        self::assertSame('b', $epostak->registerWebhook('https://a.example', ['document.delivered']));
        self::assertSame('{"url":"https:\\/\\/a.example","events":["document.delivered"]}', $this->body);
        self::assertSame('https://api.efaktura.sk/v1/agent/webhooks', $this->urls[0]);
        $this->expectException(SapiException::class);
        $epostak->registerWebhook('https://a.example', []);
    }
}
