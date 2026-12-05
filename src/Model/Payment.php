<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

final class Payment
{
    /**
     * @param string|null $reference variable symbol or another payment reference
     * @param string      $code      UNCL4461 code, 30 is a credit transfer
     */
    public function __construct(
        public readonly ?string $iban = null,
        public readonly ?string $reference = null,
        public readonly ?string $bic = null,
        public readonly string $code = '30',
    ) {
    }
}
