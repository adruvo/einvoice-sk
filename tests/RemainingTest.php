<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\Delivery\DeliveryState;
use Adruvo\EInvoice\Delivery\EfakturaStatus;
use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Payment;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Peppol\ParticipantLookup;
use Adruvo\EInvoice\Sapi\FakeProvider;
use Adruvo\EInvoice\Sapi\MemoryTokenStore;
use Adruvo\EInvoice\Sapi\OutageGuard;
use Adruvo\EInvoice\Sapi\SapiClient;
use Adruvo\EInvoice\Sapi\SapiException;
use Adruvo\EInvoice\Sapi\Transport;
use Adruvo\EInvoice\Ubl\UblReader;
use Adruvo\EInvoice\Validation\SlovakMessages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RemainingTest extends TestCase
{
    private static function invoice(): EInvoice
    {
        $address = new Address('Hlavná 1', 'Košice', '04001');

        return EInvoice::make()->number('1')->issueDate('2027-01-15')->dueDate('2027-01-30')->buyerReference('x')
            ->supplier(new Party('A', $address, '2020000004', '12345678', 'SK2020000004'))
            ->customer(new Party('B', $address, '2020000015', '87654321', 'SK2020000015'));
    }

    /** @param array{int, string}|SapiException $answer */
    private static function transport(array|SapiException $answer): Transport
    {
        return new class ($answer) implements Transport {
            /** @param array{int, string}|SapiException $answer */
            public function __construct(private readonly array|SapiException $answer) {}

            public function request(string $method, string $url, array $headers, ?string $body): array
            {
                return $this->answer instanceof SapiException ? throw $this->answer : $this->answer;
            }
        };
    }

    public function testLessCommonMethods(): void
    {
        $builder = self::invoice()->taxPointDate('2027-01-14')->paymentTerms('Do 15 dní')->rounding('0.02')
            ->payment(new Payment('SK3112000000198742637541', '1'))
            ->addItem('Stroj', 1, 100, Vat::export(), fields: ['Item/SellersItemIdentification/ID' => 'SKU-1'])
            ->addAllowance(AllowanceCharge::surcharge(5, 'Doprava', Vat::export()))
            ->delivery('2027-01-14', 'US')->field('ContractDocumentReference/ID', 'Z-12')
            ->attach(Attachment::fromContent('vykaz.csv', 'a', 'Výkaz'));
        $import = EInvoice::fromXml($builder->toXml());

        self::assertTrue($import->isLossless());
        self::assertSame('105.02', $import->invoice->totals()->payable);
        self::assertSame([], $builder->validate()->warnings());
        $html = $builder->toHtml();
        foreach (['Kód: SKU-1', 'Zmluva: Z-12', 'vykaz.csv (Výkaz)', 'Doprava'] as $text) {
            self::assertStringContainsString($text, $html);
        }
    }

    public function testNullInJsonIsTheSameAsMissing(): void
    {
        $invoice = self::invoice()->addItem('A', 1, 1, Vat::rate(23));
        self::assertEquals(
            $invoice->build(),
            EInvoice::fromJson((string) preg_replace('/^\{/', '{"note": null,', $invoice->toJson())),
        );
    }

    public function testControlCharactersAreRefused(): void
    {
        $this->expectExceptionMessage('not allowed in XML');
        self::invoice()->note("a\x01b")->addItem('A', 1, 1, Vat::rate(23))->toXml();
    }

    public function testHugeDocumentIsRefused(): void
    {
        $this->expectException(InvalidXml::class);
        (new UblReader(maxBytes: 10))->read('<Invoice></Invoice>');
    }

    public function testOtherSideFails(): void
    {
        $delivered = self::transport([200, '{"data":{"invoice_id":"a","state":"SENT"}}']);
        self::assertSame(DeliveryState::Delivered, (new EfakturaStatus('key', 'org', $delivered))->check('a')->state);

        $fake = new SapiClient('https://fake.test', 'id', 'secret', new FakeProvider());
        $rejecting = new SapiClient('https://ap.example', 'id', 'secret', self::transport([200, '{"access_token":"t","status":"REJECTED"}']));
        $invoice = self::invoice()->addItem('A', 1, 1, Vat::rate(23))->build();
        $guard = new OutageGuard(self::transport(new SapiException('No response')), new MemoryTokenStore(), failures: 1);
        $messages = [];
        foreach ([
            static fn(): mixed => $fake->download('0245:2020000004', 'missing'),
            static fn(): mixed => $rejecting->send($invoice),
            static fn(): mixed => $guard->request('GET', 'https://a.example', [], null),
            static fn(): mixed => $guard->request('GET', 'https://a.example', [], null),
            static fn(): mixed => (new ParticipantLookup(dns: static fn(): bool => false))->canReceive('0245:2020000004'),
        ] as $call) {
            try {
                $call();
            } catch (SapiException $e) {
                $messages[] = $e->getMessage();
            }
        }
        self::assertCount(5, $messages);
        self::assertSame(
            ['The provider rejected the document.', 'No response', 'The provider is not available, try again later.'],
            array_slice($messages, 1, 3),
        );
    }

    #[DataProvider('messages')]
    public function testSlovakMessages(string $rule, string $official, ?string $expected): void
    {
        self::assertSame($expected, SlovakMessages::of($rule, $official));
    }

    /** @return iterable<string, array{string, string, string|null}> */
    public static function messages(): iterable
    {
        yield 'decimals' => ['BR-DEC-01', '', 'Suma môže mať najviac dve desatinné miesta.'];
        yield 'unused element' => ['UBL-CR-001', '[UBL-CR-001]-A UBL invoice should not include extensions',
            'Tento údaj sa v Peppol faktúre nepoužíva, odstráňte ho: extensions.'];
        yield 'VAT numbers outside scope' => ['BR-O-02', '', 'Pri plnení mimo predmetu dane nesmie byť na faktúre IČ DPH.'];
        yield 'VAT amount' => ['BR-S-09', '', 'Pri základnej alebo zníženej sadzbe sa DPH musí rovnať základu krát sadzba.'];
        yield 'reason' => ['BR-AE-10', '', 'Pri prenesení daňovej povinnosti musí byť uvedený dôvod, prečo sa neúčtuje DPH.'];
        yield 'rate' => ['BR-IC-05', '', 'Pri dodaní do iného štátu EÚ musí byť sadzba 0.'];
        yield 'other country' => ['DE-R-001', 'An invoice shall contain PAYMENT INSTRUCTIONS', null];
    }
}
