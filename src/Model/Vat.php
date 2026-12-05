<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

use Adruvo\EInvoice\Decimal;

final class Vat
{
    public readonly string $rate;

    public function __construct(
        public readonly VatCategory $category,
        int|float|string $rate = 0,
        public readonly ?string $reason = null,
        /** Code of the reason from the VATEX list. */
        public readonly ?string $reasonCode = null,
    ) {
        $this->rate = Decimal::plain($rate);
    }

    /** Any taxed supply: 23, 19 or 5 percent. */
    public static function rate(int|float|string $percent): self
    {
        return new self(VatCategory::Standard, $percent);
    }

    /** @param string $reason provision of the VAT act, or "dodanie je oslobodené od dane" */
    public static function exempt(string $reason): self
    {
        return new self(VatCategory::Exempt, 0, $reason);
    }

    public static function reverseCharge(string $reason = 'prenesenie daňovej povinnosti'): self
    {
        return new self(VatCategory::ReverseCharge, 0, $reason);
    }

    public static function intraCommunity(string $reason = 'dodanie je oslobodené od dane'): self
    {
        return new self(VatCategory::IntraCommunity, 0, $reason);
    }

    public static function export(string $reason = 'dodanie je oslobodené od dane'): self
    {
        return new self(VatCategory::Export, 0, $reason);
    }

    /** For suppliers who are not VAT payers. The invoice must not contain any IČ DPH. */
    public static function outsideScope(string $reason = 'nie je predmetom dane'): self
    {
        return new self(VatCategory::OutsideScope, 0, $reason);
    }
}
