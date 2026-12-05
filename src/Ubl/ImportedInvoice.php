<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Ubl;

use Adruvo\EInvoice\Model\Invoice;

final class ImportedInvoice
{
    /**
     * @param array<string, string> $differences path => value of everything in the source document that the
     *                                           model does not keep, or that does not match the recalculated value
     */
    public function __construct(
        public readonly Invoice $invoice,
        public readonly array $differences,
    ) {
    }

    public function isLossless(): bool
    {
        return $this->differences === [];
    }
}
