<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Ubl;

use Adruvo\EInvoice\Decimal;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Line;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Payment;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Model\VatCategory;

final class UblReader
{
    public function __construct(private readonly int $maxBytes = 150_000_000) {}

    public function read(string $xml): ImportedInvoice
    {
        $root = $this->load($xml);
        try {
            $this->sort($root);
            $invoice = $this->invoice($root);
            $written = $this->load((new UblWriter())->write($invoice));
            $this->sort($written);
            [$fields, $lineFields, $differences] = $this->others($root, $written);
            if ($fields !== [] || $lineFields !== []) {
                $invoice = $this->invoice($root, $fields, $lineFields);
            }

            return new ImportedInvoice($invoice, $differences);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidXml($e->getMessage(), 0, $e);
        }
    }

    /**
     * Everything the typed model does not know: official Peppol fields to keep, and real differences.
     *
     * @return array{array<string, string>, array<int, array<string, string>>, array<string, string>}
     */
    private function others(\DOMElement $root, \DOMElement $written): array
    {
        $writer = new FieldWriter($written);
        $known = $this->leaves($written);
        $fields = $lines = $differences = [];
        $nodes = $this->all($written, $written->localName . 'Line');
        foreach ($this->leaves($root) as $path => $value) {
            if (($known[$path] ?? null) === $value || ($value === '0' && str_starts_with($path, '/LegalMonetaryTotal'))) {
                continue;
            }
            $line = null;
            $field = ltrim(str_replace('[1]', '', $path), '/');
            if (preg_match('~^/(?:Invoice|CreditNote)Line\[(\d+)\]/(.+)$~D', $path, $match) === 1) {
                $line = (int) $match[1] - 1;
                $field = str_replace('[1]', '', $match[2]);
            }
            try {
                if (isset($known[$path])) {
                    throw new \InvalidArgumentException('The value is different.');
                }
                $writer->set($field, $value, $line === null ? null : $nodes[$line]);
            } catch (\InvalidArgumentException) {
                $differences[$path] = $value;
                continue;
            }
            if ($line === null) {
                $fields[$field] = $value;
            } else {
                $lines[$line][$field] = $value;
            }
        }

        return [$fields, $lines, $differences];
    }

    /** Puts repeated elements into the order in which the writer creates them. It has no meaning in UBL. */
    private function sort(\DOMElement $root): void
    {
        $first = [
            'AdditionalDocumentReference' => fn(\DOMElement $n): string => $this->all($n, 'Attachment/EmbeddedDocumentBinaryObject') === [] ? '1' : '0',
            'PartyTaxScheme' => fn(\DOMElement $n): string => $this->get($n, 'TaxScheme/ID') === 'VAT' ? '0' : '1',
            'TaxTotal' => fn(\DOMElement $n): string => $this->all($n, 'TaxSubtotal') === [] ? '1' : '0',
            'TaxSubtotal' => fn(\DOMElement $n): string => $this->get($n, 'TaxCategory/ID') . '|' . Decimal::plain($this->get($n, 'TaxCategory/Percent') ?? '0'),
        ];
        foreach ($first as $name => $key) {
            $groups = [];
            foreach ($root->getElementsByTagNameNS(Ns::CAC, $name) as $node) {
                $groups[spl_object_id($node->parentNode ?? $root)][] = $node;
            }
            foreach ($groups as $nodes) {
                $sorted = $nodes;
                usort($sorted, static fn(\DOMElement $a, \DOMElement $b): int => strcmp($key($a), $key($b)));
                $end = end($nodes)->nextSibling;
                foreach ($sorted as $node) {
                    $node->parentNode?->insertBefore($node, $end);
                }
            }
        }
    }

    /** Takes the invoice out of the Peppol envelope. An invoice without an envelope stays the same. */
    public function unwrap(string $xml): string
    {
        $root = $this->load($xml);
        if ($root->parentNode instanceof \DOMDocument) {
            return $xml;
        }
        $invoice = new \DOMDocument('1.0', 'UTF-8');
        $invoice->appendChild($invoice->importNode($root, true));

        return (string) $invoice->saveXML();
    }

    private function load(string $xml): \DOMElement
    {
        if (strlen($xml) > $this->maxBytes) {
            throw new InvalidXml('The document is too large.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $this->rejectDoctype($xml);
            $dom = new \DOMDocument();
            if ($xml === '' || !$dom->loadXML($xml, LIBXML_NONET | LIBXML_PARSEHUGE)) {
                $error = libxml_get_last_error();
                throw new InvalidXml('Not well-formed XML: ' . ($error === false ? 'empty document' : trim($error->message)));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $root = $dom->documentElement;
        if ($root?->namespaceURI === Ns::SBDH) {
            $root = $root->lastElementChild; // The envelope of the Peppol network: a header, then the document.
        }
        if ($root === null || !in_array([$root->namespaceURI, $root->localName], [
            [Ns::INVOICE, 'Invoice'],
            [Ns::CREDIT_NOTE, 'CreditNote'],
        ], true)) {
            throw new InvalidXml('The document is not a UBL 2.1 Invoice or CreditNote.');
        }

        return $root;
    }

    /** Must run before the whole document is parsed, because that happens without the size limits of libxml. */
    private function rejectDoctype(string $xml): void
    {
        $reader = $xml === '' ? false : \XMLReader::XML($xml, null, LIBXML_NONET);
        if (!$reader instanceof \XMLReader) {
            return;
        }
        while ($reader->read() && $reader->nodeType !== \XMLReader::ELEMENT) {
            if ($reader->nodeType === \XMLReader::DOC_TYPE) {
                throw new InvalidXml('DOCTYPE is not allowed.');
            }
        }
        $reader->close();
    }

    /**
     * @param array<string, string>             $fields
     * @param array<int, array<string, string>> $lineFields
     */
    private function invoice(\DOMElement $root, array $fields = [], array $lineFields = []): Invoice
    {
        $credit = $root->localName === 'CreditNote';
        $code = $this->must($root, $credit ? 'CreditNoteTypeCode' : 'InvoiceTypeCode');
        $type = DocumentType::tryFrom($code);
        if ($type === null || $type->isCreditNote() !== $credit) {
            throw new InvalidXml(sprintf('Unsupported document type code "%s".', $code));
        }

        $vatInEur = null;
        $vatCurrency = $this->get($root, 'TaxCurrencyCode');
        if ($vatCurrency !== null) {
            foreach ($this->all($root, 'TaxTotal') as $total) {
                if ($this->all($total, 'TaxSubtotal') === []) {
                    $vatInEur = $this->get($total, 'TaxAmount');
                }
            }
        }

        // Exemption reasons are stored once per VAT category, not on the lines.
        $reasons = [];
        foreach ($this->all($root, 'TaxTotal/TaxSubtotal/TaxCategory') as $category) {
            $reasons[(string) $this->get($category, 'ID')] = [
                $this->get($category, 'TaxExemptionReason'),
                $this->get($category, 'TaxExemptionReasonCode'),
            ];
        }

        $dueDate = $this->get($root, $credit ? 'PaymentMeans/PaymentDueDate' : 'DueDate');
        $means = $this->all($root, 'PaymentMeans')[0] ?? null;

        return new Invoice(
            number: $this->must($root, 'ID'),
            issueDate: $this->date($this->must($root, 'IssueDate')),
            supplier: $this->party($root, 'AccountingSupplierParty/Party'),
            customer: $this->party($root, 'AccountingCustomerParty/Party'),
            lines: array_map(
                fn(\DOMElement $line, int $index): Line => $this->line($line, $credit, $reasons, $lineFields[$index] ?? []),
                $nodes = $this->all($root, $credit ? 'CreditNoteLine' : 'InvoiceLine'),
                array_keys($nodes),
            ),
            type: $type,
            currency: $this->must($root, 'DocumentCurrencyCode'),
            dueDate: $dueDate === null ? null : $this->date($dueDate),
            taxPointDate: $this->optionalDate($root, 'TaxPointDate'),
            deliveryDate: $this->optionalDate($root, 'Delivery/ActualDeliveryDate'),
            deliveryCountry: $this->get($root, 'Delivery/DeliveryLocation/Address/Country/IdentificationCode'),
            buyerReference: $this->get($root, 'BuyerReference'),
            orderReference: $this->get($root, 'OrderReference/ID'),
            note: $this->get($root, 'Note'),
            paymentTerms: $this->get($root, 'PaymentTerms/Note'),
            payment: $means === null ? null : new Payment(
                $this->get($means, 'PayeeFinancialAccount/ID'),
                $this->get($means, 'PaymentID'),
                $this->get($means, 'PayeeFinancialAccount/FinancialInstitutionBranch/ID'),
                $this->must($means, 'PaymentMeansCode'),
            ),
            allowances: $this->allowances($root, $reasons),
            precedingInvoices: array_map(
                static fn(\DOMElement $id): string => trim($id->textContent),
                $this->all($root, 'BillingReference/InvoiceDocumentReference/ID'),
            ),
            prepaid: $this->get($root, 'LegalMonetaryTotal/PrepaidAmount') ?? 0,
            rounding: $this->get($root, 'LegalMonetaryTotal/PayableRoundingAmount') ?? 0,
            vatInEur: $vatInEur,
            attachments: $this->attachments($root),
            fields: $fields,
            vatCurrency: $vatCurrency ?? 'EUR',
        );
    }

    private function party(\DOMElement $root, string $path): Party
    {
        $node = $this->all($root, $path)[0] ?? throw new InvalidXml('Missing element ' . $path . '.');
        $endpoint = $this->all($node, 'EndpointID')[0] ?? null;
        $scheme = $endpoint?->getAttribute('schemeID');
        $value = $endpoint === null ? null : trim($endpoint->textContent);
        $isDic = $scheme === Party::SCHEME_DIC;
        $company = $this->all($node, 'PartyLegalEntity/CompanyID')[0] ?? null;

        $icDph = null;
        foreach ($this->all($node, 'PartyTaxScheme') as $tax) {
            if ($this->get($tax, 'TaxScheme/ID') === 'VAT') {
                $icDph = $this->get($tax, 'CompanyID');
            }
        }

        return new Party(
            name: $this->must($node, 'PartyLegalEntity/RegistrationName'),
            address: new Address(
                $this->get($node, 'PostalAddress/StreetName'),
                $this->get($node, 'PostalAddress/CityName'),
                $this->get($node, 'PostalAddress/PostalZone'),
                $this->must($node, 'PostalAddress/Country/IdentificationCode'),
            ),
            dic: $isDic ? $value : null,
            ico: $company === null ? null : trim($company->textContent),
            icDph: $icDph,
            legalForm: $this->get($node, 'PartyLegalEntity/CompanyLegalForm'),
            contactName: $this->get($node, 'Contact/Name'),
            phone: $this->get($node, 'Contact/Telephone'),
            email: $this->get($node, 'Contact/ElectronicMail'),
            endpoint: $isDic ? null : $value,
            endpointScheme: $isDic ? null : $scheme,
            icoScheme: $company?->hasAttribute('schemeID') === true ? $company->getAttribute('schemeID') : null,
        );
    }

    /**
     * @param array<string, array{string|null, string|null}> $reasons
     * @param array<string, string>                          $fields
     */
    private function line(\DOMElement $node, bool $credit, array $reasons, array $fields): Line
    {
        $name = $credit ? 'CreditedQuantity' : 'InvoicedQuantity';
        $quantity = $this->all($node, $name)[0] ?? throw new InvalidXml('Missing element ' . $name . '.');
        $vat = $this->all($node, 'Item/ClassifiedTaxCategory')[0]
            ?? throw new InvalidXml('Missing element ClassifiedTaxCategory.');

        return new Line(
            name: $this->must($node, 'Item/Name'),
            quantity: trim($quantity->textContent),
            price: $this->must($node, 'Price/PriceAmount'),
            vat: $this->vat($vat, $reasons),
            unit: $quantity->getAttribute('unitCode'),
            description: $this->get($node, 'Item/Description'),
            allowances: $this->allowances($node, $reasons),
            baseQuantity: $this->get($node, 'Price/BaseQuantity') ?? 1,
            id: $this->must($node, 'ID'),
            fields: $fields,
        );
    }

    /**
     * @param array<string, array{string|null, string|null}> $reasons
     *
     * @return list<AllowanceCharge>
     */
    private function allowances(\DOMElement $parent, array $reasons): array
    {
        return array_map(function (\DOMElement $node) use ($reasons): AllowanceCharge {
            $vat = $this->all($node, 'TaxCategory')[0] ?? null;

            return new AllowanceCharge(
                in_array($this->get($node, 'ChargeIndicator'), ['true', '1'], true),
                $this->must($node, 'Amount'),
                $this->get($node, 'AllowanceChargeReason') ?? '',
                $vat === null ? null : $this->vat($vat, $reasons),
                $this->get($node, 'AllowanceChargeReasonCode'),
            );
        }, $this->all($parent, 'AllowanceCharge'));
    }

    /** @return list<Attachment> */
    private function attachments(\DOMElement $root): array
    {
        $result = [];
        foreach ($this->all($root, 'AdditionalDocumentReference') as $node) {
            $file = $this->all($node, 'Attachment/EmbeddedDocumentBinaryObject')[0] ?? null;
            if ($file !== null) {
                $result[] = new Attachment(
                    $file->getAttribute('filename'),
                    (string) preg_replace('/\s+/', '', $file->textContent),
                    $file->getAttribute('mimeCode'),
                    $this->get($node, 'DocumentDescription'),
                    $this->must($node, 'ID'),
                );
            }
        }

        return $result;
    }

    /** @param array<string, array{string|null, string|null}> $reasons */
    private function vat(\DOMElement $node, array $reasons): Vat
    {
        $code = $this->must($node, 'ID');
        $category = VatCategory::tryFrom($code)
            ?? throw new InvalidXml(sprintf('Unsupported VAT category "%s".', $code));

        return new Vat($category, $this->get($node, 'Percent') ?? 0, ...$reasons[$code] ?? []);
    }

    private function optionalDate(\DOMElement $node, string $path): ?\DateTimeImmutable
    {
        $value = $this->get($node, $path);

        return $value === null ? null : $this->date($value);
    }

    private function date(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidXml(sprintf('"%s" is not a valid date.', $value));
        }

        return $date;
    }

    private function must(\DOMElement $node, string $path): string
    {
        return $this->get($node, $path) ?? throw new InvalidXml('Missing element ' . $path . '.');
    }

    private function get(\DOMElement $node, string $path): ?string
    {
        $found = $this->all($node, $path)[0] ?? null;
        $value = $found === null ? '' : trim($found->textContent);

        return $value === '' ? null : $value;
    }

    /** @return list<\DOMElement> */
    private function all(\DOMElement $node, string $path): array
    {
        $current = [$node];
        foreach (explode('/', $path) as $name) {
            $next = [];
            foreach ($current as $parent) {
                foreach ($parent->childNodes as $child) {
                    if ($child instanceof \DOMElement && $child->localName === $name
                        && in_array($child->namespaceURI, [Ns::CAC, Ns::CBC], true)) {
                        $next[] = $child;
                    }
                }
            }
            $current = $next;
        }

        return $current;
    }

    /** @return array<string, string> every text and attribute, keyed by its path */
    private function leaves(\DOMElement $node, string $path = ''): array
    {
        $result = [];
        foreach ($node->attributes ?? [] as $attribute) {
            $result[$path . '/@' . $attribute->localName] = trim($attribute->value);
        }
        $count = [];
        $hasChildren = false;
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $hasChildren = true;
                $name = (string) $child->localName;
                $count[$name] = ($count[$name] ?? 0) + 1;
                $result += $this->leaves($child, $path . '/' . $name . '[' . $count[$name] . ']');
            }
        }
        if (!$hasChildren) {
            $text = trim($node->textContent);
            if ($node->localName === 'EmbeddedDocumentBinaryObject') {
                $text = (string) preg_replace('/\s+/', '', $text);
            }
            $numeric = preg_match('/(Amount|Quantity|Percent)\[\d+\]$/', $path) === 1;
            try {
                $result[$path] = $numeric ? Decimal::plain($text) : $text;
            } catch (\InvalidArgumentException) {
                $result[$path] = $text;
            }
        }

        return $result;
    }
}
