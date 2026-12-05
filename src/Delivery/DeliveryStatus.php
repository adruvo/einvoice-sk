<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Delivery;

final class DeliveryStatus
{
    /** @param string $original status in the words of the provider */
    public function __construct(
        public readonly DeliveryState $state,
        public readonly string $original,
        public readonly ?string $error = null,
    ) {}
}
