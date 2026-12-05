<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

final class InvoiceResponse
{
    public function __construct(
        public readonly InvoiceStatus $status,
        public readonly ?string $note,
        public readonly string $createdAt,
    ) {}
}
