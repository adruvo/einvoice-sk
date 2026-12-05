<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Exception\InvalidJson;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Json\JsonCodec;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Ubl\UblWriter;
use Adruvo\EInvoice\Validation\Violation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EInvoiceTest extends TestCase
{
    private static function party(string $name, bool $vatPayer = true, ?Address $address = null): Party
    {
        return new Party(
            name: $name,
            address: $address ?? new Address('Hlavná 1', 'Košice', '04001'),
            dic: '2020000004',
            ico: '12345678',
            icDph: $vatPayer ? 'SK2020000004' : null,
        );
    }

    private static function invoice(): EInvoice
    {
        return EInvoice::make()
            ->number('20270001')
            ->issueDate('2027-01-15')
            ->dueDate('2027-01-30')
            ->supplier(self::party('Dodávateľ & syn s.r.o.'))
            ->customer(self::party('Odberateľ a.s.'))
            ->buyerReference('OBJ-1')
            ->payment('SK31 1200 0000 1987 4263 7541', '20270001')
            ->defaultVat(Vat::rate(23))
            ->addItem('Web development', 1, 500);
    }

    /** @return list<string> */
    private static function rules(EInvoice $invoice): array
    {
        return array_map(static fn(Violation $v): string => $v->rule, $invoice->validate()->violations);
    }

    /** @return iterable<string, array{EInvoice}> */
    public static function documents(): iterable
    {
        yield 'invoice' => [self::invoice()];
        yield 'discounts and prepayment' => [self::invoice()
            ->addItem('Kniha', 3, '9.99', Vat::rate(5), allowances: [AllowanceCharge::discount('1.50')])
            ->addAllowance(AllowanceCharge::discount(10, 'Vernostná zľava', Vat::rate(23)))
            ->addAllowance(AllowanceCharge::surcharge(5, 'Doprava', Vat::rate(23)))
            ->prepaid(100)->rounding('0.02')->note('Ďakujeme')->paymentTerms('Do 15 dní')];
        yield 'credit note' => [self::invoice()->type(DocumentType::CreditNote)->corrects('20260099')
            ->taxPointDate('2027-01-14')->note('Dobropis')];
        yield 'reverse charge' => [self::invoice()->addItem('Stavebné práce', 1, 1000, Vat::reverseCharge())];
        yield 'foreign currency' => [self::invoice()->currency('CZK', '4.60')];
        yield 'EU delivery' => [self::invoice()->addItem('Stroj', 1, 10, Vat::intraCommunity())
            ->delivery('2027-01-10', 'AT')];
    }

    #[DataProvider('documents')]
    public function testDocumentsAreValidAndSurviveEveryFormat(EInvoice $builder): void
    {
        self::assertSame([], $builder->validate()->messages());
        $xml = $builder->toXml();
        $imported = EInvoice::fromXml($xml);

        self::assertSame([], $imported->differences);
        self::assertSame($xml, (new UblWriter())->write($imported->invoice));
        self::assertSame($xml, (new UblWriter())->write(EInvoice::fromJson($builder->toJson())));
    }

    /** Needs the official schemas: UBL_XSD=/path/to/UBL-2.1/xsd */
    #[DataProvider('documents')]
    public function testDocumentsMatchTheUblSchema(EInvoice $builder): void
    {
        $xsd = getenv('UBL_XSD');
        if ($xsd === false) {
            self::markTestSkipped('UBL_XSD is not set.');
        }
        self::assertMatchesSchema($xsd, $builder->toXml());
    }

    private static function assertMatchesSchema(string $xsd, string $xml): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        $name = $dom->documentElement?->localName;
        libxml_use_internal_errors(true);
        $valid = $dom->schemaValidate("$xsd/maindoc/UBL-$name-2.1.xsd");
        $errors = array_map(static fn(\LibXMLError $e): string => trim($e->message), libxml_get_errors());
        libxml_clear_errors();
        self::assertTrue($valid, implode("\n", $errors));
    }

    /** Every field of the official structure can be written, matches the schema and survives an import. */
    #[DataProvider('documentTypes')]
    public function testAllOfficialFields(DocumentType $type, string $root): void
    {
        /** @var array<string, array<string, mixed>> $trees */
        $trees = require __DIR__ . '/../src/Ubl/fields.php';
        $paths = [];
        $collect = static function (array $tree, string $prefix) use (&$collect, &$paths): void {
            foreach ($tree as $name => $children) {
                if (!str_starts_with($name, '@') && !array_filter(array_keys($children), static fn(string $k): bool => $k[0] !== '@')) {
                    $paths[] = $prefix . $name;
                }
                $collect($children, $prefix . $name . '/');
            }
        };
        $collect($trees[$root], '');

        $builder = self::invoice()->type($type)->addAllowance(AllowanceCharge::discount(1, 'Zľava', Vat::rate(23)));
        $skipped = [];
        foreach ($paths as $path) {
            $value = match (true) {
                str_ends_with($path, 'Date') => '2027-01-31',
                str_ends_with($path, 'ChargeIndicator') => 'false',
                preg_match('/(Amount|Quantity|Numeric|Percent)$/', $path) === 1 => '2',
                str_ends_with($path, 'EmbeddedDocumentBinaryObject') => '', // EInvoice::attach()
                default => 'X1',
            };
            $next = (clone $builder)->field($path, $value);
            try {
                (new UblWriter())->write($next->build());
                $builder = $next;
            } catch (\InvalidArgumentException $e) {
                $skipped[] = $path;
                self::assertMatchesRegularExpression('/already set|calculated|totals/', $e->getMessage());
            }
        }
        self::assertGreaterThan(70, count($paths) - count($skipped));

        $xml = (new UblWriter())->write($builder->build());
        $imported = EInvoice::fromXml($xml);
        self::assertSame([], $imported->differences);
        self::assertSame($xml, (new UblWriter())->write($imported->invoice));
        self::assertEquals($imported->invoice, EInvoice::fromJson((new JsonCodec())->encode($imported->invoice)));
        $xsd = getenv('UBL_XSD');
        if ($xsd !== false) {
            self::assertMatchesSchema($xsd, $xml);
        }
    }

    /** @return iterable<string, array{DocumentType, string}> */
    public static function documentTypes(): iterable
    {
        yield 'invoice' => [DocumentType::Invoice, 'Invoice'];
        yield 'credit note' => [DocumentType::CreditNote, 'CreditNote'];
        yield 'self-billed invoice' => [DocumentType::SelfBilled, 'Invoice'];
        yield 'self-billed credit note' => [DocumentType::SelfBilledCreditNote, 'CreditNote'];
    }

    #[DataProvider('wrongFields')]
    public function testWrongFieldIsRejected(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::invoice()->field($path, '1')->toXml();
    }

    /** @return iterable<array{string}> */
    public static function wrongFields(): iterable
    {
        yield ['Unknown'];
        yield ['ID'];
        yield ['Delivery'];
        yield ['LegalMonetaryTotal/PrepaidAmount'];
        yield ['AllowanceCharge/Amount'];
        yield ['InvoiceLine[2]/ID'];
        yield ['PaymentMeans[9]/PaymentID'];
    }

    public function testBuilderIsATemplate(): void
    {
        $template = self::invoice();
        $first = $template->number('1')->addItem('Kniha', 1, 10, Vat::rate(5))->note('A');
        $second = $template->number('2')->defaultVat(Vat::rate(19))->addItem('Pero', 1, 2);

        self::assertSame(['20270001', 1, null], [$template->build()->number, count($template->build()->lines), $template->build()->note]);
        self::assertSame(['1', 2, 'A'], [$first->build()->number, count($first->build()->lines), $first->build()->note]);
        self::assertSame(['2', '19', '19'], [$second->build()->number, $second->build()->lines[0]->vat->rate, $second->build()->lines[1]->vat->rate]);
    }

    public function testVatIsRoundedPerRateNotPerLine(): void
    {
        $invoice = self::invoice();
        foreach (range(1, 3) as $n) {
            $invoice = $invoice->addItem("Položka $n", 1, 0.07, Vat::rate(5));
        }
        $totals = $invoice->build()->totals();

        self::assertSame('0.21', $totals->vat[1]->base);
        self::assertSame('0.01', $totals->vat[1]->tax);
        self::assertSame('615.22', $totals->payable);
    }

    public function testFloatsDoNotLoseCents(): void
    {
        $lines = self::invoice()->addItem('X', 3, 0.1 + 0.2)->addItem('Y', 1, 1.005)->build()->lines;

        self::assertSame('0.90', $lines[1]->netAmount());
        self::assertSame('1.01', $lines[2]->netAmount());
    }

    public function testErrorsAreReadableInBothLanguages(): void
    {
        $address = new Address(city: 'Košice', postalCode: '04001');
        $invoice = self::invoice()->customer(self::party('X', address: $address));
        $error = $invoice->validate()->errors()[0];

        self::assertSame('SK-R-005', $error->rule);
        self::assertSame('customer.address.street', $error->path);
        self::assertSame('V adrese odberateľa chýba ulica.', $error->message());
        self::assertSame('The address of the customer has no street.', $error->message('en'));
        $this->expectException(InvalidInvoice::class);
        $invoice->toXml();
    }

    public function testVatRules(): void
    {
        $nonPayer = EInvoice::make()->number('1')->dueDate('2027-01-30')->buyerReference('x')
            ->supplier(self::party('A', false))->customer(self::party('B', false))
            ->addItem('Práca', 1, 10, Vat::outsideScope());
        self::assertSame([], self::rules($nonPayer));
        self::assertSame(['BR-O-02'], self::rules($nonPayer->customer(self::party('B'))));
        self::assertContains('BR-O-11', self::rules(self::invoice()->addItem('X', 1, 1, Vat::outsideScope())));
        self::assertSame(['BR-S-02'], self::rules(self::invoice()->supplier(self::party('A', false))));
    }

    public function testVatIsNeverGuessed(): void
    {
        $invoice = EInvoice::make()->number('1')
            ->supplier(self::party('A'))->customer(self::party('B'))->addItem('X', 1, 1);
        self::assertSame(['BR-CO-04'], self::rules($invoice));
    }

    public function testImportReportsWhatItCannotKeepAndWrongTotals(): void
    {
        $xml = str_replace(
            ['<cbc:BuyerReference>', '>615.00</cbc:PayableAmount>'],
            ['<cbc:AccountingCostCode>4217</cbc:AccountingCostCode><cbc:BuyerReference>', '>600.00</cbc:PayableAmount>'],
            self::invoice()->toXml(),
        );
        self::assertSame(
            ['/AccountingCostCode[1]' => '4217', '/LegalMonetaryTotal[1]/PayableAmount[1]' => '600'],
            EInvoice::fromXml($xml)->differences,
        );
    }

    /** @return iterable<string, array{string}> */
    public static function badXml(): iterable
    {
        $xml = self::invoice()->toXml();
        yield 'empty' => [''];
        yield 'broken' => ['<Invoice>'];
        yield 'other document' => ['<a/>'];
        yield 'doctype' => [str_replace('<Invoice', '<!DOCTYPE Invoice [<!ENTITY x "y">]><Invoice', $xml)];
        yield 'huge number' => [str_replace('>500</cbc:PriceAmount>', '>1e999999999</cbc:PriceAmount>', $xml)];
    }

    #[DataProvider('badXml')]
    public function testBadXmlIsRejected(string $xml): void
    {
        $this->expectException(InvalidXml::class);
        EInvoice::fromXml($xml);
    }

    public function testJsonErrorsNameThePlace(): void
    {
        $this->expectException(InvalidJson::class);
        $this->expectExceptionMessage('lines.0.vat.category has an unknown value.');
        EInvoice::fromJson(str_replace('"category": "S"', '"category": "Q"', self::invoice()->toJson()));
    }

    /** Needs the official samples: PEPPOL_EXAMPLES=/path/to/rules/examples */
    public function testOfficialExamplesHaveTheSameTotals(): void
    {
        $dir = getenv('PEPPOL_EXAMPLES');
        if ($dir === false) {
            self::markTestSkipped('PEPPOL_EXAMPLES is not set.');
        }
        $files = glob("$dir/*.xml") ?: [];
        self::assertNotSame([], $files);
        foreach ($files as $file) {
            $differences = EInvoice::fromXml((string) file_get_contents($file))->differences;
            // TaxTotal[2] is VAT in an accounting currency, kept only when it is EUR.
            $amounts = preg_grep('/(LegalMonetaryTotal|TaxTotal\[1\]).*Amount\[\d+\]$/', array_keys($differences)) ?: [];
            self::assertSame([], array_values($amounts), basename($file));
        }
    }

    public function testJsonKeepsAnInvoiceWithoutItems(): void
    {
        $invoice = EInvoice::make()->number('1')->supplier(self::party('A'))->customer(self::party('B'));
        self::assertEquals($invoice->build(), EInvoice::fromJson($invoice->toJson()));
    }

    #[DataProvider('documents')]
    public function testReadablePage(EInvoice $builder): void
    {
        $builder = $builder->note('<script>alert(1)</script>');
        foreach (['sk', 'en'] as $locale) {
            $html = $builder->toHtml($locale);
            self::assertTrue((new \DOMDocument())->loadXML(str_replace(['<br>', '<!DOCTYPE html>'], ['<br/>', ''], (string) preg_replace('/<meta[^>]*>/', '', $html))));
            self::assertStringNotContainsString('<script', $html);
            $payable = explode('.', $builder->build()->totals()->payable);
            self::assertStringContainsString($payable[1], $html);
        }
        self::assertStringContainsString("1\u{a0}234\u{a0}567,50\u{a0}EUR", self::invoice()->addItem('X', 1, '1234067.5', Vat::rate(0))
            ->toHtml());
    }

    public function testIbanChecksum(): void
    {
        $rules = static fn(string $iban): array => array_column(EInvoice::make()->number('1')
            ->supplier(new Party('A', new Address(null)))->customer(new Party('B', new Address(null)))
            ->payment($iban)->validate()->violations, 'rule');

        self::assertNotContains('EISK-07', $rules('SK31 1200 0000 1987 4263 7541'));
        self::assertNotContains('EISK-07', $rules('GB82WEST12345698765432'));
        self::assertContains('EISK-07', $rules('SK31 1200 0000 1987 4263 7514'));
    }

    #[DataProvider('guide')]
    public function testGuide(string $code): void
    {
        /** @var EInvoice $faktura */
        $faktura = eval($code . "\nreturn \$faktura;");
        self::assertSame([], $faktura->validate()->messages());
        self::assertSame([], EInvoice::fromXml($faktura->toXml())->differences);
    }

    /** @return iterable<string, array{string}> */
    public static function guide(): iterable
    {
        $guide = str_replace("\r", '', (string) file_get_contents(__DIR__ . '/../docs/navod.md'));
        preg_match_all('/^```php\n(.+?)^```/ms', $guide, $code);
        preg_match_all('/^## (.+)$/m', $guide, $titles);
        foreach ($titles[1] as $index => $title) {
            yield $title => [$code[1][0] . $code[1][$index + 1]];
        }
    }
}
