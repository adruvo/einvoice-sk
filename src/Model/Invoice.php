<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

use Adruvo\EInvoice\Decimal;

/** Immutable invoice. Create it with {@see \Adruvo\EInvoice\EInvoice}. */
final class Invoice
{
    public readonly string $prepaid;
    public readonly string $rounding;
    public readonly ?string $vatInEur;
    /** @var array<string, string> */
    public readonly array $fields;

    /**
     * @param list<Line>            $lines
     * @param list<AllowanceCharge> $allowances
     * @param list<Attachment>      $attachments
     * @param list<string>          $precedingInvoices numbers of the corrected invoices
     * @param array<string, string> $fields            see {@see Fields}
     * @param int|float|string|null $vatInEur          total VAT in $vatCurrency when the invoice currency is another one
     */
    public function __construct(
        public readonly string $number,
        public readonly \DateTimeImmutable $issueDate,
        public readonly Party $supplier,
        public readonly Party $customer,
        public readonly array $lines,
        public readonly DocumentType $type = DocumentType::Invoice,
        public readonly string $currency = 'EUR',
        public readonly ?\DateTimeImmutable $dueDate = null,
        public readonly ?\DateTimeImmutable $taxPointDate = null,
        public readonly ?\DateTimeImmutable $deliveryDate = null,
        public readonly ?string $deliveryCountry = null,
        public readonly ?string $buyerReference = null,
        public readonly ?string $orderReference = null,
        public readonly ?string $note = null,
        public readonly ?string $paymentTerms = null,
        public readonly ?Payment $payment = null,
        public readonly array $allowances = [],
        public readonly array $precedingInvoices = [],
        int|float|string $prepaid = 0,
        int|float|string $rounding = 0,
        int|float|string|null $vatInEur = null,
        public readonly array $attachments = [],
        array $fields = [],
        public readonly string $vatCurrency = 'EUR',
    ) {
        $this->fields = Fields::normalize($fields);
        $this->prepaid = Decimal::plain($prepaid);
        $this->rounding = Decimal::plain($rounding);
        $this->vatInEur = $vatInEur === null ? null : Decimal::plain($vatInEur);
    }

    public function totals(): Totals
    {
        return Totals::of($this);
    }
}
