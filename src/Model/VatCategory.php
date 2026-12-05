<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

/** VAT category codes of EN 16931 allowed by Peppol. Slovak suppliers use the first seven. */
enum VatCategory: string
{
    case Standard = 'S';
    case Zero = 'Z';
    case Exempt = 'E';
    case ReverseCharge = 'AE';
    case IntraCommunity = 'K';
    case Export = 'G';
    case OutsideScope = 'O';
    case CanaryIslands = 'L';
    case CeutaAndMelilla = 'M';
    case ItalianSplitPayment = 'B';

    public function needsReason(): bool
    {
        return in_array($this, [self::Exempt, self::ReverseCharge, self::IntraCommunity, self::Export, self::OutsideScope], true);
    }

    /** Prefix of the official rule identifiers for this category. */
    public function rulePrefix(): string
    {
        return 'BR-' . match ($this) {
            self::IntraCommunity => 'IC',
            self::CanaryIslands => 'IG',
            self::CeutaAndMelilla => 'IP',
            default => $this->value,
        };
    }
}
