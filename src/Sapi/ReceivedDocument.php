<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Sapi;

final class ReceivedDocument
{
    public function __construct(
        public readonly string $id,
        public readonly string $sender,
        public readonly string $documentType,
        public readonly string $createdAt,
    ) {
    }
}
