<?php

declare(strict_types=1);

namespace Adruvo\EInvoice;

use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Html\HtmlWriter;
use Adruvo\EInvoice\Json\JsonCodec;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\Attachment;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Line;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Payment;
use Adruvo\EInvoice\Model\Units;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Ubl\ImportedInvoice;
use Adruvo\EInvoice\Ubl\UblReader;
use Adruvo\EInvoice\Ubl\UblWriter;
use Adruvo\EInvoice\Validation\Result;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Validator;
use Adruvo\EInvoice\Validation\Violation;

/**
 * Fluent entry point. Every method returns a new builder and leaves the old one unchanged,
 * so a builder can serve as a template for many invoices. build() returns the immutable invoice.
 */
final class EInvoice
{
    /** @var array<string, mixed> */
    private array $data = [];
    /** @var list<array{string, int|float|string, int|float|string, Vat|null, string, string|null, list<AllowanceCharge>, array<string, string>}> */
    private array $items = [];
    private ?Vat $defaultVat = null;

    private function __construct(private readonly Validator $validator) {}

    public static function make(?Validator $validator = null): self
    {
        return new self($validator ?? new SlovakValidator());
    }

    public static function fromXml(string $xml): ImportedInvoice
    {
        return (new UblReader())->read($xml);
    }

    public static function fromJson(string $json): Invoice
    {
        return (new JsonCodec())->decode($json);
    }

    #[\NoDiscard]
    public function number(string $number): self
    {
        return $this->set('number', $number);
    }

    #[\NoDiscard]
    public function type(DocumentType $type): self
    {
        return $this->set('type', $type);
    }

    #[\NoDiscard]
    public function supplier(Party $supplier): self
    {
        return $this->set('supplier', $supplier);
    }

    #[\NoDiscard]
    public function customer(Party $customer): self
    {
        return $this->set('customer', $customer);
    }

    /** Defaults to today. */
    #[\NoDiscard]
    public function issueDate(\DateTimeInterface|string $date): self
    {
        return $this->set('issueDate', $this->date($date));
    }

    #[\NoDiscard]
    public function dueDate(\DateTimeInterface|string $date): self
    {
        return $this->set('dueDate', $this->date($date));
    }

    /** Dátum dodania (zdaniteľného plnenia), when it differs from the issue date. */
    #[\NoDiscard]
    public function taxPointDate(\DateTimeInterface|string $date): self
    {
        return $this->set('taxPointDate', $this->date($date));
    }

    /** Actual delivery, required for supplies to another EU country. */
    #[\NoDiscard]
    public function delivery(\DateTimeInterface|string $date, ?string $country = null): self
    {
        return $this->set('deliveryDate', $this->date($date))->set('deliveryCountry', $country);
    }

    /** @param int|float|string|null $vatInEur total VAT in EUR, required when the currency is not EUR */
    #[\NoDiscard]
    public function currency(string $currency, int|float|string|null $vatInEur = null): self
    {
        return $this->set('currency', $currency)->set('vatInEur', $vatInEur);
    }

    #[\NoDiscard]
    public function buyerReference(string $reference): self
    {
        return $this->set('buyerReference', $reference);
    }

    #[\NoDiscard]
    public function orderReference(string $reference): self
    {
        return $this->set('orderReference', $reference);
    }

    #[\NoDiscard]
    public function note(string $note): self
    {
        return $this->set('note', $note);
    }

    #[\NoDiscard]
    public function paymentTerms(string $terms): self
    {
        return $this->set('paymentTerms', $terms);
    }

    /**
     * @param string|null $reference variable symbol or another payment reference
     * @param string      $code      UNCL4461 means of payment: 30 credit transfer (default), 58 SEPA credit transfer, 59 SEPA direct debit
     */
    #[\NoDiscard]
    public function payment(?string $iban = null, ?string $reference = null, ?string $bic = null, string $code = '30'): self
    {
        return $this->set('payment', new Payment($iban, $reference, $bic, $code));
    }

    #[\NoDiscard]
    public function corrects(string ...$invoiceNumbers): self
    {
        return $this->set('precedingInvoices', array_values($invoiceNumbers));
    }

    #[\NoDiscard]
    public function prepaid(int|float|string $amount): self
    {
        return $this->set('prepaid', $amount);
    }

    #[\NoDiscard]
    public function rounding(int|float|string $amount): self
    {
        return $this->set('rounding', $amount);
    }

    /** VAT for items added without their own. There is no built-in default rate. */
    #[\NoDiscard]
    public function defaultVat(Vat $vat): self
    {
        $copy = clone $this;
        $copy->defaultVat = $vat;

        return $copy;
    }

    /**
     * @param int|float|string      $price      net unit price
     * @param string                $unit       Slovak name (ks, hod, kg) or UN/ECE code (C62, HUR, KGM)
     * @param list<AllowanceCharge> $allowances
     * @param array<string, string> $fields     other fields of the item, for example ['Item/SellersItemIdentification/ID' => 'SKU-1']
     */
    public function addItem(
        string $name,
        int|float|string $quantity,
        int|float|string $price,
        ?Vat $vat = null,
        string $unit = 'C62',
        ?string $description = null,
        array $allowances = [],
        array $fields = [],
    ): self {
        $copy = clone $this;
        $copy->items[] = [$name, $quantity, $price, $vat, Units::code($unit), $description, $allowances, $fields];

        return $copy;
    }

    /**
     * Any other field of Peppol BIS Billing 3.0: field('ContractDocumentReference/ID', 'Z-12').
     *
     * @see https://docs.peppol.eu/poacc/billing/3.0/syntax/ubl-invoice/tree/
     */
    #[\NoDiscard]
    public function field(string $path, string $value): self
    {
        /** @var array<string, string> $current */
        $current = $this->data['fields'] ?? [];

        $current[$path] = $value;

        return $this->set('fields', $current);
    }

    #[\NoDiscard]
    public function addAllowance(AllowanceCharge $allowance): self
    {
        /** @var list<AllowanceCharge> $current */
        $current = $this->data['allowances'] ?? [];

        return $this->set('allowances', [...$current, $allowance]);
    }

    #[\NoDiscard]
    public function attach(Attachment $file): self
    {
        /** @var list<Attachment> $current */
        $current = $this->data['attachments'] ?? [];

        return $this->set('attachments', [...$current, $file]);
    }

    /** @throws InvalidInvoice when a part without which no invoice can exist is missing */
    public function build(): Invoice
    {
        $missing = $this->missing();
        if ($missing !== []) {
            throw new InvalidInvoice(new Result($missing));
        }
        $lines = [];
        foreach ($this->items as [$name, $quantity, $price, $vat, $unit, $description, $allowances, $fields]) {
            $vat ??= $this->defaultVat ?? throw new \LogicException('Unreachable.');
            $lines[] = new Line($name, $quantity, $price, $vat, $unit, $description, $allowances, fields: $fields);
        }

        // @phpstan-ignore argument.type (every setter is typed, only the array is not)
        return new Invoice(...$this->data + ['issueDate' => new \DateTimeImmutable('today'), 'lines' => $lines]);
    }

    public function validate(): Result
    {
        $missing = $this->missing();

        return $missing === [] ? $this->validator->validate($this->build()) : new Result($missing);
    }

    /** @throws InvalidInvoice when the invoice has errors */
    public function toXml(): string
    {
        $result = $this->validate();
        if (!$result->isValid()) {
            throw new InvalidInvoice($result);
        }

        return (new UblWriter())->write($this->build());
    }

    /**
     * A readable page for print or for a PDF library. For a received invoice use HtmlWriter.
     *
     * @param string $locale sk or en
     */
    public function toHtml(string $locale = 'sk'): string
    {
        return (new HtmlWriter($locale))->write($this->build());
    }

    public function toJson(): string
    {
        return (new JsonCodec())->encode($this->build());
    }

    /** @return list<Violation> */
    private function missing(): array
    {
        $missing = [];
        foreach ([
            'number' => ['BR-02', 'Chýba číslo faktúry.', 'The invoice number is missing.'],
            'supplier' => ['BR-06', 'Chýba dodávateľ.', 'The supplier is missing.'],
            'customer' => ['BR-07', 'Chýba odberateľ.', 'The customer is missing.'],
        ] as $key => [$rule, $sk, $en]) {
            if (!isset($this->data[$key])) {
                $missing[] = new Violation($rule, $key, $sk, $en);
            }
        }
        foreach ($this->items as $index => $item) {
            if ($item[3] === null && $this->defaultVat === null) {
                $missing[] = new Violation(
                    'BR-CO-04',
                    "lines.$index.vat",
                    'Položka nemá určenú DPH. Zadajte ju pri položke alebo cez defaultVat().',
                    'The item has no VAT. Set it on the item or with defaultVat().',
                );
            }
        }

        return $missing;
    }

    private function set(string $key, mixed $value): self
    {
        $copy = clone $this;
        $copy->data[$key] = $value;

        return $copy;
    }

    private function date(\DateTimeInterface|string $date): \DateTimeImmutable
    {
        return is_string($date) ? new \DateTimeImmutable($date) : \DateTimeImmutable::createFromInterface($date);
    }
}
