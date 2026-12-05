<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Sapi\FakeProvider;
use Adruvo\EInvoice\Sapi\MemoryTokenStore;
use Adruvo\EInvoice\Sapi\OutageGuard;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\Transport;
use PHPUnit\Framework\TestCase;

final class SapiClientTest extends TestCase implements Transport
{
    private const TOKEN = [200, '{"access_token":"T","token_type":"Bearer","expires_in":900}'];

    /** @var list<array{int, string}> */
    private array $responses = [];
    /** @var list<array{string, string, array<string, string>, string|null}> */
    private array $requests = [];

    public function request(string $method, string $url, array $headers, ?string $body): array
    {
        $this->requests[] = [$method, $url, $headers, $body];

        return array_shift($this->responses) ?? self::fail('Unexpected request ' . $url);
    }

    /** @param array{int, string} ...$responses */
    private function client(array ...$responses): SapiClient
    {
        $this->responses = array_values($responses);

        return new SapiClient('https://ap.example/sapi/', 'id', 'secret', $this);
    }

    private function invoice(string $reference = 'OBJ-1'): Invoice
    {
        $party = new Party('Firma', new Address('Hlavná 1', 'Košice', '04001'), '2020000004', '12345678', 'SK2020000004');

        return EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->supplier($party)
            ->customer($party)->buyerReference($reference)->addItem('Práca', 1, 10, Vat::rate(23))->build();
    }

    public function testSendFollowsTheStandard(): void
    {
        $sent = [202, '{"providerDocumentId":"doc_1","status":"ACCEPTED","timestamp":"x"}'];
        $client = $this->client(self::TOKEN, $sent, $sent);

        self::assertSame('doc_1', $client->send($this->invoice()));
        $client->send($this->invoice());

        [$method, $url, $headers, $body] = $this->requests[1];
        $data = json_decode((string) $body, true);
        self::assertSame(['POST', 'https://ap.example/sapi/document/send'], [$method, $url]);
        self::assertSame('Bearer T', $headers['Authorization']);
        self::assertSame('0245:2020000004', $headers['X-Peppol-Participant-Id']);
        self::assertMatchesRegularExpression('/^[\da-f]{8}-[\da-f]{4}-5[\da-f]{3}-[89ab][\da-f]{3}-[\da-f]{12}$/', $headers['Idempotency-Key']);
        self::assertSame($headers['Idempotency-Key'], $this->requests[2][2]['Idempotency-Key']);
        self::assertSame($body, $this->requests[2][3]);
        self::assertSame(hash('sha256', $data['payload']), $data['checksum']);
        self::assertStringEndsWith('billing:3.0::2.1', $data['metadata']['documentTypeId']);
    }

    public function testSelfBilledInvoiceIsSentByTheCustomer(): void
    {
        $client = $this->client(self::TOKEN, [202, '{"providerDocumentId":"doc"}']);
        $address = new Address('Hlavná 1', 'Košice', '04001');
        $client->send(EInvoice::make()->type(DocumentType::SelfBilled)->number('1')->dueDate('2027-01-30')->buyerReference('x')
            ->supplier(new Party('Farma', $address, '2020000004', '12345678', 'SK2020000004'))
            ->customer(new Party('Mliekareň', $address, '2020000015', '87654321', 'SK2020000015'))
            ->addItem('Mlieko', 100, '0.45', Vat::rate(5), 'l')->build());

        /** @var array{metadata: array<string, string>} $body */
        $body = json_decode((string) $this->requests[1][3], true);
        self::assertSame('0245:2020000015', $this->requests[1][2]['X-Peppol-Participant-Id']);
        self::assertSame('0245:2020000015', $body['metadata']['senderParticipantId']);
        self::assertSame('0245:2020000004', $body['metadata']['receiverParticipantId']);
        self::assertStringContainsString('selfbilling', $body['metadata']['documentTypeId'] . $body['metadata']['processId']);
    }

    public function testInvalidInvoiceIsNotSent(): void
    {
        $this->expectException(InvalidInvoice::class);
        $this->client()->send($this->invoice(''));
    }

    public function testRevokedTokenIsRenewedOnce(): void
    {
        $denied = [401, '{"error":{"category":"AUTH","code":"SAPI-AUTH-001","message":"Expired","retryable":false}}'];
        try {
            $this->client(self::TOKEN, $denied, self::TOKEN, $denied)->download('0245:2020000004', 'a/b');
            self::fail('No exception.');
        } catch (SapiException $e) {
            self::assertSame([401, 'SAPI-AUTH-001', 'Expired'], [$e->status, $e->errorCode, $e->getMessage()]);
        }
        self::assertStringEndsWith('/document/receive/a%2Fb', $this->requests[3][1]);
    }

    public function testOutageIsRetriedWithTheSameKey(): void
    {
        $down = [503, '{"error":{"category":"TEMPORARY","code":"X","message":"Down","retryable":true}}'];
        $this->responses = [self::TOKEN, $down, $down, [202, '{"providerDocumentId":"doc_1","status":"ACCEPTED"}']];
        $client = new SapiClient('https://ap.example', 'id', 'secret', $this, delayMs: 0);

        self::assertSame('doc_1', $client->send($this->invoice()));
        self::assertSame($this->requests[1], $this->requests[3]);

        // The SAPI-SK specification allows a retry only when the provider says so.
        $this->responses = [[503, 'Service unavailable']];
        $this->expectExceptionMessage('HTTP 503');
        $client->send($this->invoice());
    }

    public function testLongOutageIsNotWaitedFor(): void
    {
        $this->responses = [[503, ''], [200, '{}'], [503, ''], [503, '']];
        $guard = new OutageGuard($this, new MemoryTokenStore(), failures: 2);
        $statuses = [];
        for ($i = 0; $i < 4; $i++) {
            $statuses[] = $guard->request('GET', 'https://ap.example/a', [], null)[0];
        }
        self::assertSame([503, 200, 503, 503], $statuses);
        $this->responses = [[200, '{}']];
        self::assertSame(200, $guard->request('GET', 'https://other.example/a', [], null)[0]);
        $this->expectExceptionMessage('The provider is not available');
        $guard->request('GET', 'https://ap.example/a', [], null);
    }

    public function testInboxLoadsAllPages(): void
    {
        $page = static fn(string $id, string $next): array => [200, (string) json_encode(['documents' => [[
            'documentId' => $id, 'senderParticipantId' => 's', 'documentTypeId' => 't', 'creationDateTime' => 'c',
        ]]] + ($next === '' ? [] : ['nextPageToken' => $next]))];

        $ids = [];
        foreach ($this->client(self::TOKEN, $page('1', 'n='), $page('2', ''))->inbox('0245:2020000004') as $document) {
            $ids[] = $document->id;
        }
        self::assertSame(['1', '2'], $ids);
        self::assertStringEndsWith('?status=RECEIVED&pageToken=n%3D', $this->requests[2][1]);
    }

    public function testFakeProvider(): void
    {
        $provider = new FakeProvider();
        $client = new SapiClient('https://fake.test', 'id', 'secret', $provider, delayMs: 0);
        self::assertSame('sent-1', $client->send($this->invoice()));
        self::assertSame('1', EInvoice::fromXml($provider->sent[0])->invoice->number);

        $id = $provider->deliver($provider->sent[0]);
        self::assertCount(1, iterator_to_array($client->inbox('0245:2020000015')));
        self::assertSame($provider->sent[0], $client->download('0245:2020000015', $id));
        $client->acknowledge('0245:2020000015', $id);
        self::assertCount(0, iterator_to_array($client->inbox('0245:2020000015')));

        $provider->failNext(503, retryable: true);
        self::assertSame('sent-2', $client->send($this->invoice()));
        $provider->failNext(422, 'VALIDATION');
        $this->expectExceptionMessage('VALIDATION');
        $client->send($this->invoice());
    }

    public function testEveryCompanyHasItsOwnToken(): void
    {
        $empty = [200, '{"documents":[]}'];
        $client = $this->client(self::TOKEN, $empty, self::TOKEN, $empty);
        iterator_to_array($client->inbox('0245:1'));
        iterator_to_array($client->withAccount('other', 'secret')->inbox('0245:2'));
        self::assertSame([], $this->responses);
    }

    public function testPlainHttpIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SapiClient('http://localhost.evil.example', 'id', 'secret');
    }
}
