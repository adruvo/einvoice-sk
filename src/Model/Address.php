<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

final class Address
{
    public function __construct(
        public readonly ?string $street = null,
        public readonly ?string $city = null,
        public readonly ?string $postalCode = null,
        public readonly string $country = 'SK',
    ) {
    }
}
