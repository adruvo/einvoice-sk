<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

enum Severity: string
{
    case Error = 'error';
    case Warning = 'warning';
}
