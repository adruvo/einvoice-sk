<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Ubl;

use Adruvo\EInvoice\Decimal;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Line;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Model\VatCategory;

/** Writes Peppol BIS Billing 3.0 and Self-Billing 3.0 (UBL 2.1). The order of elements is fixed by the UBL schema. */
final class UblWriter
{
    public function write(Invoice $invoice): string
    {
        $credit = $invoice->type->isCreditNote();
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        // Elements are created without createElementNS(), which is very slow for long invoices before PHP 8.3.
        $root = $dom->createElement($credit ? 'CreditNote' : 'Invoice');
        $dom->appendChild($root);
        $root->setAttribute('xmlns', $credit ? Ns::CREDIT_NOTE : Ns::INVOICE);
        $root->setAttribute('xmlns:cac', Ns::CAC);
        $root->setAttribute('xmlns:cbc', Ns::CBC);

        $this->header($root, $invoice, $credit);
        $this->party($this->node($root, 'AccountingSupplierParty'), $invoice->supplier, true);
        $this->party($this->node($root, 'AccountingCustomerParty'), $invoice->customer, false);
        $this->delivery($root, $invoice);
        $this->payment($root, $invoice, $credit);
        foreach ($invoice->allowances as $item) {
            $this->allowance($root, $item, $invoice->currency);
        }
        $this->totals($root, $invoice);
        $fields = new FieldWriter($root);
        foreach ($invoice->lines as $index => $line) {
            $node = $this->line($root, $line, (string) ($index + 1), $invoice->currency, $credit);
            foreach ($line->fields as $path => $value) {
                $fields->set($path, $value, $node);
            }
        }

        foreach ($invoice->fields as $path => $value) {
            $fields->set($path, $value);
        }

        return (string) $dom->saveXML();
    }

    private function header(\DOMElement $root, Invoice $invoice, bool $credit): void
    {
        $this->text($root, 'CustomizationID', Ns::customization($invoice->type));
        $this->text($root, 'ProfileID', Ns::profile($invoice->type));
        $this->text($root, 'ID', $invoice->number);
        $this->date($root, 'IssueDate', $invoice->issueDate);
        if ($credit) {
            $this->date($root, 'TaxPointDate', $invoice->taxPointDate);
            $this->text($root, 'CreditNoteTypeCode', $invoice->type->value);
            $this->text($root, 'Note', $invoice->note);
        } else {
            $this->date($root, 'DueDate', $invoice->dueDate);
            $this->text($root, 'InvoiceTypeCode', $invoice->type->value);
            $this->text($root, 'Note', $invoice->note);
            $this->date($root, 'TaxPointDate', $invoice->taxPointDate);
        }
        $this->text($root, 'DocumentCurrencyCode', $invoice->currency);
        $this->text($root, 'TaxCurrencyCode', $invoice->vatInEur === null ? null : $invoice->vatCurrency);
        $this->text($root, 'BuyerReference', $invoice->buyerReference);
        if (($invoice->orderReference ?? '') !== '') {
            $this->text($this->node($root, 'OrderReference'), 'ID', $invoice->orderReference);
        }
        foreach ($invoice->precedingInvoices as $number) {
            $reference = $this->node($this->node($root, 'BillingReference'), 'InvoiceDocumentReference');
            $this->text($reference, 'ID', $number);
        }
        foreach ($invoice->attachments as $file) {
            $reference = $this->node($root, 'AdditionalDocumentReference');
            $this->text($reference, 'ID', $file->id ?? $file->filename);
            $this->text($reference, 'DocumentDescription', $file->description);
            $this->text($this->node($reference, 'Attachment'), 'EmbeddedDocumentBinaryObject', $file->data, [
                'mimeCode' => $file->mimeType,
                'filename' => $file->filename,
            ]);
        }
    }

    private function party(\DOMElement $parent, Party $party, bool $supplier): void
    {
        $node = $this->node($parent, 'Party');
        $this->text($node, 'EndpointID', $party->endpointId(), ['schemeID' => $party->endpointScheme()]);

        $address = $this->node($node, 'PostalAddress');
        $this->text($address, 'StreetName', $party->address->street);
        $this->text($address, 'CityName', $party->address->city);
        $this->text($address, 'PostalZone', $party->address->postalCode);
        $this->text($this->node($address, 'Country'), 'IdentificationCode', $party->address->country);

        if (($party->icDph ?? '') !== '') {
            $tax = $this->node($node, 'PartyTaxScheme');
            $this->text($tax, 'CompanyID', $party->icDph);
            $this->text($this->node($tax, 'TaxScheme'), 'ID', 'VAT');
        }

        $legal = $this->node($node, 'PartyLegalEntity');
        $this->text($legal, 'RegistrationName', $party->name);
        $scheme = $party->icoScheme ?? ($party->address->country === 'SK' ? Party::SCHEME_ICO : null);
        $this->text($legal, 'CompanyID', $party->ico, ['schemeID' => $scheme]);
        $this->text($legal, 'CompanyLegalForm', $supplier ? $party->legalForm : null);

        if (($party->contactName ?? $party->phone ?? $party->email) !== null) {
            $contact = $this->node($node, 'Contact');
            $this->text($contact, 'Name', $party->contactName);
            $this->text($contact, 'Telephone', $party->phone);
            $this->text($contact, 'ElectronicMail', $party->email);
        }
    }

    private function delivery(\DOMElement $root, Invoice $invoice): void
    {
        if ($invoice->deliveryDate === null && $invoice->deliveryCountry === null) {
            return;
        }
        $node = $this->node($root, 'Delivery');
        $this->date($node, 'ActualDeliveryDate', $invoice->deliveryDate);
        if ($invoice->deliveryCountry !== null) {
            $address = $this->node($this->node($node, 'DeliveryLocation'), 'Address');
            $this->text($this->node($address, 'Country'), 'IdentificationCode', $invoice->deliveryCountry);
        }
    }

    private function payment(\DOMElement $root, Invoice $invoice, bool $credit): void
    {
        $payment = $invoice->payment;
        if ($payment !== null) {
            $node = $this->node($root, 'PaymentMeans');
            $this->text($node, 'PaymentMeansCode', $payment->code);
            $this->date($node, 'PaymentDueDate', $credit ? $invoice->dueDate : null);
            $this->text($node, 'PaymentID', $payment->reference);
            if ($payment->iban !== null) {
                $account = $this->node($node, 'PayeeFinancialAccount');
                $this->text($account, 'ID', str_replace(' ', '', $payment->iban));
                if ($payment->bic !== null) {
                    $this->text($this->node($account, 'FinancialInstitutionBranch'), 'ID', $payment->bic);
                }
            }
        }
        if (($invoice->paymentTerms ?? '') !== '') {
            $this->text($this->node($root, 'PaymentTerms'), 'Note', $invoice->paymentTerms);
        }
    }

    private function totals(\DOMElement $root, Invoice $invoice): void
    {
        $totals = $invoice->totals();
        $currency = $invoice->currency;

        $tax = $this->node($root, 'TaxTotal');
        $this->amount($tax, 'TaxAmount', $totals->vatTotal, $currency);
        foreach ($totals->vat as $subtotal) {
            $node = $this->node($tax, 'TaxSubtotal');
            $this->amount($node, 'TaxableAmount', $subtotal->base, $currency);
            $this->amount($node, 'TaxAmount', $subtotal->tax, $currency);
            $this->vat($node, 'TaxCategory', $subtotal->vat, true);
        }
        if ($invoice->vatInEur !== null) {
            $this->amount($this->node($root, 'TaxTotal'), 'TaxAmount', $invoice->vatInEur, $invoice->vatCurrency);
        }

        $sum = $this->node($root, 'LegalMonetaryTotal');
        $this->amount($sum, 'LineExtensionAmount', $totals->lines, $currency);
        $this->amount($sum, 'TaxExclusiveAmount', $totals->withoutVat, $currency);
        $this->amount($sum, 'TaxInclusiveAmount', $totals->withVat, $currency);
        $optional = [
            'AllowanceTotalAmount' => $totals->discounts,
            'ChargeTotalAmount' => $totals->surcharges,
            'PrepaidAmount' => $invoice->prepaid,
            'PayableRoundingAmount' => $invoice->rounding,
        ];
        foreach ($optional as $name => $value) {
            if (!Decimal::of($value)->isZero()) {
                $this->amount($sum, $name, $value, $currency);
            }
        }
        $this->amount($sum, 'PayableAmount', $totals->payable, $currency);
    }

    private function line(\DOMElement $root, Line $line, string $id, string $currency, bool $credit): \DOMElement
    {
        $node = $this->node($root, $credit ? 'CreditNoteLine' : 'InvoiceLine');
        $this->text($node, 'ID', $line->id ?? $id);
        $quantity = $credit ? 'CreditedQuantity' : 'InvoicedQuantity';
        $this->text($node, $quantity, $line->quantity, ['unitCode' => $line->unit]);
        $this->amount($node, 'LineExtensionAmount', $line->netAmount(), $currency);
        foreach ($line->allowances as $item) {
            $this->allowance($node, new AllowanceCharge($item->charge, $item->amount, $item->reason, null, $item->reasonCode), $currency);
        }

        $item = $this->node($node, 'Item');
        $this->text($item, 'Description', $line->description);
        $this->text($item, 'Name', $line->name);
        $this->vat($item, 'ClassifiedTaxCategory', $line->vat, false);

        $price = $this->node($node, 'Price');
        $this->text($price, 'PriceAmount', $line->price, ['currencyID' => $currency]);
        if ($line->baseQuantity !== '1') {
            $this->text($price, 'BaseQuantity', $line->baseQuantity, ['unitCode' => $line->unit]);
        }

        return $node;
    }

    private function allowance(\DOMElement $parent, AllowanceCharge $item, string $currency): void
    {
        $node = $this->node($parent, 'AllowanceCharge');
        $this->text($node, 'ChargeIndicator', $item->charge ? 'true' : 'false');
        $this->text($node, 'AllowanceChargeReasonCode', $item->reasonCode);
        $this->text($node, 'AllowanceChargeReason', $item->reason);
        $this->amount($node, 'Amount', $item->amount, $currency);
        if ($item->vat !== null) {
            $this->vat($node, 'TaxCategory', $item->vat, false);
        }
    }

    private function vat(\DOMElement $parent, string $name, Vat $vat, bool $withReason): void
    {
        $node = $this->node($parent, $name);
        $this->text($node, 'ID', $vat->category->value);
        $this->text($node, 'Percent', $vat->category === VatCategory::OutsideScope ? null : $vat->rate);
        $this->text($node, 'TaxExemptionReasonCode', $withReason ? $vat->reasonCode : null);
        $this->text($node, 'TaxExemptionReason', $withReason ? $vat->reason : null);
        $this->text($this->node($node, 'TaxScheme'), 'ID', 'VAT');
    }

    private function amount(\DOMElement $parent, string $name, string $value, string $currency): void
    {
        $this->text($parent, $name, (string) Decimal::round(Decimal::of($value)), ['currencyID' => $currency]);
    }

    private function date(\DOMElement $parent, string $name, ?\DateTimeImmutable $date): void
    {
        $this->text($parent, $name, $date?->format('Y-m-d'));
    }

    private function node(\DOMElement $parent, string $name): \DOMElement
    {
        $node = $this->document($parent)->createElement('cac:' . $name);
        $parent->appendChild($node);

        return $node;
    }

    /** @param array<string, string|null> $attributes */
    private function text(\DOMElement $parent, string $name, ?string $value, array $attributes = []): void
    {
        $value = trim($value ?? '');
        if ($value === '') {
            return; // Peppol forbids empty elements.
        }
        if ($name !== 'EmbeddedDocumentBinaryObject' && preg_match('/^[^\x00-\x08\x0B\x0C\x0E-\x1F]*$/uD', $value) !== 1) {
            throw new \InvalidArgumentException($name . ' contains characters that are not allowed in XML.');
        }
        $document = $this->document($parent);
        $node = $document->createElement('cbc:' . $name);
        $node->appendChild($document->createTextNode($value));
        foreach ($attributes as $key => $attribute) {
            if ($attribute !== null) {
                $node->setAttribute($key, $attribute);
            }
        }
        $parent->appendChild($node);
    }

    private function document(\DOMElement $node): \DOMDocument
    {
        return $node->ownerDocument ?? throw new \LogicException('Detached element.');
    }
}
