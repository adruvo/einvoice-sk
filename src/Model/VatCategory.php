<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

/** VAT category codes of EN 16931 used in Slovakia. */
enum VatCategory: string
{
    case Standard = 'S';
    case Zero = 'Z';
    case Exempt = 'E';
    case ReverseCharge = 'AE';
    case IntraCommunity = 'K';
    case Export = 'G';
    case OutsideScope = 'O';

    public function needsReason(): bool
    {
        return $this !== self::Standard && $this !== self::Zero;
    }

    /** Prefix of the official rule identifiers for this category. */
    public function rulePrefix(): string
    {
        return $this === self::IntraCommunity ? 'BR-IC' : 'BR-' . $this->value;
    }
}
