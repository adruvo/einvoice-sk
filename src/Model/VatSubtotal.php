<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

final class VatSubtotal
{
    public function __construct(
        public readonly Vat $vat,
        public readonly string $base,
        public readonly string $tax,
    ) {
    }
}
