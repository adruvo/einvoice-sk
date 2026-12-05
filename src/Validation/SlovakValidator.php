<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

use Adruvo\EInvoice\Decimal;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Model\VatCategory;

/**
 * Built-in checks: the Peppol, EN 16931 and Slovak rules an invoice of this model can break most often.
 * It is not the complete official Schematron.
 */
final class SlovakValidator implements Validator
{
    /** @var list<Violation> */
    private array $found = [];

    public function validate(Invoice $invoice): Result
    {
        $this->found = [];
        $this->document($invoice);
        $this->party($invoice->supplier, 'supplier', 'dodávateľa');
        $this->party($invoice->customer, 'customer', 'odberateľa');
        $this->addresses($invoice);
        $this->lines($invoice);
        $this->vat($invoice);

        return new Result($this->found);
    }

    private function document(Invoice $i): void
    {
        $this->check($this->filled($i->number), 'BR-02', 'number', 'Chýba číslo faktúry.', 'The invoice number is missing.');
        $this->check(
            $this->filled($i->buyerReference) || $this->filled($i->orderReference),
            'PEPPOL-EN16931-R003',
            'buyerReference',
            'Doplňte referenciu odberateľa alebo číslo objednávky. Sieť Peppol vyžaduje aspoň jedno z nich.',
            'Add a buyer reference or an order number. Peppol requires at least one of them.',
        );
        $this->check(
            CodeLists::has(CodeLists::CURRENCIES, $i->currency),
            'BR-CL-04',
            'currency',
            'Neznáma mena. Použite trojpísmenový kód, napríklad EUR.',
            'Unknown currency. Use a three-letter code such as EUR.',
        );
        $this->check(
            $i->vatInEur === null || $i->currency !== $i->vatCurrency,
            'PEPPOL-EN16931-R005',
            'vatInEur',
            'DPH v eurách sa uvádza len na faktúre v cudzej mene.',
            'VAT in EUR is given only when the invoice currency is not EUR.',
        );
        $this->check(
            $i->currency === 'EUR' || $i->vatInEur !== null || Decimal::of($i->totals()->vatTotal)->isZero(),
            'EISK-01',
            'vatInEur',
            'Na faktúre v cudzej mene uveďte aj sumu DPH v eurách.',
            'State the VAT total in EUR when the invoice uses another currency.',
        );
        $this->check(
            !Decimal::of($i->totals()->payable)->isPositive() || $i->dueDate !== null || $this->filled($i->paymentTerms),
            'EISK-05',
            'dueDate',
            'Doplňte dátum splatnosti alebo platobné podmienky.',
            'Add a due date or payment terms.',
            Severity::Warning,
        );
        $this->check(
            $i->payment === null || !in_array($i->payment->code, ['30', '58'], true) || $this->filled($i->payment->iban),
            'BR-61',
            'payment.iban',
            'Pri platbe prevodom chýba číslo účtu (IBAN).',
            'A credit transfer needs an account number (IBAN).',
        );
        $this->check(
            $this->ibanMatches($i->payment->iban ?? ''),
            'EISK-07',
            'payment.iban',
            'IBAN nemá správny kontrolný súčet, skontrolujte preklep.',
            'The IBAN has a wrong checksum, check for a typo.',
            Severity::Warning,
        );
        $this->check(
            $i->vatInEur === null || Decimal::of($i->vatInEur)->getSign() * Decimal::of($i->totals()->vatTotal)->getSign() >= 0,
            'PEPPOL-EN16931-R055',
            'vatInEur',
            'DPH v eurách musí mať rovnaké znamienko ako DPH v mene faktúry.',
            'VAT in EUR must have the same sign as VAT in the invoice currency.',
        );
        $this->check(
            $i->payment === null || CodeLists::has(CodeLists::PAYMENT_MEANS, $i->payment->code),
            'BR-CL-16',
            'payment.code',
            'Neznámy kód spôsobu platby. Prevod na účet je 30.',
            'Unknown payment code. A credit transfer is 30.',
        );
        $this->check(
            !in_array($i->payment?->code, ['49', '59'], true) || isset($i->fields['PaymentMeans/PaymentMandate/ID']),
            'PEPPOL-EN16931-R061',
            'payment.code',
            'Pri inkase doplňte číslo mandátu.',
            'Direct debit needs a mandate reference, set the field PaymentMeans/PaymentMandate/ID.',
        );
        $this->check(
            $this->filled($i->supplier->ico) || $this->filled($i->supplier->icDph)
                || isset($i->fields['AccountingSupplierParty/Party/PartyIdentification/ID']),
            'BR-CO-26',
            'supplier.ico',
            'Dodávateľ musí mať uvedené IČO alebo IČ DPH.',
            'The supplier must have an IČO or a VAT number.',
        );
        // § 74 (1) j) of the VAT act 222/2004.
        $this->check(
            !$i->type->isSelfBilled() || $i->supplier->address->country !== 'SK'
                || str_contains((string) $i->note, 'vyhotovenie faktúry odberateľom'),
            'EISK-08',
            'note',
            'Do poznámky doplňte text „vyhotovenie faktúry odberateľom“, vyžaduje ho zákon o DPH.',
            'Add the text "vyhotovenie faktúry odberateľom" to the note, the Slovak VAT act requires it.',
            Severity::Warning,
        );
        if ($i->type === DocumentType::Corrected) {
            $this->check(
                $i->supplier->address->country === 'SK' && $i->customer->address->country === 'SK',
                'PEPPOL-EN16931-P0112',
                'type',
                'Opravnú faktúru (384) možno použiť len medzi dvoma slovenskými firmami.',
                'A corrected invoice (384) is allowed only between two Slovak companies.',
            );
            $this->check(
                $i->precedingInvoices !== [],
                'SK-R-001',
                'precedingInvoices',
                'Opravná faktúra musí odkazovať na pôvodnú faktúru.',
                'A corrected invoice must refer to the original invoice.',
            );
        }
    }

    /** @param 'supplier'|'customer' $path */
    private function party(Party $party, string $path, string $sk): void
    {
        $supplier = $path === 'supplier';
        $this->check(
            $this->filled($party->name),
            $supplier ? 'BR-06' : 'BR-07',
            "$path.name",
            "Chýba názov $sk.",
            "The name of the $path is missing.",
        );
        $this->check(
            $this->filled($party->endpointId()) && $this->filled($party->endpointScheme()),
            $supplier ? 'PEPPOL-EN16931-R020' : 'PEPPOL-EN16931-R010',
            "$path.dic",
            "Chýba DIČ $sk. Bez neho sa faktúra nedá doručiť cez Peppol.",
            "The DIČ of the $path is missing. Peppol uses it as the delivery address.",
        );
        $this->check(
            $party->endpointScheme() === null || CodeLists::has(CodeLists::ENDPOINT_SCHEMES, $party->endpointScheme()),
            'BR-CL-25',
            "$path.endpointScheme",
            "Neznámy typ elektronickej adresy $sk. Pre slovenské DIČ je to 0245.",
            "Unknown scheme of the $path endpoint. A Slovak DIČ uses 0245.",
        );
        $this->check(
            $party->icoScheme === null || CodeLists::has(CodeLists::COMPANY_SCHEMES, $party->icoScheme),
            'BR-CL-11',
            "$path.icoScheme",
            "Neznámy typ registračného čísla $sk. Pre slovenské IČO je to 0158.",
            "Unknown scheme of the $path registration number. A Slovak IČO uses 0158.",
        );
        $this->check(
            CodeLists::has(CodeLists::COUNTRIES, $party->address->country),
            'BR-CL-14',
            "$path.address.country",
            "Neznámy kód krajiny $sk. Použite dve písmená, napríklad SK.",
            "Unknown country code of the $path. Use two letters such as SK.",
        );
        $this->check(
            $party->dic === null || preg_match('/^\d{10}$/D', $party->dic) === 1,
            'EISK-02',
            "$path.dic",
            "DIČ $sk musí mať presne 10 číslic, bez predpony SK.",
            "The DIČ of the $path must have exactly 10 digits, without the SK prefix.",
        );
        $this->check(
            $party->address->country !== 'SK' || $party->ico === null || preg_match('/^\d{8}$/D', $party->ico) === 1,
            'EISK-03',
            "$path.ico",
            "IČO $sk musí mať 8 číslic.",
            "The IČO of the $path must have 8 digits.",
        );
        if ($this->filled($party->icDph)) {
            $vat = (string) $party->icDph;
            $this->check(
                preg_match('/^[A-Z]{2}/', $vat) === 1,
                'BR-CO-09',
                "$path.icDph",
                "IČ DPH $sk musí začínať kódom krajiny, napríklad SK.",
                "The VAT number of the $path must start with a country code such as SK.",
            );
            $this->check(
                !str_starts_with($vat, 'SK') || preg_match('/^SK\d{10}$/D', $vat) === 1,
                'EISK-04',
                "$path.icDph",
                "Slovenské IČ DPH $sk musí byť SK a 10 číslic.",
                "The Slovak VAT number of the $path must be SK and 10 digits.",
            );
            // Documented in the "UID-Konstruktionsregeln" of the Austrian Ministry of Finance. Peppol does not check it.
            $this->check(
                preg_match('/^SK\d{10}$/D', $vat) !== 1 || (int) substr($vat, 2) % 11 === 0,
                'EISK-06',
                "$path.icDph",
                "Slovenské IČ DPH $sk nemá správny kontrolný súčet, skontrolujte preklep.",
                "The Slovak VAT number of the $path has a wrong checksum, check for a typo.",
                Severity::Warning,
            );
        }
    }

    /** Required by Slovak law now, and by Peppol rules SK-R-002 to SK-R-007. */
    private function addresses(Invoice $i): void
    {
        if ($i->supplier->address->country === 'SK' && $i->customer->address->country === 'SK') {
            $this->address($i->supplier->address, 'supplier', 2, 'dodávateľa');
            $this->address($i->customer->address, 'customer', 5, 'odberateľa');
        }
    }

    private function address(Address $address, string $party, int $rule, string $sk): void
    {
        foreach ([
            ['street', $address->street, 'ulica', 'street'],
            ['city', $address->city, 'mesto', 'city'],
            ['postalCode', $address->postalCode, 'PSČ', 'postal code'],
        ] as $offset => [$key, $value, $labelSk, $labelEn]) {
            $this->check(
                $this->filled($value),
                sprintf('SK-R-%03d', $rule + $offset),
                "$party.address.$key",
                "V adrese $sk chýba $labelSk.",
                "The address of the $party has no $labelEn.",
            );
        }
    }

    private function lines(Invoice $i): void
    {
        $this->check($i->lines !== [], 'BR-16', 'lines', 'Faktúra nemá žiadnu položku.', 'The invoice has no items.');
        foreach ($i->lines as $n => $line) {
            $this->check($this->filled($line->name), 'BR-25', "lines.$n.name", 'Položka nemá názov.', 'The item has no name.');
            $this->check(
                !Decimal::of($line->price)->isNegative(),
                'BR-27',
                "lines.$n.price",
                'Cena nesmie byť záporná. Pri vrátení použite záporné množstvo.',
                'The price must not be negative. Use a negative quantity for returns.',
            );
            $this->check(
                CodeLists::has(CodeLists::UNITS, $line->unit),
                'BR-CL-23',
                "lines.$n.unit",
                'Neznáma merná jednotka. Kus je C62, hodina HUR, kilogram KGM.',
                'Unknown unit. A piece is C62, an hour HUR, a kilogram KGM.',
            );
            foreach ($line->allowances as $m => $item) {
                $this->check(
                    $this->filled($item->reason) || $this->filled($item->reasonCode),
                    $item->charge ? 'BR-44' : 'BR-42',
                    "lines.$n.allowances.$m.reason",
                    'Doplňte dôvod zľavy alebo prirážky.',
                    'Add a reason for the discount or surcharge.',
                );
            }
        }
        foreach ($i->attachments as $n => $file) {
            $this->check(
                $file->isAllowed() && $this->filled($file->filename) && $this->filled($file->data),
                'BR-CL-24',
                "attachments.$n",
                'Príloha musí byť neprázdny súbor pdf, png, jpg, csv, xlsx alebo ods.',
                'An attachment must be a non-empty pdf, png, jpg, csv, xlsx or ods file.',
            );
        }
        foreach ($i->allowances as $n => $item) {
            $this->check(
                $item->vat !== null,
                $item->charge ? 'BR-37' : 'BR-32',
                "allowances.$n.vat",
                'Zľava alebo prirážka na celú faktúru musí mať určenú DPH.',
                'A document discount or surcharge needs a VAT category.',
            );
            $this->check(
                $this->filled($item->reason) || $this->filled($item->reasonCode),
                $item->charge ? 'BR-38' : 'BR-33',
                "allowances.$n.reason",
                'Doplňte dôvod zľavy alebo prirážky.',
                'Add a reason for the discount or surcharge.',
            );
        }
    }

    private function vat(Invoice $i): void
    {
        $categories = [];
        foreach ($i->totals()->vat as $n => $subtotal) {
            $vat = $subtotal->vat;
            $this->rate($vat, "vat.$n");
            if (!isset($categories[$vat->category->value])) {
                $this->vatNumbers($i, $vat->category);
            }
            $categories[$vat->category->value] = true;
        }
        $this->check(
            !isset($categories['O']) || count($categories) === 1,
            'BR-O-11',
            'lines',
            'Položky mimo predmetu dane (O) nemožno kombinovať s inými. Vystavte dve faktúry alebo použite oslobodenie (E).',
            'Items outside the scope of VAT (O) cannot be combined with others. Issue two invoices or use exempt (E).',
        );
    }

    private function rate(Vat $vat, string $path): void
    {
        $prefix = $vat->category->rulePrefix();
        if (in_array($vat->category, [VatCategory::CanaryIslands, VatCategory::CeutaAndMelilla, VatCategory::ItalianSplitPayment], true)) {
            return; // Foreign taxes, checked by the official rules.
        }
        $taxed = $vat->category === VatCategory::Standard;
        $this->check(
            $taxed === Decimal::of($vat->rate)->isPositive(),
            "$prefix-05",
            "$path.rate",
            $taxed ? 'Sadzba DPH musí byť vyššia ako 0.' : 'Pri tomto režime DPH musí byť sadzba 0.',
            $taxed ? 'The VAT rate must be greater than 0.' : 'The VAT rate must be 0 for this category.',
        );
        $this->check(
            !$vat->category->needsReason() || $this->filled($vat->reason) || $this->filled($vat->reasonCode),
            "$prefix-10",
            "$path.reason",
            'Doplňte dôvod, prečo sa neúčtuje DPH.',
            'Add the reason why no VAT is charged.',
        );
    }

    private function vatNumbers(Invoice $i, VatCategory $category): void
    {
        $supplier = $this->filled($i->supplier->icDph) || isset($i->fields['TaxRepresentativeParty/PartyTaxScheme/CompanyID']);
        $customer = $this->filled($i->customer->icDph);

        if ($category === VatCategory::OutsideScope) {
            $this->check(
                !$supplier && !$customer,
                'BR-O-02',
                'supplier.icDph',
                'Na faktúre mimo predmetu dane nesmie byť IČ DPH dodávateľa ani odberateľa.',
                'An invoice outside the scope of VAT must not contain any VAT number.',
            );

            return;
        }
        $this->check(
            $supplier,
            $category->rulePrefix() . '-02',
            'supplier.icDph',
            'Chýba IČ DPH dodávateľa.',
            'The VAT number of the supplier is missing.',
        );
        if ($category === VatCategory::ReverseCharge) {
            $this->check(
                $customer || $this->filled($i->customer->ico),
                'BR-AE-02',
                'customer.icDph',
                'Pri prenesení daňovej povinnosti chýba IČ DPH odberateľa.',
                'Reverse charge needs the VAT number of the customer.',
            );
        }
        if ($category === VatCategory::IntraCommunity) {
            $this->check($customer, 'BR-IC-02', 'customer.icDph', 'Chýba IČ DPH odberateľa.', 'The VAT number of the customer is missing.');
            $period = isset($i->fields['InvoicePeriod/StartDate']) || isset($i->fields['InvoicePeriod/EndDate']);
            $this->check($i->deliveryDate !== null || $period, 'BR-IC-11', 'deliveryDate', 'Doplňte dátum dodania.', 'Add the delivery date.');
            $country = $i->deliveryCountry ?? $i->fields['Delivery/DeliveryLocation/Address/Country/IdentificationCode'] ?? null;
            $this->check($this->filled($country), 'BR-IC-12', 'deliveryCountry', 'Doplňte krajinu dodania.', 'Add the delivery country.');
        }
    }

    private function filled(?string $value): bool
    {
        return trim($value ?? '') !== '';
    }

    private function check(
        bool $ok,
        string $rule,
        string $path,
        string $sk,
        string $en,
        Severity $severity = Severity::Error,
    ): void {
        if (!$ok) {
            $this->found[] = new Violation($rule, $path, $sk, $en, $severity);
        }
    }

    /** ISO 13616, MOD 97-10. Accounts in another format are not checked. */
    private function ibanMatches(string $iban): bool
    {
        $iban = (string) preg_replace('/\s/', '', $iban);
        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]*$/D', $iban) !== 1) {
            return true;
        }
        $rest = 0;
        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            $rest = (int) ($rest . (ctype_digit($char) ? $char : ord($char) - 55)) % 97;
        }

        return $rest === 1;
    }
}
