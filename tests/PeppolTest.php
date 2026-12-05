<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Tests;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Units;
use Adruvo\EInvoice\Peppol\ParticipantLookup;
use Adruvo\EInvoice\Sapi\Transport;
use Adruvo\EInvoice\Ubl\Ns;
use Adruvo\EInvoice\Ubl\UblReader;
use Adruvo\EInvoice\Validation\CodeLists;
use Adruvo\EInvoice\Validation\OfficialValidator;
use PHPUnit\Framework\TestCase;

final class PeppolTest extends TestCase
{
    public function testLookup(): void
    {
        $transport = new class implements Transport {
            public string $url = '';

            public function request(string $method, string $url, array $headers, ?string $body): array
            {
                $this->url = $url;
                $type = rawurlencode('busdox-docid-qns::' . Ns::documentTypeId(DocumentType::Invoice));

                return [200, "<a><smp:ServiceMetadataReference href=\"https://smp.example/x/services/$type\" /></a>"];
            }
        };
        $host = '';
        // Expected host: example in the Peppol Policy for use of identifiers 4.4.0.
        $lookup = new ParticipantLookup($transport, dns: static function (string $name) use (&$host): array {
            $host = $name;

            return [['services' => 'Meta:SMP', 'regex' => '!.*!https://smp.example/!']];
        });

        self::assertTrue($lookup->canReceive('0088:123ABC'));
        self::assertFalse($lookup->canReceive('0088:123abc', DocumentType::CreditNote));
        self::assertSame('https://smp.example/iso6523-actorid-upis%3A%3A0088%3A123abc', $transport->url);
        self::assertStringStartsWith('Y7DZFXAF3D4CJZ4KCGRXTEC6TWVCGA4KY7ZWA5BOIF6MSWD4TDRQ.iso6523-actorid-upis.', $host);
        self::assertFalse((new ParticipantLookup($transport, dns: static fn(): array => []))->canReceive('0245:2020000004'));
    }

    public function testInvoiceInPeppolEnvelope(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/fixtures/invoice.xml');
        $envelope = '<s:StandardBusinessDocument xmlns:s="' . Ns::SBDH . '"><s:StandardBusinessDocumentHeader/>'
            . preg_replace('/^<\?xml.*?\?>/', '', $xml) . '</s:StandardBusinessDocument>';

        self::assertEquals(EInvoice::fromXml($xml), EInvoice::fromXml($envelope));
        self::assertEquals(EInvoice::fromXml($xml), EInvoice::fromXml((new UblReader())->unwrap($envelope)));
    }

    public function testHiddenDoctypeIsRejected(): void
    {
        $this->expectExceptionMessage('DOCTYPE');
        EInvoice::fromXml('<!--' . str_repeat('x', 20_000) . '--><!DOCTYPE a [<!ENTITY b "c">]><a d="&b;"/>');
    }

    public function testUnitNamesHaveOfficialCodes(): void
    {
        foreach (Units::all() as $name => $code) {
            self::assertTrue(CodeLists::has(CodeLists::UNITS, $code), $name);
        }
        self::assertSame(['H87', 'HUR', 'XPK'], [Units::code('ks'), Units::code('Hod.'), Units::code('XPK')]);
    }

    public function testLargeAttachmentSurvivesImport(): void
    {
        $content = random_bytes(12_000_000);
        $invoice = EInvoice::fromXml((string) file_get_contents(__DIR__ . '/fixtures/invoice.xml'))->invoice;
        $xml = EInvoice::make()->number('1')->dueDate('2027-01-30')->supplier($invoice->supplier)->customer($invoice->customer)
            ->buyerReference('x')->addItem('Práca', 2, 10, $invoice->lines[0]->vat, 'hod')
            ->attach(Attachment::fromContent('vykaz.pdf', $content, 'Výkaz prác'))->toXml();
        $imported = EInvoice::fromXml($xml);

        self::assertSame([], $imported->differences);
        self::assertTrue($content === $imported->invoice->attachments[0]->content());
        $this->expectException(\InvalidArgumentException::class);
        Attachment::fromContent('virus.exe', 'x');
    }

    /** Needs intragile/php-einvoicing and PEPPOL_RULES=/path/to/installed/rules */
    public function testOfficialValidation(): void
    {
        $rules = getenv('PEPPOL_RULES');
        if ($rules === false) {
            self::markTestSkipped('PEPPOL_RULES is not set.');
        }
        $validator = new OfficialValidator($rules);
        $xml = (string) file_get_contents(__DIR__ . '/fixtures/invoice.xml');
        self::assertSame([], $validator->validateXml($xml)->messages());
        self::assertSame([], $validator->validate(EInvoice::fromXml($xml)->invoice)->messages());

        $wrong = $validator->validateXml(str_replace('>615.00</cbc:PayableAmount>', '>600.00</cbc:PayableAmount>', $xml));
        self::assertSame('BR-CO-16', $wrong->errors()[0]->rule);
        // A field the built-in check does not look at.
        $invoice = EInvoice::fromXml(str_replace('<cac:AccountingSupplierParty>', '<cac:InvoicePeriod><cbc:StartDate>2027-02-01</cbc:StartDate>'
            . '<cbc:EndDate>2027-01-01</cbc:EndDate></cac:InvoicePeriod><cac:AccountingSupplierParty>', $xml))->invoice;
        self::assertContains('BR-29', array_column($validator->validate($invoice)->errors(), 'rule'));

        $selfBilled = str_replace([':poacc:billing:', '>380<'], [':poacc:selfbilling:', '>389<'], $xml);
        self::assertSame([], $validator->validateXml($selfBilled)->messages());
        self::assertFalse($validator->validateXml(str_replace('>389<', '>380<', $selfBilled))->isValid());
    }
}
