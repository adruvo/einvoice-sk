<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Exception;

use Adruvo\EInvoice\Validation\Result;

final class InvalidInvoice extends \DomainException
{
    public function __construct(public readonly Result $result)
    {
        parent::__construct(implode("\n", $result->messages('en')));
    }
}
