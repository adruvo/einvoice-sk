<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

use Adruvo\EInvoice\Decimal;

/** A discount or a surcharge, on one line or on the whole document. */
final class AllowanceCharge
{
    public readonly string $amount;

    /**
     * @param Vat|null    $vat        required on document level, ignored on a line
     * @param string|null $reasonCode UNCL5189 for a discount, UNCL7161 for a surcharge
     */
    public function __construct(
        public readonly bool $charge,
        int|float|string $amount,
        public readonly string $reason,
        public readonly ?Vat $vat = null,
        public readonly ?string $reasonCode = null,
    ) {
        $this->amount = Decimal::plain($amount);
    }

    public static function discount(int|float|string $amount, string $reason = 'Zľava', ?Vat $vat = null): self
    {
        return new self(false, $amount, $reason, $vat);
    }

    public static function surcharge(int|float|string $amount, string $reason, ?Vat $vat = null): self
    {
        return new self(true, $amount, $reason, $vat);
    }
}
