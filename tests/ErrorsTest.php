<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\Delivery\DeliveryState;
use Adruvo\EInvoice\Delivery\EfakturaStatus;
use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Exception\InvalidJson;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Json\JsonCodec;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\Line;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Peppol\ParticipantLookup;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\StreamTransport;
use Adruvo\EInvoice\Sapi\Transport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What happens when the input or the other side is wrong. */
final class ErrorsTest extends TestCase
{
    private static function xml(): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/invoice.xml');
    }

    private static function answer(int $status, string $body = ''): Transport
    {
        return new class ($status, $body) implements Transport {
            public function __construct(private readonly int $status, private readonly string $body) {}

            public function request(string $method, string $url, array $headers, ?string $body): array
            {
                return [$this->status, $this->body];
            }
        };
    }

    public function testMissingPartsAreNamed(): void
    {
        self::assertSame(['BR-02', 'BR-06', 'BR-07'], array_column(EInvoice::make()->validate()->errors(), 'rule'));
        $this->expectException(InvalidInvoice::class);
        EInvoice::make()->build();
    }

    #[DataProvider('wrongJson')]
    public function testWrongJson(string $key, mixed $value, string $message): void
    {
        $data = (array) json_decode((new JsonCodec())->encode(EInvoice::fromXml(self::xml())->invoice), true);
        $this->expectException(InvalidJson::class);
        $this->expectExceptionMessage($message);
        EInvoice::fromJson((string) json_encode([$key => $value] + $data));
    }

    /** @return iterable<array{string, mixed, string}> */
    public static function wrongJson(): iterable
    {
        yield ['issueDate', '2027-02-30', 'issueDate must be a date such as 2027-01-30.'];
        yield ['unknown', 1, 'Unknown key unknown.'];
        yield ['supplier', 'A', 'supplier must be an object.'];
        yield ['supplier', [], 'supplier.name is missing.'];
        yield ['lines', 'A', 'lines must be a list.'];
        yield ['precedingInvoices', [1], 'precedingInvoices.0 must be a string.'];
        yield ['fields', ['Note' => 1], 'fields must be an object with strings.'];
        yield ['number', [], 'The document has an invalid value.'];
    }

    public function testBrokenJson(): void
    {
        $this->expectException(InvalidJson::class);
        EInvoice::fromJson('{');
    }

    #[DataProvider('wrongXml')]
    public function testWrongXml(string $pattern, string $replacement, string $message): void
    {
        $xml = preg_replace($pattern, $replacement, self::xml(), 1, $count);
        self::assertSame(1, $count);
        $this->expectException(InvalidXml::class);
        $this->expectExceptionMessage($message);
        EInvoice::fromXml((string) $xml);
    }

    /** @return iterable<array{string, string, string}> */
    public static function wrongXml(): iterable
    {
        yield ['~(<cbc:InvoiceTypeCode>)\d+~', '${1}999', 'Unsupported document type code "999".'];
        yield ['~(<cbc:InvoiceTypeCode>)\d+~', '${1}261', 'Unsupported document type code "261".'];
        yield ['~(<cbc:IssueDate>)[\d-]+~', '${1}2027-02-30', '"2027-02-30" is not a valid date.'];
        yield ['~<cac:ClassifiedTaxCategory>.*?</cac:ClassifiedTaxCategory>~s', '', 'ClassifiedTaxCategory'];
        yield ['~(<cac:ClassifiedTaxCategory>\s*<cbc:ID>)\w+~', '${1}Q', 'Unsupported VAT category "Q".'];
    }

    public function testImpossibleValuesAreRefused(): void
    {
        $refused = 0;
        foreach ([
            static fn(): mixed => new Line('A', 1, 1, Vat::rate(23), baseQuantity: 0),
            static fn(): mixed => Attachment::fromFile(__DIR__ . '/missing.pdf'),
            static fn(): mixed => (new ParticipantLookup())->canReceive('2020000004'),
            static fn(): mixed => Vat::rate('x'),
        ] as $call) {
            try {
                $call();
            } catch (\InvalidArgumentException) {
                $refused++;
            }
        }
        self::assertSame(4, $refused);
    }

    public function testAttachmentFromFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'e') . '.csv';
        file_put_contents($file, 'a;b');
        $attachment = Attachment::fromFile($file);
        unlink($file);
        self::assertSame(['text/csv', 'a;b', true], [$attachment->mimeType, $attachment->content(), $attachment->isAllowed()]);
    }

    public function testParticipantRegistry(): void
    {
        $dns = static fn(): array => [['services' => 'Meta:SMP', 'regex' => '!.*!https://smp.example/!']];
        self::assertSame([], (new ParticipantLookup(self::answer(404), dns: $dns))->documentTypes('0245:2020000004'));

        $this->expectExceptionObject(new SapiException('The Peppol registry answered with HTTP 503.', 503));
        (new ParticipantLookup(self::answer(503), dns: $dns))->documentTypes('0245:2020000004');
    }

    public function testDeliveryStatus(): void
    {
        $status = (new EfakturaStatus('key', 'org', self::answer(200, '{"data":{"invoice_id":null}}')))->check('doc');
        self::assertSame(DeliveryState::Pending, $status->state);

        $this->expectException(SapiException::class);
        (new EfakturaStatus('key', 'org', self::answer(500, 'Error')))->check('doc');
    }

    public function testDefaultTransport(): void
    {
        $router = tempnam(sys_get_temp_dir(), 'e') . '.php';
        file_put_contents($router, '<?php if ($_SERVER["REQUEST_URI"] === "/move") { header("Location: /", true, 302); exit; }'
            . 'http_response_code(409); echo $_SERVER["REQUEST_METHOD"], $_SERVER["HTTP_X_TEST"] ?? "", file_get_contents("php://input");');
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        $server = proc_open([PHP_BINARY, '-S', $address, $router], [1 => $null, 2 => $null], $pipes);
        self::assertIsResource($server);
        try {
            for ($try = 0; $try < 100 && !($open = @stream_socket_client("tcp://$address", timeout: 1)); $try++) {
                usleep(50_000);
            }
            $transport = new StreamTransport(5);
            self::assertSame([409, 'POSTyes{}'], $transport->request('POST', "http://$address/", ['X-Test' => 'yes'], '{}'));
            self::assertSame(302, $transport->request('GET', "http://$address/move", [], null)[0], 'Redirects are not followed.');
        } finally {
            proc_terminate($server);
            proc_close($server);
            unlink($router);
        }
        $this->expectException(SapiException::class);
        $this->expectExceptionMessage('No response from 127.0.0.1.');
        $transport->request('GET', "http://$address/", [], null);
    }
}
