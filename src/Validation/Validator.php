<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

use Adruvo\EInvoice\Model\Invoice;

interface Validator
{
    public function validate(Invoice $invoice): Result;
}
